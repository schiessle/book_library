<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Service;

use OCA\BookLibrary\Db\Book;
use OCA\BookLibrary\Service\BookComparer;
use OCA\BookLibrary\Service\BookMetadata;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BookComparerTest extends TestCase {
	/**
	 * @param list<string> $authors
	 */
	private function book(int $id, string $title, array $authors = [], ?string $isbn = null): Book {
		$book = new Book();
		$book->setFolderId($id);
		$book->setTitle($title);
		$book->setAuthorList(array_map(fn (string $name) => ['name' => $name, 'sortName' => null], $authors));
		$book->setIsbn($isbn);
		return $book;
	}

	/**
	 * @param list<string> $authors
	 */
	private function meta(?string $title, array $authors = [], ?string $isbn = null): BookMetadata {
		$meta = new BookMetadata();
		$meta->title = $title;
		$meta->authors = array_map(fn (string $name) => ['name' => $name, 'sortName' => null], $authors);
		$meta->isbn = $isbn;
		return $meta;
	}

	public static function cases(): array {
		return [
			'same isbn, other title' => [['Wilder Wald', [], '9783551657114'], 2],
			'same title and author' => [['die schule der magischen tiere 11 – wilder, wilder wald', ['Margit Auer']], 2],
			'same title, no author' => [['Die Schule der magischen Tiere 11: Wilder, wilder Wald!', []], 2],
			'same title, other author' => [['Emma', ['Somebody Else']], null],
			'other volume of the series' => [['Die Schule der magischen Tiere 12', ['Margit Auer']], null],
			'other isbn, other title' => [['Dune', ['Frank Herbert'], '9780441013593'], null],
			'no title' => [[null, ['Jane Austen']], null],
		];
	}

	#[DataProvider('cases')]
	public function testFindDuplicate(array $meta, ?int $expected): void {
		$books = [
			$this->book(1, 'Emma', ['Jane Austen']),
			$this->book(2, 'Die Schule der magischen Tiere 11: Wilder, wilder Wald!', ['Margit Auer'], '9783551657114'),
		];

		$duplicate = (new BookComparer())->findDuplicate($this->meta(...$meta), $books);

		$this->assertSame($expected, $duplicate?->getFolderId());
	}

	public function testTheIsbnWinsOverTheTitle(): void {
		$books = [$this->book(1, 'Emma', ['Jane Austen']), $this->book(2, 'Emma (annotated)', [], '9780141439587')];

		$duplicate = (new BookComparer())->findDuplicate($this->meta('Emma', ['Jane Austen'], '9780141439587'), $books);

		$this->assertSame(2, $duplicate?->getFolderId());
	}
}
