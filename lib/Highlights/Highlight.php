<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Highlights;

/**
 * A passage the user highlighted in a book, with the note they wrote about
 * it, or a note on its own
 *
 * @since 1.1.0
 */
class Highlight {
	/**
	 * @param string $id id of the highlight in the service; the Book library remembers it to import every highlight only once
	 * @param string $text the highlighted passage, can be empty for a note on its own
	 * @param ?string $note the note of the user
	 * @param ?string $cfi position in the book as EPUB CFI ("epubcfi(/6/4!/4/2/1:0)"), used to sort the highlights
	 * @param ?int $createdAt Unix timestamp, used to sort the highlights if there is no position
	 * @param ?string $color the color of the highlight, e.g. "yellow"
	 * @param ?int $page page of the passage as the reading app counts it, shown below the passage
	 * @param ?int $endPage last page of a passage that spans several pages
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $text,
		public readonly ?string $note = null,
		public readonly ?string $cfi = null,
		public readonly ?int $createdAt = null,
		public readonly ?string $color = null,
		public readonly ?int $page = null,
		public readonly ?int $endPage = null,
	) {
	}
}
