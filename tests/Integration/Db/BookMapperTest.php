<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Integration\Db;

use OCA\BookLibrary\Db\Book;
use OCA\BookLibrary\Db\BookMapper;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Runs against the database of the instance, only touches rows of its own test users
 */
#[Group('DB')]
class BookMapperTest extends TestCase {
	private const USERS = ['booklib-test-alice', 'booklib-test-bob'];
	// far above the file ids of a test instance
	private const FOLDER_ID = 900_000_000;

	private BookMapper $mapper;

	protected function setUp(): void {
		parent::setUp();
		$this->mapper = new BookMapper(Server::get(IDBConnection::class));
		$this->cleanUp();
	}

	protected function tearDown(): void {
		$this->cleanUp();
		parent::tearDown();
	}

	private function cleanUp(): void {
		foreach (self::USERS as $user) {
			$this->mapper->deleteByUser($user);
		}
	}

	private function insert(string $userId, int $folderId, ?int $upNext = null): Book {
		$book = new Book();
		$book->setUserId($userId);
		$book->setFolderId($folderId);
		$book->setFileId($folderId + 1_000_000);
		$book->setTitle('Book ' . $folderId);
		$book->setAuthorList([]);
		$book->setUpNext($upNext);
		return $this->mapper->insert($book);
	}

	public function testFindAndDelete(): void {
		[$alice, $bob] = self::USERS;
		$this->insert($alice, self::FOLDER_ID + 1);
		$this->insert($alice, self::FOLDER_ID + 2);
		$this->insert($bob, self::FOLDER_ID + 2);

		$this->assertSame([self::FOLDER_ID + 1, self::FOLDER_ID + 2], array_keys($this->mapper->findAllForUser($alice)));
		$this->assertSame('Book ' . (self::FOLDER_ID + 2), $this->mapper->findByFolderId($bob, self::FOLDER_ID + 2)->getTitle());
		$this->assertEqualsCanonicalizing([self::FOLDER_ID + 1, self::FOLDER_ID + 2], $this->mapper->findFolderIdsForUser($alice));

		$this->mapper->deleteByUser($alice);

		$this->assertSame([], $this->mapper->findAllForUser($alice));
		$this->assertCount(1, $this->mapper->findAllForUser($bob));
	}

	public function testUsedFolderIdsCountAllUsers(): void {
		[$alice, $bob] = self::USERS;
		$this->insert($alice, self::FOLDER_ID + 1);
		$this->insert($bob, self::FOLDER_ID + 2);

		$used = $this->mapper->findUsedFolderIds([self::FOLDER_ID + 1, self::FOLDER_ID + 2, self::FOLDER_ID + 3]);

		$this->assertEqualsCanonicalizing([self::FOLDER_ID + 1, self::FOLDER_ID + 2], $used);
	}

	public function testMaxUpNext(): void {
		[$alice, $bob] = self::USERS;
		$this->assertSame(-1, $this->mapper->maxUpNext($alice));

		$this->insert($alice, self::FOLDER_ID + 1, 0);
		$this->insert($alice, self::FOLDER_ID + 2, 4);
		$this->insert($bob, self::FOLDER_ID + 3, 9);

		$this->assertSame(4, $this->mapper->maxUpNext($alice));
	}

	public function testOneRowPerUserAndFolder(): void {
		$this->insert(self::USERS[0], self::FOLDER_ID + 1);

		$this->expectException(\OCP\DB\Exception::class);
		$this->insert(self::USERS[0], self::FOLDER_ID + 1);
	}
}
