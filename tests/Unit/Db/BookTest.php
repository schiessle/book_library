<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\EbookLibrary\Tests\Unit\Db;

use OCA\EbookLibrary\Db\Book;
use PHPUnit\Framework\TestCase;

class BookTest extends TestCase {
	public function testAuthorList(): void {
		$book = new Book();
		$authors = [
			['name' => 'Terry Pratchett', 'sortName' => 'Pratchett, Terry'],
			['name' => 'Neil Gaiman', 'sortName' => null],
		];
		$book->setAuthorList($authors);

		$this->assertSame($authors, $book->getAuthorList());
		$this->assertSame('Terry Pratchett, Neil Gaiman', $book->getAuthor());
	}

	public function testNoAuthors(): void {
		$book = new Book();
		$book->setAuthorList([]);

		$this->assertSame([], $book->getAuthorList());
		$this->assertNull($book->getAuthor());
	}

	public function testDisplayStringIsTruncated(): void {
		$book = new Book();
		$book->setAuthorList(array_map(fn (int $i) => ['name' => str_repeat('a', 100) . $i, 'sortName' => null], range(1, 10)));

		$this->assertSame(512, mb_strlen((string)$book->getAuthor()));
		$this->assertCount(10, $book->getAuthorList());
	}

	public function testInvalidJsonGivesEmptyList(): void {
		$book = new Book();
		$book->setAuthors('not json');

		$this->assertSame([], $book->getAuthorList());
	}
}
