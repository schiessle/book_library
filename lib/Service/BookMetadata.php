<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Service;

/**
 * Metadata of a book, read from an EPUB or a metadata.opf file. Null and
 * empty values are unknown.
 */
class BookMetadata {
	/** the fields which can be edited and are written to metadata.opf */
	public const EDITABLE = ['title', 'authors', 'isbn', 'language', 'publisher', 'published', 'description'];

	public ?string $title = null;
	/** @var list<array{name: string, sortName: ?string}> */
	public array $authors = [];
	/** digits only, ISBN-10 or ISBN-13 */
	public ?string $isbn = null;
	public ?string $language = null;
	public ?string $publisher = null;
	public ?string $published = null;
	public ?string $description = null;
	/** @var string[] */
	public array $subjects = [];
	/** raw image data */
	public ?string $cover = null;

	/**
	 * The known values of $overrides replace the ones of $base
	 */
	public static function merge(?self $overrides, ?self $base): self {
		$merged = new self();
		foreach ([$base, $overrides] as $meta) {
			if ($meta === null) {
				continue;
			}
			foreach (['title', 'isbn', 'language', 'publisher', 'published', 'description', 'cover'] as $field) {
				if ($meta->$field !== null && $meta->$field !== '') {
					$merged->$field = $meta->$field;
				}
			}
			if ($meta->authors !== []) {
				$merged->authors = $meta->authors;
			}
			if ($meta->subjects !== []) {
				$merged->subjects = $meta->subjects;
			}
		}
		return $merged;
	}

	public function isEmpty(): bool {
		return $this->title === null && $this->authors === [] && $this->isbn === null && $this->language === null
			&& $this->publisher === null && $this->published === null && $this->description === null;
	}
}
