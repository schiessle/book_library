<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Lookup;

use OCA\BookLibrary\ResponseDefinitions;

/**
 * A book found by an online search. The cover is a reference like
 * "dnb:9783596164530" which LookupService::fetchCover() turns into an image.
 *
 * @psalm-import-type BookLibraryCandidate from ResponseDefinitions
 */
class BookCandidate {
	/**
	 * @param list<string> $authors
	 */
	public function __construct(
		public readonly string $source,
		public readonly string $title,
		public readonly array $authors = [],
		public readonly ?string $isbn = null,
		public readonly ?string $publisher = null,
		public readonly ?string $published = null,
		public readonly ?string $language = null,
		public readonly ?string $description = null,
		public readonly ?string $cover = null,
		public readonly ?string $link = null,
	) {
	}

	/**
	 * The known values of this candidate, completed by the ones of $other
	 */
	public function completedBy(self $other): self {
		return new self(
			$this->source,
			$this->title,
			$this->authors ?: $other->authors,
			$this->isbn ?? $other->isbn,
			$this->publisher ?? $other->publisher,
			$this->published ?? $other->published,
			$this->language ?? $other->language,
			$this->description ?? $other->description,
			$this->cover ?? $other->cover,
			$this->link,
		);
	}

	/**
	 * @return BookLibraryCandidate
	 */
	public function toArray(): array {
		return [
			'source' => $this->source,
			'title' => $this->title,
			'authors' => $this->authors,
			'isbn' => $this->isbn,
			'publisher' => $this->publisher,
			'published' => $this->published,
			'language' => $this->language,
			'description' => $this->description,
			'cover' => $this->cover,
			'link' => $this->link,
		];
	}
}
