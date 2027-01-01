<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Service;

use OCA\BookLibrary\Db\Book;
use OCA\BookLibrary\Db\BookMapper;
use OCA\BookLibrary\Db\BookShare;
use OCA\BookLibrary\Db\BookShareMapper;
use OCA\BookLibrary\Service\SharedRatings;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SharedRatingsTest extends TestCase {
	private BookShareMapper&MockObject $shares;
	private SharedRatings $ratings;
	/** @var list<BookShare> */
	private array $links = [];
	/** @var array<string, array<int, Book>> the books of each user, by folder id */
	private array $books = [];

	protected function setUp(): void {
		$this->shares = $this->createMock(BookShareMapper::class);
		$this->shares->method('findConnections')->willReturnCallback(fn (string $userId) => array_values(array_filter(
			$this->links,
			fn (BookShare $link) => $link->getOwnerId() === $userId || $link->getRecipientId() === $userId,
		)));
		$books = $this->createMock(BookMapper::class);
		$books->method('findByFolderIds')->willReturnCallback(fn (string $userId, array $folderIds) => array_intersect_key(
			$this->books[$userId] ?? [],
			array_flip($folderIds),
		));
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('getDisplayName')->willReturnCallback(fn (string $userId) => ucfirst($userId));
		$this->ratings = new SharedRatings($this->shares, $books, $userManager);
	}

	private function share(string $recipient, int $recipientFolderId, int $createdAt = 1000, ?int $endedAt = null): void {
		$link = new BookShare();
		$link->setOwnerId('alice');
		$link->setOwnerFolderId(10);
		$link->setRecipientId($recipient);
		$link->setRecipientFolderId($recipientFolderId);
		$link->setCreatedAt($createdAt);
		$link->setEndedAt($endedAt);
		$this->links[] = $link;
	}

	private function book(string $userId, int $folderId, ?int $rating, string $status = Book::STATUS_READ): void {
		$book = new Book();
		$book->setFolderId($folderId);
		$book->setStatus($status);
		$book->setRating($rating);
		$this->books[$userId][$folderId] = $book;
	}

	public function testTheOwnerSeesTheRatingsOfEveryoneTheySharedTheBookWith(): void {
		$this->share('carol', 30);
		$this->share('bob', 20);
		$this->book('alice', 10, 4);
		$this->book('bob', 20, 5);
		$this->book('carol', 30, null, Book::STATUS_READING);

		$this->assertSame([10 => [
			['userId' => 'bob', 'displayName' => 'Bob', 'rating' => 5],
			['userId' => 'carol', 'displayName' => 'Carol', 'rating' => null],
		]], $this->ratings->forUser('alice'));
	}

	public function testARecipientSeesOnlyTheOwnersRating(): void {
		$this->share('bob', 20);
		$this->share('carol', 30);
		$this->book('alice', 10, 4);
		$this->book('bob', 20, 5);
		$this->book('carol', 30, 2);

		$this->assertSame([20 => [
			['userId' => 'alice', 'displayName' => 'Alice', 'rating' => 4],
		]], $this->ratings->forUser('bob'));
	}

	public function testTheRatingsStayWhenTheShareEnded(): void {
		$this->share('bob', 20, 1000, 2000);
		$this->book('alice', 10, 4);
		$this->book('bob', 20, 5);

		$this->assertSame(5, $this->ratings->forUser('alice')[10][0]['rating']);
		$this->assertSame(4, $this->ratings->forUser('bob')[20][0]['rating']);
	}

	public function testABookReadAgainDoesNotShowItsRating(): void {
		$this->share('bob', 20);
		$this->book('alice', 10, 4, Book::STATUS_READING);
		$this->book('bob', 20, 5);

		$this->assertNull($this->ratings->forUser('bob')[20][0]['rating']);
	}

	public function testSomeoneWhoRemovedTheBookIsLeftOut(): void {
		$this->share('bob', 20);
		$this->share('carol', 30);
		$this->book('alice', 10, 4);
		$this->book('carol', 30, 3);

		$this->assertSame(['carol'], array_column($this->ratings->forUser('alice')[10], 'userId'));
	}

	public function testABookSharedTwiceWithTheSameUserShowsTheirRatingOnce(): void {
		$this->share('bob', 20, 1000, 2000);
		$this->share('bob', 21, 3000);
		$this->book('alice', 10, 4);
		$this->book('bob', 20, 5);
		$this->book('bob', 21, null, Book::STATUS_UNREAD);

		$this->assertSame([10 => [
			['userId' => 'bob', 'displayName' => 'Bob', 'rating' => 5],
		]], $this->ratings->forUser('alice'));
	}

	public function testWithoutSharedBooksThereIsNothingToLookUp(): void {
		$this->assertSame([], $this->ratings->forUser('alice'));
	}
}
