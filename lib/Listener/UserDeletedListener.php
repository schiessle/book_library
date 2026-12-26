<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Listener;

use OCA\BookLibrary\Db\BookMapper;
use OCA\BookLibrary\Service\CoverService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\UserDeletedEvent;

/**
 * Removes the book index of a deleted user and the covers no other user
 * needs any more. The user's
 * preferences are removed by Nextcloud itself.
 *
 * @template-implements IEventListener<UserDeletedEvent>
 */
class UserDeletedListener implements IEventListener {
	public function __construct(
		private BookMapper $mapper,
		private CoverService $covers,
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
		$this->covers->deleteUnused($folderIds);
	}
}
