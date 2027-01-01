<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Listener;

use OCA\BookLibrary\Db\BookMapper;
use OCA\BookLibrary\Db\BookShareMapper;
use OCA\BookLibrary\Db\HighlightLinkMapper;
use OCA\BookLibrary\Service\CoverService;
use OCA\BookLibrary\Service\HistoryService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\UserDeletedEvent;

/**
 * Removes the book index of a deleted user, their reading history, the
 * links to their highlight services, the connections of the books
 * they shared or were shared with them, and the covers no other user needs
 * any more. The user's preferences, with the logins to the highlight
 * services, are removed by Nextcloud itself.
 *
 * @template-implements IEventListener<UserDeletedEvent>
 */
class UserDeletedListener implements IEventListener {
	public function __construct(
		private BookMapper $mapper,
		private HighlightLinkMapper $highlightLinks,
		private CoverService $covers,
		private HistoryService $history,
		private BookShareMapper $shares,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if (!$event instanceof UserDeletedEvent) {
			return;
		}
		$userId = $event->getUser()->getUID();
		$folderIds = $this->mapper->findFolderIdsForUser($userId);
		$this->mapper->deleteByUser($userId);
		$this->highlightLinks->deleteByUser($userId);
		$this->history->deleteForUser($userId);
		$this->shares->deleteByUser($userId);
		$this->covers->deleteUnused($folderIds);
	}
}
