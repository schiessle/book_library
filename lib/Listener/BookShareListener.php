<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Listener;

use OCA\BookLibrary\Service\ShareService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Share\Events\ShareAcceptedEvent;
use OCP\Share\Events\ShareDeletedEvent;
use OCP\Share\Events\ShareDeletedFromSelfEvent;
use Psr\Log\LoggerInterface;

/**
 * Has a book shared with a user put into their library when they accept
 * the share, which Nextcloud does right away unless the user has to
 * accept shares, and forgets the connection between the two books when the share
 * ends. Errors are logged, they must not break the share itself.
 *
 * @template-implements IEventListener<ShareAcceptedEvent|ShareDeletedEvent|ShareDeletedFromSelfEvent>
 */
class BookShareListener implements IEventListener {
	public function __construct(
		private ShareService $shares,
		private LoggerInterface $logger,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		try {
			if ($event instanceof ShareAcceptedEvent) {
				$this->shares->accepted($event->getShare());
			} elseif ($event instanceof ShareDeletedEvent) {
				$this->shares->ended($event->getShare(), true);
			} elseif ($event instanceof ShareDeletedFromSelfEvent) {
				$this->shares->ended($event->getShare(), false);
			}
		} catch (\Throwable $e) {
			$this->logger->error('Could not handle the shared book: ' . $e->getMessage(), ['exception' => $e]);
		}
	}
}
