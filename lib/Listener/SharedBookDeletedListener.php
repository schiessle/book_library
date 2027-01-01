<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Listener;

use OCA\BookLibrary\Service\SharedBookDeletions;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Events\Node\AbstractNodesEvent;
use OCP\Files\Events\Node\BeforeNodeDeletedEvent;
use OCP\Files\Events\Node\NodeDeletedEvent;
use Psr\Log\LoggerInterface;

/**
 * Tells the recipients of a shared book when the owner deletes it, and
 * shares it again when the owner restores it from the trash bin, see
 * SharedBookDeletions. Errors are logged, they must not break the delete.
 *
 * @template-implements IEventListener<Event>
 */
class SharedBookDeletedListener implements IEventListener {
	/** the files_trashbin app is optional, so its event is named by class name */
	public const RESTORED_EVENT = 'OCA\Files_Trashbin\Events\NodeRestoredEvent';

	public function __construct(
		private SharedBookDeletions $deletions,
		private LoggerInterface $logger,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		try {
			if ($event instanceof BeforeNodeDeletedEvent) {
				$this->deletions->beforeDelete($event->getNode());
			} elseif ($event instanceof NodeDeletedEvent) {
				$this->deletions->afterDelete();
			} elseif ($event instanceof AbstractNodesEvent) {
				// the only event with two nodes this listener is registered for: restored from the trash bin
				$this->deletions->restored($event->getTarget());
			}
		} catch (\Throwable $e) {
			$this->logger->error('Could not handle the deleted or restored shared book: ' . $e->getMessage(), ['exception' => $e]);
		}
	}
}
