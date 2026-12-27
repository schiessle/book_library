<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Highlights;

use OCA\BookLibrary\Highlights\BookMatcher;
use OCA\BookLibrary\Highlights\RemoteBook;
use PHPUnit\Framework\TestCase;

class BookMatcherTest extends TestCase {
	private const BOOK = [
		'title' => 'Pride and Prejudice',
		'authors' => ['Jane Austen'],
		'isbn' => null,
		'fileName' => 'pride-and-prejudice.epub',
		'size' => 1000,
		'md5' => 'aabbccddeeff00112233445566778899',
	];

	private BookMatcher $matcher;

	protected function setUp(): void {
		parent::setUp();
		$this->matcher = new BookMatcher();
	}

	public function testTheSameFileIsAMatch(): void {
		$same = new RemoteBook('2', 'Something else', md5: 'AABBCCDDEEFF00112233445566778899');
		$result = $this->matcher->match(self::BOOK, [new RemoteBook('1', 'Pride and Prejudice', ['Jane Austen']), $same]);

		$this->assertSame($same, $result['match']);
	}

	public function testTitleAndAuthorAreAMatch(): void {
		$book = new RemoteBook('1', 'Pride and prejudice', ['Jane Austen']);
		$result = $this->matcher->match(self::BOOK, [new RemoteBook('2', 'Emma', ['Jane Austen']), $book]);

		$this->assertSame($book, $result['match']);
		$this->assertSame(['1', '2'], array_map(fn (RemoteBook $book) => $book->id, $result['ranked']));
	}

	public function testTheIsbnIsAMatch(): void {
		$book = new RemoteBook('1', 'Stolz und Vorurteil', isbn: '978-3-15-011837-5');
		$result = $this->matcher->match([...self::BOOK, 'isbn' => '9783150118375'], [$book]);

		$this->assertSame($book, $result['match']);
	}

	public function testTwoEqualCandidatesAreNoMatch(): void {
		$result = $this->matcher->match(self::BOOK, [
			new RemoteBook('1', 'Pride and Prejudice', ['Jane Austen']),
			new RemoteBook('2', 'Pride and Prejudice', ['Jane Austen']),
		]);

		$this->assertNull($result['match']);
		$this->assertCount(2, $result['ranked']);
	}

	public function testAPartOfTheTitleIsNoMatch(): void {
		$result = $this->matcher->match(self::BOOK, [new RemoteBook('1', 'Pride and Prejudice and Zombies')]);

		$this->assertNull($result['match']);
	}
}
