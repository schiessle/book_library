<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Dashboard;

use OCA\BookLibrary\Dashboard\RecentlyFinishedWidget;
use OCA\BookLibrary\Dashboard\UpNextWidget;
use OCA\BookLibrary\Db\Book;
use OCA\BookLibrary\Db\BookMapper;
use OCA\BookLibrary\Service\LibraryService;
use OCP\Dashboard\Model\WidgetItem;
use OCP\Dashboard\Model\WidgetItems;
use OCP\IDateTimeFormatter;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class WidgetsTest extends TestCase {
	private BookMapper&MockObject $books;
	private IL10N&MockObject $l10n;
	private IURLGenerator&MockObject $urlGenerator;

	protected function setUp(): void {
		parent::setUp();
		$this->books = $this->createMock(BookMapper::class);
		$this->l10n = $this->createMock(IL10N::class);
		$this->l10n->method('t')->willReturnCallback(fn (string $text, array $params = []) => vsprintf($text, $params));
		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->urlGenerator->method('linkToRoute')->willReturnCallback(
			fn (string $route, array $params = []) => '/' . $route . ($params === [] ? '' : '?' . http_build_query($params)),
		);
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturnCallback(
			fn (string $route, array $params = []) => 'https://cloud/' . $route . '?' . http_build_query($params),
		);
		$this->urlGenerator->method('imagePath')->willReturnCallback(fn (string $app, string $image) => "/$app/img/$image");
		$this->urlGenerator->method('getAbsoluteURL')->willReturnCallback(fn (string $url) => 'https://cloud' . $url);
	}

	private function book(int $folderId, string $title, ?int $rating = null, bool $cover = false, bool $paper = false): Book {
		$book = new Book();
		$book->setFolderId($folderId);
		$book->setFileId($paper ? null : $folderId + 1000);
		$book->setTitle($title);
		$book->setAuthorList([['name' => 'Jane Austen', 'sortName' => null]]);
		$book->setRating($rating);
		$book->setHasCover($cover);
		$book->setSourceVersion('v1');
		$book->setFinishedAt(1767225600);
		return $book;
	}

	/**
	 * @return list<array{0: string, 1: string}> title and subtitle of the items
	 */
	private function titles(WidgetItems $items): array {
		return array_map(fn (WidgetItem $item) => [$item->getTitle(), $item->getSubtitle()], $items->getItems());
	}

	public function testUpNextShowsTheBooksWithTheirCoverAndLink(): void {
		$this->books->expects($this->once())->method('findUpNext')->with('alice', 5)
			->willReturn([$this->book(1, 'Emma', cover: true), $this->book(2, 'Persuasion')]);
		$widget = new UpNextWidget($this->l10n, $this->urlGenerator, $this->books);
		$items = $widget->getItemsV2('alice', null, 5)->getItems();

		$this->assertSame(['Emma', 'Jane Austen'], [$items[0]->getTitle(), $items[0]->getSubtitle()]);
		$this->assertSame('https://cloud/book_library.page.open?fileId=1', $items[0]->getLink());
		$this->assertSame('https://cloud/book_library.cover.get?id=1&v=' . crc32('v1'), $items[0]->getIconUrl());
		$this->assertSame('https://cloud/book_library/img/app-dark.svg', $items[1]->getIconUrl());
		$this->assertSame('https://cloud/book_library.page.index#/upnext', $widget->getUrl());
	}

	public function testRecentlyFinishedSaysWhatIsMissing(): void {
		$this->books->method('findRecentlyFinished')->willReturn([
			$this->book(1, 'Emma'),
			$this->book(2, 'Persuasion', 4),
			$this->book(3, 'Mansfield Park'),
			$this->book(4, 'Pride and Prejudice', 5),
			$this->book(5, 'Sense and Sensibility', 5),
			$this->book(6, 'Northanger Abbey', 3),
			$this->book(7, 'Lady Susan', 4, paper: true),
			$this->book(8, 'Sanditon', paper: true),
		]);
		// book id => [notes, highlights]
		$files = [1 => [false, false], 2 => [false, true], 3 => [true, true], 4 => [true, true], 5 => [true, false], 6 => [false, false], 7 => [true, false], 8 => [false, false]];
		$user = $this->createMock(IUser::class);
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->with('alice')->willReturn($user);
		$library = $this->createMock(LibraryService::class);
		$library->method('hasTextFiles')->willReturnCallback(
			fn (IUser $user, int $id) => ['notes' => $files[$id][0], 'highlights' => $files[$id][1]],
		);
		$dateFormatter = $this->createMock(IDateTimeFormatter::class);
		$dateFormatter->method('formatDate')->with(1767225600, 'long')->willReturn('January 1, 2026');

		$widget = new RecentlyFinishedWidget($this->l10n, $this->urlGenerator, $this->books, $library, $userManager, $dateFormatter);
		$this->assertSame([
			['Emma', 'No rating yet'],
			['Persuasion', 'No notes yet'],
			['Mansfield Park', 'No rating yet'],
			['Pride and Prejudice', 'Finished on January 1, 2026'],
			['Sense and Sensibility', 'No highlights yet'],
			['Northanger Abbey', 'No notes yet'],
			// paper books have no highlights
			['Lady Susan', 'Finished on January 1, 2026'],
			['Sanditon', 'No rating yet'],
		], $this->titles($widget->getItemsV2('alice')));
	}

	public function testRecentlyFinishedOfAnUnknownUserIsEmpty(): void {
		$this->books->expects($this->never())->method('findRecentlyFinished');
		$widget = new RecentlyFinishedWidget(
			$this->l10n, $this->urlGenerator, $this->books,
			$this->createMock(LibraryService::class), $this->createMock(IUserManager::class), $this->createMock(IDateTimeFormatter::class),
		);
		$this->assertSame([], $widget->getItemsV2('nobody')->getItems());
	}
}
