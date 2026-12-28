<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Service;

use OCA\BookLibrary\ResponseDefinitions;

/**
 * The book which is added is in the library already. Nothing was added, the
 * user decides what to do.
 *
 * @psalm-import-type BookLibraryBook from ResponseDefinitions
 */
class DuplicateBookException extends \Exception {
	/**
	 * @param BookLibraryBook $book the book in the library
	 */
	public function __construct(
		string $message,
		public readonly array $book,
	) {
		parent::__construct($message);
	}
}
