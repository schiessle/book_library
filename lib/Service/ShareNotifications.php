<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Service;

use OCA\BookLibrary\AppInfo\Application;
use OCA\BookLibrary\Db\BookMapper;
use OCA\BookLibrary\Db\BookShare;
use OCA\BookLibrary\Notification\Notifier;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Notification\IManager as INotificationManager;

/**
 * Tells the recipient of a shared book when something happens to it that
 * they didn't do themselves
 */
class ShareNotifications {
	public function __construct(
		private INotificationManager $notifications,
		private BookMapper $books,
		private ITimeFactory $time,
	) {
	}

	/**
	 * The owner stopped sharing the book, or deleted it
	 *
	 * @param string $fallbackTitle e.g. the name of the shared file, if the recipient's book is not indexed
	 */
	public function shareEnded(BookShare $link, string $fallbackTitle): void {
		$book = $link->getRecipientFolderId();
		$this->send($link->getRecipientId(), Notifier::SHARE_ENDED, 'book', (string)($book ?? $link->getShareId()), [
			'owner' => $link->getOwnerId(),
			'title' => $this->title($link->getRecipientId(), $book) ?? $fallbackTitle,
			'book' => $book,
		]);
	}

	/**
	 * The shared EPUB could not be put into the recipient's library
	 *
	 * @param string $fallbackTitle e.g. the name of the shared file, if the owner's book is not indexed
	 * @param ?int $fileId the shared EPUB, where the recipient finds it, null if it is not found
	 */
	public function notReceived(BookShare $link, string $fallbackTitle, ?int $fileId): void {
		$this->send($link->getRecipientId(), Notifier::NOT_RECEIVED, 'share', (string)$link->getShareId(), [
			'owner' => $link->getOwnerId(),
			'title' => $this->title($link->getOwnerId(), $link->getOwnerFolderId()) ?? $fallbackTitle,
			'file' => $fileId,
		]);
	}

	/**
	 * The title of the user's book, null if it is not indexed
	 */
	private function title(string $userId, ?int $folderId): ?string {
		if ($folderId === null) {
			return null;
		}
		try {
			return $this->books->findByFolderId($userId, $folderId)->getTitle();
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/**
	 * @param array<string, mixed> $params
	 */
	private function send(string $userId, string $subject, string $objectType, string $objectId, array $params): void {
		$notification = $this->notifications->createNotification();
		$notification->setApp(Application::APP_ID)
			->setUser($userId)
			->setDateTime($this->time->getDateTime())
			->setObject($objectType, $objectId)
			->setSubject($subject, $params);
		$this->notifications->notify($notification);
	}
}
