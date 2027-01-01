<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\BackgroundJob;

use OCA\BookLibrary\Service\ShareService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;

/**
 * Puts a book shared with a user into their library, see
 * ShareService::accepted(). If the user opens the library before, it is
 * done then already.
 */
class ReceiveSharedBookJob extends QueuedJob {
	public function __construct(
		ITimeFactory $time,
		private ShareService $shares,
	) {
		parent::__construct($time);
	}

	/**
	 * @param array{shareId?: mixed} $argument
	 */
	#[\Override]
	protected function run($argument): void {
		$shareId = $argument['shareId'] ?? null;
		if (is_int($shareId)) {
			$this->shares->receiveById($shareId);
		}
	}
}
