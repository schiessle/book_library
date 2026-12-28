<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Service;

use OCA\BookLibrary\Db\Book;

/**
 * Finds the book in the library a new book is a duplicate of: one with the
 * same ISBN, or with the same title and, if both have authors, one author
 * in common. Case, punctuation and spacing don't matter. The same rules are
 * used in the frontend, see src/duplicates.js.
 */
class BookComparer {
	/**
	 * @param array<Book> $books the books in the library
	 */
	public function findDuplicate(BookMetadata $meta, array $books): ?Book {
		$title = self::normalize($meta->title);
		$authors = array_map(fn (array $author) => self::normalize($author['name']), $meta->authors);
		$byTitle = null;
		foreach ($books as $book) {
			if ($meta->isbn !== null && $book->getIsbn() === $meta->isbn) {
				return $book;
			}
			if ($byTitle === null && $title !== '' && self::normalize($book->getTitle()) === $title
				&& self::shareAuthor($authors, array_map(fn (array $author) => self::normalize($author['name']), $book->getAuthorList()))) {
				$byTitle = $book;
			}
		}
		return $byTitle;
	}

	/**
	 * Lower case, words separated by single spaces, without punctuation
	 */
	public static function normalize(?string $text): string {
		$text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($text ?? '')) ?? '';
		return trim($text);
	}

	/**
	 * @param string[] $a
	 * @param string[] $b
	 */
	private static function shareAuthor(array $a, array $b): bool {
		$a = array_filter($a);
		$b = array_filter($b);
		return $a === [] || $b === [] || array_intersect($a, $b) !== [];
	}
}
