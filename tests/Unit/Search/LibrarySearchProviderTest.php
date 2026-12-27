<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Search;

use OCA\BookLibrary\Db\Book;
use OCA\BookLibrary\Db\BookMapper;
use OCA\BookLibrary\Search\LibrarySearchProvider;
use OCA\BookLibrary\Service\LibraryService;
use OCA\BookLibrary\Service\TagService;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Search\IFilter;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResultEntry;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class LibrarySearchProviderTest extends TestCase {
	private BookMapper&MockObject $books;
	private LibraryService&MockObject $library;
	private TagService&MockObject $tags;
	private IUser&MockObject $user;
	private LibrarySearchProvider $provider;

	protected function setUp(): void {
		parent::setUp();
		$this->user = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn('alice');
		$this->books = $this->createMock(BookMapper::class);
		$this->library = $this->createMock(LibraryService::class);
		$this->tags = $this->createMock(TagService::class);

		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('linkToRoute')->willReturnCallback(
			fn (string $route, array $params = []) => $route . ($params === [] ? '' : '?' . http_build_query($params)),
		);
		$urlGenerator->method('imagePath')->willReturnCallback(fn (string $app, string $image) => "$app/$image");
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$l10n->method('n')->willReturnCallback(fn (string $singular, string $plural, int $count) => str_replace('%n', (string)$count, $count === 1 ? $singular : $plural));

		$this->provider = new LibrarySearchProvider($this->books, $this->library, $this->tags, $urlGenerator, $l10n);
	}

	private function book(int $folderId, string $title, array $authors, bool $cover = false): Book {
		$book = new Book();
		$book->setFolderId($folderId);
		$book->setTitle($title);
		$book->setAuthorList(array_map(fn ($name) => ['name' => $name, 'sortName' => null], $authors));
		$book->setHasCover($cover);
		$book->setSourceVersion('v1');
		return $book;
	}

	private function query(string $term, int $limit = 20, ?int $cursor = null): ISearchQuery {
		$filter = $this->createMock(IFilter::class);
		$filter->method('get')->willReturn($term);
		$query = $this->createMock(ISearchQuery::class);
		$query->method('getFilter')->willReturnMap([['term', $filter]]);
		$query->method('getLimit')->willReturn($limit);
		$query->method('getCursor')->willReturn($cursor);
		return $query;
	}

	/**
	 * @return list<array{0: string, 1: string, 2: string}> title, subline and link of the results
	 */
	private function results(ISearchQuery $query): array {
		$result = $this->provider->search($this->user, $query)->jsonSerialize();
		return array_map(function (SearchResultEntry $entry) {
			$data = $entry->jsonSerialize();
			return [$data['title'], $data['subline'], $data['resourceUrl']];
		}, $result['entries']);
	}

	private function setUpLibrary(): void {
		$this->books->method('search')->willReturn([
			$this->book(1, 'Emma', ['Jane Austen'], true),
			$this->book(2, 'Pride and Prejudice', ['Jane Austen']),
			$this->book(3, 'Good Omens', ['Terry Pratchett', 'Neil Gaiman']),
		]);
		$this->books->method('findFolderIdsForUser')->willReturn([1, 2, 3]);
		$this->library->method('getShelfNames')->willReturn(['Classics', 'Fantasy & Humour']);
		$this->tags->method('getTagsForFolders')->willReturn([
			1 => [['id' => '7', 'name' => 'Classic romance']],
			2 => [['id' => '7', 'name' => 'Classic romance'], ['id' => '8', 'name' => 'Favourites']],
		]);
	}

	public function testAuthorsShelvesAndTagsComeBeforeTheBooks(): void {
		$this->setUpLibrary();
		$this->assertSame([
			['Classics', 'Shelf', 'book_library.page.go?view=shelf&name=Classics'],
			['Classic romance', 'Tag of 2 books', 'book_library.page.go?view=tag&name=7'],
			['Emma', 'Jane Austen', 'book_library.page.open?fileId=1'],
			['Pride and Prejudice', 'Jane Austen', 'book_library.page.open?fileId=2'],
			['Good Omens', 'Terry Pratchett, Neil Gaiman', 'book_library.page.open?fileId=3'],
		], $this->results($this->query('class')));
	}

	public function testOnlyMatchingAuthorsAreFound(): void {
		$this->setUpLibrary();
		$results = $this->results($this->query('GAIMAN'));
		$this->assertSame(['Neil Gaiman', '1 book', 'book_library.page.go?view=author&name=Neil+Gaiman'], $results[0]);
		$this->assertNotContains('Terry Pratchett', array_column($results, 0));
	}

	public function testResultsArePaginated(): void {
		$this->setUpLibrary();
		$first = $this->provider->search($this->user, $this->query('class', 2))->jsonSerialize();
		$this->assertTrue($first['isPaginated']);
		$this->assertSame(2, $first['cursor']);
		$second = $this->provider->search($this->user, $this->query('class', 2, 4))->jsonSerialize();
		$this->assertFalse($second['isPaginated']);
		$this->assertCount(1, $second['entries']);
	}

	public function testCoverIsTheThumbnail(): void {
		$this->setUpLibrary();
		$entries = $this->provider->search($this->user, $this->query('emma'))->jsonSerialize()['entries'];
		$emma = $entries[0]->jsonSerialize();
		$this->assertSame('book_library.cover.get?id=1&v=' . crc32('v1'), $emma['thumbnailUrl']);
		$pride = $entries[1]->jsonSerialize();
		$this->assertSame('', $pride['thumbnailUrl']);
	}

	public function testEmptyTermFindsNothing(): void {
		$this->books->expects($this->never())->method('search');
		$this->assertSame([], $this->results($this->query('  ')));
	}
}
