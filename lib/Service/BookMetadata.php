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
	public const PAPER = 'paper';
	public const EBOOK = 'ebook';
	public const AUDIO = 'audio';
	/** the formats a book can be owned in, in the order they are shown */
	public const FORMATS = [self::PAPER, self::EBOOK, self::AUDIO];
	/**
	 * The formats which can have a link: audiobooks, which are mostly
	 * streamed. Ebooks are added as EPUB file instead.
	 */
	public const LINK_FORMATS = [self::AUDIO];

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
	 * The formats the user has the book in, besides the EPUB file in the
	 * book folder, which always makes it an ebook. Null if they were never
	 * chosen: then a book without EPUB file is a paper book. A book has at
	 * least one format, an empty list without EPUB file is a paper book too.
	 * @var list<string>|null
	 */
	public ?array $formats = null;
	/**
	 * Where the book can be listened to, e.g. a streaming service: a URL by
	 * format, see LINK_FORMATS
	 * @var array<string, string>
	 */
	public array $links = [];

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
			if ($meta->formats !== null) {
				$merged->formats = $meta->formats;
			}
			if ($meta->links !== []) {
				$merged->links = $meta->links;
			}
		}
		return $merged;
	}

	/**
	 * The formats of a book with or without EPUB file, in the order of FORMATS
	 *
	 * @return list<string>
	 */
	public function effectiveFormats(bool $hasEpub): array {
		$formats = $this->formats ?? [];
		if ($hasEpub) {
			$formats[] = self::EBOOK;
		}
		$formats = array_values(array_intersect(self::FORMATS, $formats));
		return $formats === [] ? [self::PAPER] : $formats;
	}

	public function isEmpty(): bool {
		return $this->title === null && $this->authors === [] && $this->isbn === null && $this->language === null
			&& $this->publisher === null && $this->published === null && $this->description === null;
	}
}
