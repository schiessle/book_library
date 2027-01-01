<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Service;

use OCA\BookLibrary\AppInfo\Application;
use OCA\BookLibrary\BackgroundJob\ReceiveSharedBookJob;
use OCA\BookLibrary\Db\BookShare;
use OCA\BookLibrary\Db\BookShareMapper;
use OCA\BookLibrary\ResponseDefinitions;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\BackgroundJob\IJobList;
use OCP\Constants;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use OCP\Share\Exceptions\GenericShareException;
use OCP\Share\Exceptions\ShareNotFound;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;
use Psr\Log\LoggerInterface;

/**
 * Share books with other users. The owner shares the EPUB file of the
 * book, read-only, with one user at a time. When the recipient accepts
 * the share, the EPUB becomes a book in their library, see accepted().
 *
 * The share is a normal Nextcloud share, marked with the id of the
 * owner's book in its attributes. It shows up in the Files app, and can
 * be ended there too.
 *
 * @psalm-import-type BookLibraryBookShare from ResponseDefinitions
 */
class ShareService {
	/** scope of the share attribute with the id of the owner's book */
	public const ATTRIBUTE_SCOPE = Application::APP_ID;
	public const ATTRIBUTE_BOOK = 'book';

	public function __construct(
		private LibraryService $library,
		private ShareLookup $lookup,
		private ShareNotifications $notifications,
		private SharedBookDeletions $deletions,
		private IShareManager $shareManager,
		private BookShareMapper $mapper,
		private IRootFolder $rootFolder,
		private IUserManager $userManager,
		private IAppManager $appManager,
		private IJobList $jobList,
		private ILockingProvider $locking,
		private IL10N $l10n,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * The users the book is shared with, including shares made in the
	 * Files app
	 *
	 * @return list<BookLibraryBookShare>
	 */
	public function getShares(IUser $owner, int $id): array {
		$epub = $this->library->getEpubFile($owner, $id);
		if ($epub === null) {
			return [];
		}
		return $this->lookup->ofFile($owner, $epub);
	}

	/**
	 * Share the EPUB file of a book, read-only, with another user
	 *
	 * @return BookLibraryBookShare
	 * @throws LibraryException if the book can't be shared with the user
	 */
	public function share(IUser $owner, int $id, string $recipientId): array {
		$recipient = $this->userManager->get($recipientId);
		if ($recipient === null) {
			throw new LibraryException($this->l10n->t('User not found'), 404);
		}
		if ($recipient->getUID() === $owner->getUID()) {
			throw new LibraryException($this->l10n->t('You can\'t share a book with yourself'));
		}
		$epub = $this->library->getEpubFile($owner, $id);
		if ($epub === null) {
			throw new LibraryException($this->l10n->t('Only books with an EPUB file can be shared'));
		}
		if ($epub->getOwner()?->getUID() !== $owner->getUID()) {
			throw new LibraryException($this->l10n->t('Only your own books can be shared, this one was shared with you'));
		}
		if (!$epub->isShareable()) {
			throw new LibraryException($this->l10n->t('You are not allowed to share this book'));
		}

		$share = $this->shareManager->newShare();
		$share->setNode($epub)
			->setShareType(IShare::TYPE_USER)
			->setSharedWith($recipient->getUID())
			->setSharedBy($owner->getUID())
			->setPermissions(Constants::PERMISSION_READ);
		$share->setAttributes($share->newAttributes()->setAttribute(self::ATTRIBUTE_SCOPE, self::ATTRIBUTE_BOOK, (string)$id));
		try {
			$share = $this->shareManager->createShare($share);
		} catch (GenericShareException $e) {
			throw new LibraryException($e->getHint() !== '' ? $e->getHint() : $e->getMessage());
		} catch (\InvalidArgumentException $e) {
			// the messages of the share manager are translated
			throw new LibraryException($e->getMessage());
		}
		// read again: it may have been accepted right away
		return $this->lookup->serialize($this->shareManager->getShareById($share->getFullId()));
	}

	/**
	 * Stop sharing the book with a user
	 *
	 * @throws LibraryException if the share is not one of this book
	 */
	public function unshare(IUser $owner, int $id, string $shareId): void {
		$notFound = new LibraryException($this->l10n->t('Share not found'), 404);
		$epub = $this->library->getEpubFile($owner, $id) ?? throw $notFound;
		try {
			$share = $this->shareManager->getShareById('ocinternal:' . $shareId);
		} catch (ShareNotFound) {
			throw $notFound;
		}
		if ($share->getNodeId() !== $epub->getId() || $share->getShareOwner() !== $owner->getUID()) {
			throw $notFound;
		}
		$this->shareManager->deleteShare($share);
	}

	/**
	 * A share was accepted, right away if the recipient doesn't have to
	 * accept shares. If it is a book shared from the library, it is put
	 * into the recipient's library by a background job, or when the
	 * recipient opens the library, whatever comes first.
	 *
	 * Not right here: when Nextcloud accepts the share right away, this
	 * runs in the owner's request, where the recipient's files may already
	 * be set up without the new share.
	 */
	public function accepted(IShare $share): void {
		if ($this->ownerBookId($share) !== null) {
			$this->jobList->add(ReceiveSharedBookJob::class, ['shareId' => (int)$share->getId()]);
		}
	}

	/**
	 * How many books shared with the user still have to be put into their
	 * library, see receivePending()
	 */
	public function countPending(IUser $recipient): int {
		return count($this->pendingShares($this->mapper->findAllReceived($recipient->getUID()), $this->receivedShares($recipient)));
	}

	/**
	 * Put the books shared with the user which are not in their library
	 * yet into it, and end the shares which are gone without an event,
	 * e.g. when the owner emptied the trash bin with the file
	 */
	public function receivePending(IUser $recipient): void {
		$links = $this->mapper->findAllReceived($recipient->getUID());
		$shares = $this->receivedShares($recipient);
		$shareIds = array_map(fn (IShare $share) => (int)$share->getId(), $shares);
		foreach ($links as $link) {
			if (!in_array($link->getShareId(), $shareIds, true)) {
				$this->end($link);
			}
		}
		foreach ($this->pendingShares($links, $shares) as $share) {
			$this->receive($share);
		}
	}

	/**
	 * The user shares the user received, only those whose file still exists
	 *
	 * @return list<IShare>
	 */
	private function receivedShares(IUser $recipient): array {
		return array_values($this->shareManager->getSharedWith($recipient->getUID(), IShare::TYPE_USER, null, -1));
	}

	/**
	 * @param list<BookShare> $links the user's received books
	 * @param list<IShare> $shares the user's received shares
	 * @return list<IShare> the accepted book shares which are not in the library yet
	 */
	private function pendingShares(array $links, array $shares): array {
		$known = array_map(fn (BookShare $link) => $link->getShareId(), $links);
		return array_values(array_filter($shares, fn (IShare $share) => $share->getStatus() === IShare::STATUS_ACCEPTED
			&& $this->ownerBookId($share) !== null
			&& !in_array((int)$share->getId(), $known, true)));
	}

	public function receiveById(int $shareId): void {
		try {
			$share = $this->shareManager->getShareById('ocinternal:' . $shareId);
		} catch (ShareNotFound) {
			return; // ended meanwhile
		}
		$this->receive($share);
	}

	/**
	 * Put the EPUB of a book shared with the recipient into their library,
	 * once
	 */
	private function receive(IShare $share): void {
		$ownerBookId = $this->ownerBookId($share);
		if ($ownerBookId === null || $share->getStatus() !== IShare::STATUS_ACCEPTED) {
			return;
		}
		$owner = $this->userManager->get($share->getShareOwner());
		$recipient = $this->userManager->get($share->getSharedWith());
		if ($owner === null || $recipient === null
			|| !$this->appManager->isEnabledForUser(Application::APP_ID, $recipient)) {
			// the EPUB stays where the share put it, like any other shared file
			return;
		}

		$shareId = (int)$share->getId();
		$lock = 'book_library/receive/' . $shareId;
		try {
			$this->locking->acquireLock($lock, ILockingProvider::LOCK_EXCLUSIVE);
		} catch (LockedException) {
			return; // being received right now
		}
		try {
			if ($this->mapper->existsForShare($shareId)) {
				return;
			}
			$folderId = null;
			$received = null;
			try {
				$received = $this->rootFolder->getUserFolder($recipient->getUID())->get($share->getTarget());
				if (!$received instanceof File) {
					throw new LibraryException('The shared EPUB is not a file');
				}
				$folderId = $this->library->receiveSharedBook($owner, $ownerBookId, $recipient, $received);
			} catch (LibraryException|NotFoundException $e) {
				// remembered, so it is not tried again and again
				$this->logger->warning('Could not put the book shared by ' . $owner->getUID() . ' into the library of ' . $recipient->getUID() . ': ' . $e->getMessage());
			}

			$link = new BookShare();
			$link->setShareId($shareId);
			$link->setOwnerId($owner->getUID());
			$link->setOwnerFolderId($ownerBookId);
			$link->setRecipientId($recipient->getUID());
			$link->setRecipientFolderId($folderId);
			$link->setCreatedAt(time());
			$this->mapper->insert($link);
			if ($folderId === null) {
				$this->notifications->notReceived($link, basename($share->getTarget()), $received?->getId());
			}
		} finally {
			$this->locking->releaseLock($lock, ILockingProvider::LOCK_EXCLUSIVE);
		}
	}

	/**
	 * The share ended. If the owner stopped sharing the book, the recipient
	 * is told, unless they were told already because the owner deleted the
	 * book. Not if the recipient removed the book themselves.
	 *
	 * @param bool $byOwner false if the recipient removed it
	 */
	public function ended(IShare $share, bool $byOwner): void {
		if ($share->getShareType() !== IShare::TYPE_USER || !str_starts_with($share->getFullId(), 'ocinternal:')) {
			return;
		}
		$shareId = (int)$share->getId();
		try {
			$link = $this->mapper->findByShareId($shareId);
		} catch (DoesNotExistException) {
			return; // not a book shared from the library
		}
		if ($link->getEndedAt() !== null) {
			return;
		}
		$this->end($link);
		if ($byOwner && $link->getDeletedAt() === null && !$this->deletions->isBeingDeleted($shareId)) {
			$this->notifications->shareEnded($link, basename($share->getTarget()));
		}
	}

	/**
	 * The two books stay connected, so both users still see each other's
	 * rating. Forgotten if the book never got into the recipient's library.
	 */
	private function end(BookShare $link): void {
		if ($link->getRecipientFolderId() === null) {
			$this->mapper->delete($link);
			return;
		}
		$link->setEndedAt(time());
		$this->mapper->update($link);
	}

	/**
	 * The id of the owner's book, null if the share is not a book shared
	 * from the library
	 */
	private function ownerBookId(IShare $share): ?int {
		if ($share->getShareType() !== IShare::TYPE_USER || $share->getNodeType() !== 'file') {
			return null;
		}
		// a string, Nextcloud 32 doesn't allow numbers as attribute values
		$id = $share->getAttributes()?->getAttribute(self::ATTRIBUTE_SCOPE, self::ATTRIBUTE_BOOK);
		return is_string($id) && ctype_digit($id) && (int)$id > 0 ? (int)$id : null;
	}
}
