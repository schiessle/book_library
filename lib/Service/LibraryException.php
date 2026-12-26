<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\EbookLibrary\Service;

use OCP\AppFramework\Http;

/**
 * Error with a translated message that can be shown to the user.
 */
class LibraryException extends \Exception {
	/**
	 * @param Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND $status
	 */
	public function __construct(
		string $message,
		private int $status = Http::STATUS_BAD_REQUEST,
	) {
		parent::__construct($message);
	}

	/**
	 * @return Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND
	 */
	public function getStatus(): int {
		return $this->status;
	}
}
