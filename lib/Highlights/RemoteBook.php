<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Highlights;

/**
 * A book in the account of a highlight service. The Book library finds the
 * book that belongs to a book in the library by the MD5 hash, name or
 * size of the EPUB file, the ISBN or the title, so give as much of it as
 * the service knows.
 *
 * @since 1.1.0
 */
class RemoteBook {
	/**
	 * @param string $id id of the book in the service, passed to getHighlights()
	 * @param list<string> $authors
	 * @param ?string $md5 MD5 hash of the book file, as hex string
	 * @param ?string $fileName name of the book file in the service
	 * @param ?int $size size of the book file in bytes
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $title,
		public readonly array $authors = [],
		public readonly ?string $isbn = null,
		public readonly ?string $md5 = null,
		public readonly ?string $fileName = null,
		public readonly ?int $size = null,
	) {
	}
}
