<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Service;

use OCA\BookLibrary\Db\BookShare;
use OCA\BookLibrary\Db\BookShareMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\IUserManager;
use OCP\Share\Exceptions\ShareNotFound;
use OCP\Share\IManager as IShareManager;

/**
 * The owner deletes a shared book, or its EPUB file: the recipient can't
 * open it any more from that moment, so they are told right away. The share
 * itself only ends when the file is deleted from the trash bin; then they
 * are not told again. If the owner restores the file, the book is shared
 * again, without telling the recipient.
 *
 * Only deletes inside the owner's library are looked at, or of a folder the
 * library is in, so deleting other files costs nothing.
 */
class SharedBookDeletions {
	/** @var array<int, array{link: BookShare, name: string}> the books being deleted and the name of their file, by share id */
	private array $pending = [];

	public function __construct(
		private LibraryService $library,
		private BookShareMapper $mapper,
		private IShareManager $shareManager,
		private IRootFolder $rootFolder,
		private IUserManager $userManager,
		private ShareNotifications $notifications,
		private ITimeFactory $time,
	) {
	}

	/**
	 * Before a file or folder is deleted: remember the shared books in it
	 */
	public function beforeDelete(Node $node): void {
		$owner = $this->ownerInLibrary($node->getPath());
		if ($owner === null) {
			return;
		}
		$deleted = rtrim($node->getPath(), '/');
		$userFolder = null;
		foreach ($this->mapper->findByOwner($owner) as $link) {
			if ($link->getDeletedAt() !== null) {
				continue;
			}
			$userFolder ??= $this->rootFolder->getUserFolder($owner);
			$epub = $this->sharedFile($link, $userFolder);
			if ($epub !== null && ($epub === $deleted || str_starts_with($epub, $deleted . '/'))) {
				$this->pending[$link->getShareId()] = ['link' => $link, 'name' => basename($epub)];
			}
		}
	}

	/**
	 * After the delete: tell the recipients of the books in it
	 */
	public function afterDelete(): void {
		$pending = $this->pending;
		$this->pending = [];
		foreach ($pending as ['link' => $link, 'name' => $name]) {
			$link->setDeletedAt($this->time->getTime());
			$this->mapper->update($link);
			$this->notifications->shareEnded($link, $name);
		}
	}

	/**
	 * Whether the share's file is being deleted right now: the recipient is
	 * told about the delete, not about the share ending with it
	 */
	public function isBeingDeleted(int $shareId): bool {
		return isset($this->pending[$shareId]);
	}

	/**
	 * A file or folder was restored from the trash bin: books in it are
	 * shared again
	 */
	public function restored(Node $node): void {
		$owner = $this->ownerInLibrary($node->getPath());
		if ($owner === null) {
			return;
		}
		$userFolder = null;
		foreach ($this->mapper->findByOwner($owner) as $link) {
			if ($link->getDeletedAt() === null) {
				continue;
			}
			$userFolder ??= $this->rootFolder->getUserFolder($owner);
			if ($this->sharedFile($link, $userFolder) !== null) {
				$link->setDeletedAt(null);
				$this->mapper->update($link);
			}
		}
	}

	/**
	 * Path of the shared file in the owner's files, null if it is not there
	 * (any more), e.g. in the trash bin
	 */
	private function sharedFile(BookShare $link, Folder $userFolder): ?string {
		try {
			$share = $this->shareManager->getShareById('ocinternal:' . $link->getShareId());
		} catch (ShareNotFound) {
			return null;
		}
		return $userFolder->getFirstNodeById($share->getNodeId())?->getPath();
	}

	/**
	 * The user whose library the path is in, or who has their library in
	 * it, null for any other path
	 */
	private function ownerInLibrary(string $path): ?string {
		// /<uid>/files/<path in the user's files>
		$parts = explode('/', ltrim($path, '/'), 3);
		if (count($parts) < 2 || $parts[1] !== 'files') {
			return null;
		}
		$user = $this->userManager->get($parts[0]);
		if ($user === null) {
			return null;
		}
		$inFiles = '/' . ($parts[2] ?? '');
		$library = rtrim($this->library->getLibraryPath($user), '/');
		$inFiles = rtrim($inFiles, '/');
		$inLibrary = str_starts_with($inFiles . '/', $library . '/');
		$containsLibrary = $inFiles === '' || str_starts_with($library . '/', $inFiles . '/');
		return $inLibrary || $containsLibrary ? $user->getUID() : null;
	}
}
