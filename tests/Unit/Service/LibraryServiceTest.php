<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Service;

use OCA\BookLibrary\Db\Book;
use OCA\BookLibrary\Db\BookMapper;
use OCA\BookLibrary\Service\CoverService;
use OCA\BookLibrary\Service\EpubParser;
use OCA\BookLibrary\Service\LibraryException;
use OCA\BookLibrary\Service\LibraryService;
use OCA\BookLibrary\Service\TagService;
use OCP\Config\IUserConfig;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IFilenameValidator;
use OCP\Files\IRootFolder;
use OCP\IL10N;
use OCP\ITempManager;
use OCP\IUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class LibraryServiceTest extends TestCase {
	private const ROOT = '/alice/files/books';

	private BookMapper&MockObject $mapper;
	private TagService&MockObject $tags;
	private Folder&MockObject $root;
	private IUser&MockObject $user;
	private LibraryService $service;
	private int $nextId = 100;

	protected function setUp(): void {
		parent::setUp();
		$this->user = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn('alice');

		$userConfig = $this->createMock(IUserConfig::class);
		$userConfig->method('getValueString')->willReturnArgument(3); // the default path
		$this->root = $this->folder(self::ROOT);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('get')->with('/books')->willReturn($this->root);
		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->with('alice')->willReturn($userFolder);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $params = []) => vsprintf($text, $params));

		$this->mapper = $this->createMock(BookMapper::class);
		$this->tags = $this->createMock(TagService::class);
		$this->service = new LibraryService(
			$rootFolder,
			$userConfig,
			$this->mapper,
			$this->createMock(EpubParser::class),
			$this->createMock(CoverService::class),
			$this->tags,
			$this->createMock(IFilenameValidator::class),
			$l10n,
			$this->createMock(ITempManager::class),
			$this->createMock(LoggerInterface::class),
		);
	}

	private function folder(string $path): Folder&MockObject {
		$folder = $this->createMock(Folder::class);
		$folder->method('getId')->willReturn($this->nextId++);
		$folder->method('getPath')->willReturn($path);
		$folder->method('getName')->willReturn(basename($path));
		return $folder;
	}

	/**
	 * An epub file at the given path relative to the library
	 */
	private function epub(string $relativePath, int $mtime = 1000): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($this->nextId++);
		$file->method('getPath')->willReturn(self::ROOT . '/' . $relativePath);
		$file->method('getName')->willReturn(basename($relativePath));
		$file->method('getMTime')->willReturn($mtime);
		$file->method('getSize')->willReturn(1234);
		$file->method('getMimetype')->willReturn('application/epub+zip');
		$parent = $this->folder(dirname(self::ROOT . '/' . $relativePath));
		$file->method('getParent')->willReturn($parent);
		return $file;
	}

	/**
	 * Book "Shelf/Book/book.epub" with the given reading status
	 */
	private function existingBook(string $status = Book::STATUS_UNREAD): Book {
		$file = $this->epub('Shelf/Book/book.epub');
		$folder = $file->getParent();
		$folder->method('getDirectoryListing')->willReturn([$file]);
		$this->root->method('getFirstNodeById')->with($folder->getId())->willReturn($folder);
		$book = new Book();
		$book->setId(1);
		$book->setUserId('alice');
		$book->setFolderId($folder->getId());
		$book->setFileId($file->getId());
		$book->setStatus($status);
		$book->resetUpdatedFields();
		$this->mapper->method('findByFolderId')->willReturn($book);
		$this->tags->method('getTagsForFolders')->willReturn([]);
		return $book;
	}

	public static function invalidChanges(): array {
		return [
			'title too long' => [['title' => str_repeat('x', 513)], 'The title must not be longer than 512 characters'],
			'author too long' => [['authors' => [str_repeat('x', 256)]], 'Author names must not be longer than 255 characters'],
			'unknown status' => [['status' => 'burnt'], 'Unknown reading status'],
			'rating unread book' => [['rating' => 4], 'Only books you have read can be rated'],
			'rating too high' => [['status' => 'read', 'rating' => 6], 'The rating must be between 1 and 5 stars'],
			'rating no number' => [['status' => 'read', 'rating' => 'x'], 'The rating must be between 1 and 5 stars'],
			'finished in the future' => [['status' => 'read', 'finishedAt' => time() + 7 * 86400], 'Invalid finish date'],
			'hidden shelf' => [['shelf' => '.hidden', 'tags' => ['new tag']], 'Invalid shelf name'],
		];
	}

	#[DataProvider('invalidChanges')]
	public function testInvalidChangesChangeNothing(array $changes, string $message): void {
		$book = $this->existingBook();
		$this->mapper->expects($this->never())->method('update');
		$this->tags->expects($this->never())->method('setTags');

		$this->expectException(LibraryException::class);
		$this->expectExceptionMessage($message);
		$this->service->updateBook($this->user, $book->getFolderId(), $changes);
	}

	public function testFinishingABookTakesItOffUpNext(): void {
		$book = $this->existingBook();
		$book->setUpNext(3);
		$book->resetUpdatedFields();
		$this->mapper->expects($this->once())->method('update')->with($book)->willReturnArgument(0);

		$this->service->updateBook($this->user, $book->getFolderId(), ['status' => 'read', 'rating' => '5']);

		$this->assertSame(Book::STATUS_READ, $book->getStatus());
		$this->assertSame(5, $book->getRating());
		$this->assertNull($book->getUpNext());
		$this->assertEqualsWithDelta(time(), $book->getFinishedAt(), 5);
	}

	public function testRatingIsKeptWhenReadingAgain(): void {
		$book = $this->existingBook(Book::STATUS_READ);
		$book->setRating(4);
		$book->resetUpdatedFields();

		$this->service->updateBook($this->user, $book->getFolderId(), ['status' => 'reading']);

		$this->assertSame(4, $book->getRating());
		$this->assertNull($book->getFinishedAt());
	}

	public function testRatingCanBeRemovedFromAnyBook(): void {
		$book = $this->existingBook(Book::STATUS_READING);
		$book->setRating(4);
		$book->resetUpdatedFields();

		$this->service->updateBook($this->user, $book->getFolderId(), ['rating' => '']);

		$this->assertNull($book->getRating());
	}

	public function testBookOutsideOfTheLibraryIsNotFound(): void {
		$this->root->method('getFirstNodeById')->willReturn(null);

		$this->expectException(LibraryException::class);
		$this->expectExceptionCode(0);
		try {
			$this->service->getBook($this->user, 42);
		} catch (LibraryException $e) {
			$this->assertSame(404, $e->getStatus());
			throw $e;
		}
	}

	public function testScanFindsBooksAndLooseFilesWithoutChangingAnything(): void {
		$onShelf = $this->epub('Science Fiction/Dune/dune.epub');
		$withoutShelf = $this->epub('Emma/emma.epub');
		$looseOnShelf = $this->epub('Science Fiction/loose.epub');
		$looseInRoot = $this->epub('root.epub');
		$hidden = $this->epub('.archive/Old/old.epub');
		$this->root->method('searchByMime')->willReturn([$onShelf, $withoutShelf, $looseOnShelf, $looseInRoot, $hidden]);
		$this->root->method('getDirectoryListing')->willReturn([
			$this->folder(self::ROOT . '/Science Fiction'),
			$this->folder(self::ROOT . '/Emma'),
			$this->folder(self::ROOT . '/Empty shelf'),
		]);
		$this->root->expects($this->never())->method('newFolder');
		$this->mapper->method('findAllForUser')->willReturn([]);
		$this->mapper->expects($this->never())->method('insert');
		$this->tags->method('getTagsForFolders')->willReturn([]);
		$this->tags->method('getAssignableTags')->willReturn([]);

		$library = $this->service->getLibrary($this->user);

		$books = array_column($library['books'], 'shelf', 'fileName');
		$this->assertSame(['dune.epub' => 'Science Fiction', 'emma.epub' => null], $books);
		$this->assertSame(['/books/Science Fiction/loose.epub', '/books/root.epub'], array_column($library['looseFiles'], 'path'));
		$this->assertSame([['name' => 'Empty shelf', 'count' => 0], ['name' => 'Science Fiction', 'count' => 1]], $library['shelves']);
		// not indexed yet, so the folder name is used as title
		$this->assertSame(2, $library['pending']);
		$this->assertSame(['Dune', 'Emma'], array_column($library['books'], 'title'));
	}

	public function testTheBookIdIsTheFolderId(): void {
		$book = $this->existingBook();

		$result = $this->service->getBook($this->user, $book->getFolderId());

		$this->assertSame($book->getFolderId(), $result['id']);
		$this->assertSame($book->getFileId(), $result['fileId']);
		$this->assertSame('Shelf', $result['shelf']);
		$this->assertSame('/books/Shelf/Book', $result['path']);
	}

	public function testAShelfIsNotABook(): void {
		$shelf = $this->folder(self::ROOT . '/Classics');
		$shelf->method('searchByMime')->willReturn([$this->epub('Classics/Emma/emma.epub')]);
		$this->root->method('getFirstNodeById')->willReturn($shelf);

		try {
			$this->service->getBook($this->user, $shelf->getId());
			$this->fail('A shelf was returned as book');
		} catch (LibraryException $e) {
			$this->assertSame(404, $e->getStatus());
		}
	}

	public function testABookFolderWithoutEpubIsNotFound(): void {
		$folder = $this->folder(self::ROOT . '/Shelf/Empty');
		$folder->method('getDirectoryListing')->willReturn([]);
		$this->root->method('getFirstNodeById')->willReturn($folder);

		try {
			$this->service->getBook($this->user, $folder->getId());
			$this->fail('A folder without EPUB was returned as book');
		} catch (LibraryException $e) {
			$this->assertSame(404, $e->getStatus());
		}
	}

	public function testAReplacedEpubIsIndexedAgain(): void {
		$file = $this->epub('Emma/emma.epub');
		$this->root->method('searchByMime')->willReturn([$file]);
		$this->root->method('getDirectoryListing')->willReturn([$file->getParent()]);
		$book = new Book();
		$book->setFolderId($file->getParent()->getId());
		$book->setFileId($file->getId() + 1000); // the EPUB which was there before
		$book->setFileMtime($file->getMTime());
		$this->mapper->method('findAllForUser')->willReturn([$book->getFolderId() => $book]);
		$this->tags->method('getTagsForFolders')->willReturn([]);
		$this->tags->method('getAssignableTags')->willReturn([]);

		$library = $this->service->getLibrary($this->user);

		$this->assertSame(1, $library['pending']);
		$this->assertSame(0, $library['removed']);
		$this->assertSame($book->getFolderId(), $library['books'][0]['id']);
	}

	public function testHomeFolderCanNotBeTheLibrary(): void {
		$this->expectException(LibraryException::class);
		$this->service->setLibraryPath($this->user, '//');
	}
}
