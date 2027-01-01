<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Service;

use OCA\BookLibrary\Db\Book;
use OCA\BookLibrary\Db\BookMapper;
use OCA\BookLibrary\Db\BookShare;
use OCA\BookLibrary\Db\BookShareMapper;
use OCA\BookLibrary\Db\HighlightLinkMapper;
use OCA\BookLibrary\Service\BookComparer;
use OCA\BookLibrary\Service\BookEntry;
use OCA\BookLibrary\Service\BookMetadata;
use OCA\BookLibrary\Service\CoverService;
use OCA\BookLibrary\Service\EpubParser;
use OCA\BookLibrary\Service\HistoryService;
use OCA\BookLibrary\Service\LibraryException;
use OCA\BookLibrary\Service\LibraryService;
use OCA\BookLibrary\Service\OpfWriter;
use OCA\BookLibrary\Service\SharedRatings;
use OCA\BookLibrary\Service\ShareLookup;
use OCA\BookLibrary\Service\TagService;
use OCP\Config\IUserConfig;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IFilenameValidator;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IL10N;
use OCP\ITempManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class LibraryServiceTest extends TestCase {
	private const ROOT = '/alice/files/books';

	private BookMapper&MockObject $mapper;
	private TagService&MockObject $tags;
	private BookShareMapper&MockObject $shares;
	private ShareLookup&MockObject $shareLookup;
	private SharedRatings&MockObject $sharedRatings;
	private Folder&MockObject $root;
	private IUser&MockObject $user;
	private IRootFolder&MockObject $rootFolder;
	private LibraryService $service;
	private int $nextId = 100;
	/** @var array<string, Folder> home folders by user id */
	private array $userFolders = [];
	private ?Book $inserted = null;
	/** @var array<string, array<string, list<File>>> results of Folder::search() by folder path and query */
	private array $searches = [];
	/** @var list<array{type: string, folderId: int, data: array<string, mixed>, occurredAt: ?int}> recorded history events */
	private array $events = [];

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
		$this->userFolders['alice'] = $userFolder;
		$rootFolder->method('getUserFolder')->willReturnCallback(fn (string $uid) => $this->userFolders[$uid] ?? throw new NotFoundException($uid));
		$this->rootFolder = $rootFolder;

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $params = []) => vsprintf($text, $params));

		$filenameValidator = $this->createMock(IFilenameValidator::class);
		$filenameValidator->method('sanitizeFilename')->willReturnArgument(0);
		$this->mapper = $this->createMock(BookMapper::class);
		$this->mapper->method('update')->willReturnArgument(0);
		$this->mapper->method('insert')->willReturnCallback(fn (Book $book) => $this->inserted = $book);
		$this->tags = $this->createMock(TagService::class);
		$this->shares = $this->createMock(BookShareMapper::class);
		$this->shareLookup = $this->createMock(ShareLookup::class);
		$this->sharedRatings = $this->createMock(SharedRatings::class);
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('getDisplayName')->willReturnMap([['bob', 'Bob Builder']]);
		$history = $this->createMock(HistoryService::class);
		$history->method('record')->willReturnCallback(function (string $userId, int $folderId, string $type, array $data = [], ?int $occurredAt = null): void {
			$this->events[] = ['type' => $type, 'folderId' => $folderId, 'data' => $data, 'occurredAt' => $occurredAt];
		});
		$this->service = new LibraryService(
			$rootFolder,
			$userConfig,
			$this->mapper,
			$this->createMock(HighlightLinkMapper::class),
			new EpubParser(),
			new OpfWriter(),
			$this->createMock(CoverService::class),
			$this->tags,
			$filenameValidator,
			$l10n,
			$this->createMock(ITempManager::class),
			$history,
			new BookComparer(),
			$this->shares,
			$this->shareLookup,
			$this->sharedRatings,
			$userManager,
			$this->createMock(LoggerInterface::class),
		);
	}

	private function folder(string $path): Folder&MockObject {
		$folder = $this->createMock(Folder::class);
		$folder->method('getId')->willReturn($this->nextId++);
		$folder->method('getPath')->willReturn($path);
		$folder->method('getName')->willReturn(basename($path));
		$folder->method('search')->willReturnCallback(fn (string $query) => $this->searches[$path][$query] ?? []);
		return $folder;
	}

	/**
	 * An epub file at the given path relative to the library
	 */
	private function epub(string $relativePath, int $mtime = 1000): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($this->nextId++);
		$file->method('getPath')->willReturn(self::ROOT . '/' . $relativePath);
		$file->method('getInternalPath')->willReturn('files/books/' . $relativePath);
		$file->method('getName')->willReturn(basename($relativePath));
		$file->method('getMTime')->willReturn($mtime);
		$file->method('getSize')->willReturn(1234);
		$file->method('getMimetype')->willReturn('application/epub+zip');
		$file->method('fopen')->willReturn(false);
		$parent = $this->folder(dirname(self::ROOT . '/' . $relativePath));
		$file->method('getParent')->willReturn($parent);
		return $file;
	}

	/**
	 * Book "Shelf/Book/book.epub" with the given reading status
	 */
	private function existingBook(string $status = Book::STATUS_UNREAD, ?string $opf = null): Book {
		$file = $this->epub('Shelf/Book/book.epub');
		$folder = $file->getParent();
		$folder->method('getDirectoryListing')->willReturn($opf === null ? [$file] : [$file, $this->opf('Shelf/Book/metadata.opf', $opf)]);
		$this->root->method('getFirstNodeById')->with($folder->getId())->willReturn($folder);
		$book = new Book();
		$book->setId(1);
		$book->setUserId('alice');
		$book->setFolderId($folder->getId());
		$book->setFileId($file->getId());
		$book->setTitle('Emma');
		$book->setAuthorList([['name' => 'Jane Austen', 'sortName' => null]]);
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
			'invalid isbn' => [['isbn' => '978-0-316-08068-3', 'tags' => ['new tag']], '"978-0-316-08068-3" is not a valid ISBN'],
			'invalid language' => [['language' => 'english!', 'status' => 'read'], 'Invalid language'],
			'publisher too long' => [['publisher' => str_repeat('x', 513)], 'Publisher must not be longer than 512 characters'],
			'unknown format' => [['formats' => ['vinyl'], 'tags' => ['new tag']], 'Unknown format'],
			'formats no list' => [['formats' => 'paper'], 'Unknown format'],
			'script link' => [['links' => ['audio' => 'javascript:alert(1)'], 'tags' => ['new tag']], 'Please enter a link starting with https://'],
			'link without host' => [['links' => ['audio' => 'https://']], 'Please enter a link starting with https://'],
			'link for ebook' => [['links' => ['ebook' => 'https://www.kobo.com/ebook/emma']], 'Invalid value for links'],
			'link for paper' => [['links' => ['paper' => 'https://example.org/']], 'Invalid value for links'],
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

		$this->assertSame([
			['type' => 'finished', 'folderId' => $book->getFolderId(), 'data' => [
				'title' => 'Emma', 'authors' => ['Jane Austen'], 'formats' => ['ebook'], 'shelf' => 'Shelf', 'from' => 'unread', 'upNext' => true,
			], 'occurredAt' => $book->getFinishedAt()],
			['type' => 'rated', 'folderId' => $book->getFolderId(), 'data' => ['rating' => 5, 'previous' => null], 'occurredAt' => null],
		], $this->events);
	}

	public function testAFinishDateInThePastIsRecordedAsSuch(): void {
		$book = $this->existingBook(Book::STATUS_READING);

		$this->service->updateBook($this->user, $book->getFolderId(), ['status' => 'read', 'finishedAt' => 1700000000]);

		$this->assertCount(1, $this->events);
		$this->assertSame('finished', $this->events[0]['type']);
		$this->assertSame('reading', $this->events[0]['data']['from']);
		$this->assertSame(1700000000, $this->events[0]['occurredAt']);
	}

	public function testACorrectedFinishDateReplacesTheOldOne(): void {
		$book = $this->existingBook(Book::STATUS_READ);
		$book->setFinishedAt(1700000000);
		$book->resetUpdatedFields();

		$this->service->updateBook($this->user, $book->getFolderId(), ['finishedAt' => 1690000000]);
		// unchanged, nothing to record
		$this->service->updateBook($this->user, $book->getFolderId(), ['finishedAt' => 1690000000]);

		$this->assertCount(1, $this->events);
		$this->assertSame(1700000000, $this->events[0]['data']['replaces']);
		$this->assertSame(1690000000, $this->events[0]['occurredAt']);
	}

	public function testABookReadEarlierHasNoFinishDate(): void {
		$book = $this->existingBook();

		// the rating dialog sends the status again, in case it is still being saved
		$this->service->updateBook($this->user, $book->getFolderId(), ['status' => 'read', 'finishedAt' => null]);

		$this->assertSame(Book::STATUS_READ, $book->getStatus());
		$this->assertNull($book->getFinishedAt());
		$this->assertCount(1, $this->events);
		$this->assertSame('finished', $this->events[0]['type']);
		$this->assertTrue($this->events[0]['data']['earlier']);
		$this->assertArrayNotHasKey('replaces', $this->events[0]['data']);
		$this->assertNull($this->events[0]['occurredAt']);
	}

	public function testMarkedAsReadAndThenReadEarlier(): void {
		$book = $this->existingBook();

		$this->service->updateBook($this->user, $book->getFolderId(), ['status' => 'read']);
		$finishedAt = $book->getFinishedAt();
		$this->service->updateBook($this->user, $book->getFolderId(), ['status' => 'read', 'finishedAt' => null]);

		$this->assertNull($book->getFinishedAt());
		$this->assertCount(2, $this->events);
		$this->assertTrue($this->events[1]['data']['earlier']);
		$this->assertSame($finishedAt, $this->events[1]['data']['replaces']);
	}

	public function testOtherStatusChangesAreRecorded(): void {
		$book = $this->existingBook();

		$this->service->updateBook($this->user, $book->getFolderId(), ['status' => 'reading']);
		$this->service->updateBook($this->user, $book->getFolderId(), ['status' => 'dnf']);
		$this->service->updateBook($this->user, $book->getFolderId(), ['status' => 'dnf']);

		$this->assertSame([
			['type' => 'status', 'folderId' => $book->getFolderId(), 'data' => ['from' => 'unread', 'to' => 'reading'], 'occurredAt' => null],
			['type' => 'status', 'folderId' => $book->getFolderId(), 'data' => ['from' => 'reading', 'to' => 'dnf'], 'occurredAt' => null],
		], $this->events);
	}

	public function testFailedChangesAreNotRecorded(): void {
		$book = $this->existingBook();

		try {
			$this->service->updateBook($this->user, $book->getFolderId(), ['status' => 'read', 'rating' => 6]);
		} catch (LibraryException) {
		}

		$this->assertSame([], $this->events);
	}

	public function testDeletedBooksStayInTheHistory(): void {
		$book = $this->existingBook(Book::STATUS_READ);
		$this->mapper->expects($this->once())->method('delete')->with($book);

		$this->service->deleteBook($this->user, $book->getFolderId());

		$this->assertSame([
			['type' => 'removed', 'folderId' => $book->getFolderId(), 'data' => [
				'title' => 'Emma', 'authors' => ['Jane Austen'], 'formats' => ['ebook'], 'shelf' => 'Shelf',
			], 'occurredAt' => null],
		], $this->events);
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
		$this->assertSame(['emma.epub' => null, 'dune.epub' => 'Science Fiction'], $books, 'sorted by path');
		$this->assertSame(['/books/root.epub', '/books/Science Fiction/loose.epub'], array_column($library['looseFiles'], 'path'));
		$this->assertSame([['name' => 'Empty shelf', 'count' => 0], ['name' => 'Science Fiction', 'count' => 1]], $library['shelves']);
		// not indexed yet, so the folder name is used as title
		$this->assertSame(2, $library['pending']);
		$this->assertSame(['Emma', 'Dune'], array_column($library['books'], 'title'));
	}

	public function testTheBookIdIsTheFolderId(): void {
		$book = $this->existingBook();

		$result = $this->service->getBook($this->user, $book->getFolderId());

		$this->assertSame($book->getFolderId(), $result['id']);
		$this->assertSame($book->getFileId(), $result['fileId']);
		$this->assertSame('Shelf', $result['shelf']);
		$this->assertSame('/books/Shelf/Book', $result['path']);
	}

	public function testAnEpubSharedWithTheUserBelongsToTheUsersFolder(): void {
		// a single file shared with the user is the root of its own mount:
		// getParent() knows the user's path, but has the id of the owner's folder
		$shared = $this->createMock(File::class);
		$shared->method('getId')->willReturn($this->nextId++);
		$shared->method('getPath')->willReturn(self::ROOT . '/Emma/emma.epub');
		$shared->method('getInternalPath')->willReturn('');
		$shared->method('getName')->willReturn('emma.epub');
		$shared->method('getMimetype')->willReturn('application/epub+zip');
		$shared->method('getMTime')->willReturn(1000);
		$shared->method('getParent')->willReturn($this->folder('/owner/files/books/Emma'));
		$folder = $this->folder(self::ROOT . '/Emma');
		$this->rootFolder->method('get')->with(self::ROOT . '/Emma')->willReturn($folder);
		$cover = $this->createMock(File::class);
		$cover->method('getName')->willReturn('cover.jpg');
		$cover->method('getPath')->willReturn(self::ROOT . '/Emma/cover.jpg');
		$cover->method('getInternalPath')->willReturn('files/books/Emma/cover.jpg');
		$cover->method('getParent')->willReturn($folder);
		$this->searches[self::ROOT]['cover.'] = [$cover];
		$this->root->method('searchByMime')->willReturn([$shared]);
		$this->root->method('getDirectoryListing')->willReturn([$folder]);
		$this->mapper->method('findAllForUser')->willReturn([]);
		$this->tags->method('getTagsForFolders')->willReturn([]);
		$this->tags->method('getAssignableTags')->willReturn([]);

		$library = $this->service->getLibrary($this->user);

		$this->assertSame([$folder->getId()], array_column($library['books'], 'id'));
	}

	public function testABookSharedWithTheUserSaysWhoSharedIt(): void {
		$book = $this->existingBook();
		$link = new BookShare();
		$link->setOwnerId('bob');
		$link->setRecipientFolderId($book->getFolderId());
		$this->shares->method('findReceived')->with('alice')->willReturn([$book->getFolderId() => $link]);

		$result = $this->service->getBook($this->user, $book->getFolderId());

		$this->assertSame(['userId' => 'bob', 'displayName' => 'Bob Builder'], $result['sharedBy']);
	}

	public function testOwnBooksAreNotSharedBySomeone(): void {
		$book = $this->existingBook();
		$this->shares->method('findReceived')->willReturn([]);

		$this->assertNull($this->service->getBook($this->user, $book->getFolderId())['sharedBy']);
	}

	public function testABookSaysWhoTheUserSharedItWith(): void {
		$book = $this->existingBook();
		$this->shares->method('findReceived')->willReturn([]);
		$shares = [['id' => '5', 'userId' => 'bob', 'displayName' => 'Bob Builder', 'accepted' => true]];
		$this->shareLookup->method('ofFile')->willReturnCallback(
			fn (IUser $user, File $file) => $file->getId() === $book->getFileId() ? $shares : [],
		);

		$this->assertSame($shares, $this->service->getBook($this->user, $book->getFolderId())['sharedWith']);
	}

	public function testABookSharedWithTheUserIsNotSharedByThem(): void {
		$book = $this->existingBook();
		$link = new BookShare();
		$link->setOwnerId('bob');
		$this->shares->method('findReceived')->willReturn([$book->getFolderId() => $link]);
		$this->shareLookup->expects($this->never())->method('ofFile');

		$this->assertSame([], $this->service->getBook($this->user, $book->getFolderId())['sharedWith']);
	}

	private function opfFor(string $title, string $author): string {
		$meta = new BookMetadata();
		$meta->title = $title;
		$meta->authors = [['name' => $author, 'sortName' => null]];
		return (new OpfWriter())->write(null, $meta);
	}

	public function testASharedEpubIsAddedToTheSameBookWithoutEpub(): void {
		// bob's book, shared with alice
		$owner = $this->createMock(IUser::class);
		$owner->method('getUID')->willReturn('bob');
		$bobRoot = $this->folder('/bob/files/books');
		$bobHome = $this->createMock(Folder::class);
		$bobHome->method('get')->with('/books')->willReturn($bobRoot);
		$this->userFolders['bob'] = $bobHome;
		$bobBook = $this->folder('/bob/files/books/Emma');
		$bobOpf = $this->createMock(File::class);
		$bobOpf->method('getName')->willReturn('metadata.opf');
		$bobOpf->method('getContent')->willReturn($this->opfFor('Emma', 'Jane Austen'));
		$bobOpf->method('getSize')->willReturn(500);
		$bobBook->method('getDirectoryListing')->willReturn([$bobOpf]);
		$bobBook->method('searchByMime')->willReturn([]);
		$bobRoot->method('getFirstNodeById')->willReturn($bobBook);

		// alice has it from an earlier share: the index still knows the EPUB, the folder has none any more
		$folder = $this->folder(self::ROOT . '/Emma');
		$folder->method('getNonExistingName')->willReturnArgument(0);
		$opf = $this->opf('Emma/metadata.opf', $this->opfFor('Emma', 'Jane Austen'));
		$folder->method('getDirectoryListing')->willReturn([$opf]);
		$folder->method('searchByMime')->willReturn([]);
		$this->root->method('getFirstNodeById')->with($folder->getId())->willReturn($folder);
		$book = new Book();
		$book->setId(1);
		$book->setUserId('alice');
		$book->setFolderId($folder->getId());
		$book->setFileId(55);
		$book->setTitle('Emma');
		$book->setAuthorList([['name' => 'Jane Austen', 'sortName' => null]]);
		$this->mapper->method('findAllForUser')->willReturn([$folder->getId() => $book]);
		$this->mapper->method('findByFolderId')->willReturn($book);
		$this->shares->method('findReceived')->willReturn([]);
		$this->tags->method('getTagsForFolders')->willReturn([]);

		$received = $this->createMock(File::class);
		$received->method('getName')->willReturn('emma.epub');
		$received->expects($this->once())->method('move')
			->with(self::ROOT . '/Emma/emma.epub')
			->willReturn($this->createMock(File::class));
		$this->root->expects($this->never())->method('newFolder');

		$id = $this->service->receiveSharedBook($owner, 7, $this->user, $received);

		$this->assertSame($folder->getId(), $id);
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
		$book->setSourceVersion('outdated');
		$this->mapper->method('findAllForUser')->willReturn([$book->getFolderId() => $book]);
		$this->tags->method('getTagsForFolders')->willReturn([]);
		$this->tags->method('getAssignableTags')->willReturn([]);

		$library = $this->service->getLibrary($this->user);

		$this->assertSame(1, $library['pending']);
		$this->assertSame(0, $library['removed']);
		$this->assertSame($book->getFolderId(), $library['books'][0]['id']);
	}

	/**
	 * A metadata.opf file at the given path relative to the library
	 */
	private function opf(string $relativePath, string $content = ''): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($this->nextId++);
		$file->method('getPath')->willReturn(self::ROOT . '/' . $relativePath);
		$file->method('getInternalPath')->willReturn('files/books/' . $relativePath);
		$file->method('getName')->willReturn(basename($relativePath));
		$file->method('getMimetype')->willReturn('application/oebps-package+xml');
		$file->method('getMTime')->willReturn(1000);
		$file->method('getContent')->willReturn($content);
		$file->method('getSize')->willReturn(strlen($content));
		$parent = $this->folder(dirname(self::ROOT . '/' . $relativePath));
		$file->method('getParent')->willReturn($parent);
		return $file;
	}

	public function testPaperBooksAreFound(): void {
		$paper = $this->opf('Borrowed/Der Process/metadata.opf');
		$this->searches[self::ROOT]['metadata.opf'] = [$paper];
		$this->root->method('searchByMime')->willReturn([]);
		$this->root->method('getDirectoryListing')->willReturn([$this->folder(self::ROOT . '/Borrowed')]);
		$this->mapper->method('findAllForUser')->willReturn([]);
		$this->tags->method('getTagsForFolders')->willReturn([]);
		$this->tags->method('getAssignableTags')->willReturn([]);

		$library = $this->service->getLibrary($this->user);

		$this->assertCount(1, $library['books']);
		$book = $library['books'][0];
		$this->assertSame(['paper'], $book['formats']);
		$this->assertSame('Borrowed', $book['shelf']);
		$this->assertSame('Der Process', $book['title']);
		$this->assertNull($book['fileId']);
		$this->assertNull($book['fileName']);
		$this->assertNull($book['size']);
		$this->assertSame([['name' => 'Borrowed', 'count' => 1]], $library['shelves']);
	}

	public function testAPaperBookNeedsATitle(): void {
		$this->root->expects($this->never())->method('newFolder');

		$this->expectException(LibraryException::class);
		$this->expectExceptionMessage('Please enter a title');
		$this->service->createPaperBook($this->user, ['title' => '  ', 'publisher' => 'Somebody']);
	}

	public function testCreatingAPaperBookWritesMetadataOpf(): void {
		$folder = $this->folder(self::ROOT . '/Der Process');
		$folder->method('searchByMime')->willReturn([]);
		$this->root->method('getNonExistingName')->willReturnArgument(0);
		$this->root->expects($this->once())->method('newFolder')->with('Der Process')->willReturn($folder);
		$written = null;
		$opf = null;
		$folder->expects($this->once())->method('newFile')
			->with('metadata.opf', $this->isString())
			->willReturnCallback(function (string $name, string $xml) use (&$written, &$opf) {
				$written = $xml;
				$opf = $this->opf('Der Process/metadata.opf', $xml);
				return $opf;
			});
		// not an arrow function, which would capture $opf before it is written
		$folder->method('getDirectoryListing')->willReturnCallback(function () use (&$opf) {
			return [$opf];
		});
		$this->root->method('getFirstNodeById')->willReturn($folder);
		$this->mapper->method('findByFolderId')->willReturnCallback(fn () => $this->inserted);
		$this->tags->method('getTagsForFolders')->willReturn([]);

		$result = $this->service->createPaperBook($this->user, [
			'title' => 'Der Process',
			'authors' => ['Franz Kafka'],
			'isbn' => '978-0-316-08068-2',
			'language' => 'de',
		]);

		$this->assertSame(['paper'], $result['formats']);
		$this->assertSame('Der Process', $result['title']);
		$this->assertSame('9780316080682', $result['isbn']);
		$this->assertSame([['name' => 'Franz Kafka', 'sortName' => null]], $result['authors']);
		$this->assertSame('Der Process', $this->inserted?->getTitle());
		$this->assertStringContainsString('<dc:title>Der Process</dc:title>', (string)$written);
		$this->assertStringContainsString('Franz Kafka</dc:creator>', (string)$written);
		$this->assertStringContainsString('>9780316080682</dc:identifier>', (string)$written);

		$this->assertSame([
			['type' => 'added', 'folderId' => $folder->getId(), 'data' => [
				'title' => 'Der Process', 'authors' => ['Franz Kafka'], 'formats' => ['paper'], 'language' => 'de', 'shelf' => null,
			], 'occurredAt' => 1000],
		], $this->events);
	}

	public function testControlCharactersAreRemovedFromTitlesAndFolderNames(): void {
		$folder = $this->folder(self::ROOT . '/Die Schule');
		$folder->method('searchByMime')->willReturn([]);
		$this->root->method('getNonExistingName')->willReturnArgument(0);
		// MARC data marks the article "Die" as not sorted with U+0098 and U+009C
		$this->root->expects($this->once())->method('newFolder')->with('Die Schule')->willReturn($folder);
		$written = null;
		$folder->method('newFile')->willReturnCallback(function (string $name, string $xml) use (&$written) {
			$written = $xml;
			return $this->opf('Die Schule/metadata.opf', $xml);
		});
		$this->root->method('getFirstNodeById')->willReturn($folder);
		$folder->method('getDirectoryListing')->willReturn([]);
		$this->mapper->method('findByFolderId')->willReturnCallback(fn () => $this->inserted);
		$this->tags->method('getTagsForFolders')->willReturn([]);

		try {
			$this->service->createPaperBook($this->user, ['title' => "\u{98}Die\u{9C} Schule", 'description' => "Line 1\nLine 2"]);
		} catch (LibraryException) {
			// the mocked folder has no files, so the book itself is not found afterwards
		}

		$this->assertStringContainsString('<dc:title>Die Schule</dc:title>', (string)$written);
		$this->assertStringContainsString("Line 1\nLine 2", (string)$written);
	}

	public function testEditingAnEbookOnlyWritesTheChangedFields(): void {
		$book = $this->existingBook();
		$folder = $this->root->getFirstNodeById($book->getFolderId());
		$written = null;
		$folder->expects($this->once())->method('newFile')
			->willReturnCallback(function (string $name, string $xml) use (&$written) {
				$this->assertSame('metadata.opf', $name);
				$written = $xml;
				return $this->opf('Shelf/Book/metadata.opf', $xml);
			});

		$this->service->updateBook($this->user, $book->getFolderId(), ['title' => 'Better title']);

		$this->assertStringContainsString('<dc:title>Better title</dc:title>', (string)$written);
		$this->assertStringNotContainsString('dc:creator', (string)$written);
		$this->assertStringNotContainsString('dc:language', (string)$written);
	}

	public function testFormatsAndLinksAreWrittenToMetadataOpf(): void {
		$book = $this->existingBook();
		$folder = $this->root->getFirstNodeById($book->getFolderId());
		$written = null;
		$folder->expects($this->once())->method('newFile')
			->willReturnCallback(function (string $name, string $xml) use (&$written) {
				$written = $xml;
				return $this->opf('Shelf/Book/metadata.opf', $xml);
			});

		$this->service->updateBook($this->user, $book->getFolderId(), [
			'formats' => ['paper', 'ebook'],
			'links' => ['audio' => ' https://www.audible.de/pd/B0123 '],
		]);

		$meta = (new EpubParser())->parseOpf((string)$written);
		// the EPUB file makes it an ebook, the link an audiobook
		$this->assertSame(['paper', 'audio'], $meta?->formats);
		$this->assertSame(['audio' => 'https://www.audible.de/pd/B0123'], $meta?->links);
		$this->assertSame(['paper', 'ebook', 'audio'], $meta?->effectiveFormats(true));
		$this->assertStringNotContainsString('dc:title', (string)$written);
	}

	/**
	 * Create a book without EPUB file and return the metadata.opf written for it
	 *
	 * @param array<string, mixed> $data
	 */
	private function createBookWithoutEpub(array $data): string {
		$folder = $this->folder(self::ROOT . '/Dune');
		$folder->method('searchByMime')->willReturn([]);
		$this->root->method('getNonExistingName')->willReturnArgument(0);
		$this->root->method('newFolder')->willReturn($folder);
		$written = null;
		$folder->method('newFile')->willReturnCallback(function (string $name, string $xml) use (&$written) {
			$written = $xml;
			return $this->opf('Dune/metadata.opf', $xml);
		});
		$this->root->method('getFirstNodeById')->willReturn($folder);
		$folder->method('getDirectoryListing')->willReturn([]);
		$this->mapper->method('findByFolderId')->willReturnCallback(fn () => $this->inserted);
		$this->tags->method('getTagsForFolders')->willReturn([]);
		try {
			$this->service->createPaperBook($this->user, ['title' => 'Dune'] + $data);
		} catch (LibraryException) {
			// the mocked folder has no files, so the book itself is not found afterwards
		}
		return (string)$written;
	}

	public function testAnAudiobookWithoutFiles(): void {
		$xml = $this->createBookWithoutEpub(['formats' => ['audio'], 'links' => ['audio' => 'https://open.spotify.com/audiobook/xyz']]);

		$meta = (new EpubParser())->parseOpf($xml);
		$this->assertSame(['audio'], $meta?->effectiveFormats(false));
		$this->assertSame(['audio' => 'https://open.spotify.com/audiobook/xyz'], $meta?->links);
		$this->assertSame(['audio'], $this->inserted?->getFormatList());
		$this->assertSame(['audio' => 'https://open.spotify.com/audiobook/xyz'], $this->inserted?->getLinkMap());
	}

	public function testWithoutFormatsABookWithoutEpubIsAPaperBook(): void {
		$xml = $this->createBookWithoutEpub([]);

		$this->assertStringNotContainsString('book_library:', $xml);
		$this->assertSame(['paper'], $this->inserted?->getFormatList());
	}

	public function testABookWithoutEpubNeedsAFormat(): void {
		$this->root->expects($this->never())->method('newFolder');

		$this->expectException(LibraryException::class);
		$this->expectExceptionMessage('A book needs at least one format');
		$this->service->createPaperBook($this->user, ['title' => 'Dune', 'formats' => []]);
	}

	public function testRemovingAFormatRemovesItsLink(): void {
		$opf = (new OpfWriter())->write(null, (function () {
			$meta = new BookMetadata();
			$meta->title = 'Edited title';
			$meta->formats = ['paper', 'audio'];
			$meta->links = ['audio' => 'https://www.audible.de/pd/B0123'];
			return $meta;
		})());
		$book = $this->existingBook(Book::STATUS_UNREAD, $opf);
		$file = $this->root->getFirstNodeById($book->getFolderId())->getDirectoryListing()[1];
		$written = null;
		$file->expects($this->once())->method('putContent')->willReturnCallback(function (string $xml) use (&$written) {
			$written = $xml;
		});

		$this->service->updateBook($this->user, $book->getFolderId(), ['formats' => ['ebook']]);

		$meta = (new EpubParser())->parseOpf((string)$written);
		$this->assertSame([], $meta?->formats);
		$this->assertSame([], $meta?->links);
		// the EPUB file keeps it an ebook
		$this->assertSame(['ebook'], $meta?->effectiveFormats(true));
		$this->assertSame('Edited title', $meta?->title);
	}

	public function testChangingOnlyTheFormatsDoesNotReadTheBookAgain(): void {
		$meta = new BookMetadata();
		$meta->title = 'Title in metadata.opf';
		$book = $this->existingBook(Book::STATUS_UNREAD, (new OpfWriter())->write(null, $meta));
		$folder = $this->root->getFirstNodeById($book->getFolderId());
		[$epub, $opf] = $folder->getDirectoryListing();
		// indexed with the current files
		$book->setSourceVersion((new BookEntry($folder, 'Shelf', $epub, $opf, null))->sourceVersion());
		$book->resetUpdatedFields();
		$opf->expects($this->once())->method('putContent');
		$this->mapper->expects($this->once())->method('update')->willReturnArgument(0);

		$this->service->updateBook($this->user, $book->getFolderId(), ['links' => ['audio' => 'https://www.audible.de/pd/B0123']]);

		// a new index would have read the title of metadata.opf
		$this->assertSame('Emma', $book->getTitle());
		$this->assertSame(['ebook', 'audio'], $book->getFormatList());
		$this->assertSame(['audio' => 'https://www.audible.de/pd/B0123'], $book->getLinkMap());
	}

	public function testHighlightsAreFound(): void {
		$withHighlights = $this->epub('Notes/Thinking/thinking.epub');
		$without = $this->epub('Notes/Other/other.epub');
		$highlights = $this->createMock(File::class);
		$highlights->method('getName')->willReturn('highlights.md');
		$highlights->method('getPath')->willReturn(self::ROOT . '/Notes/Thinking/highlights.md');
		$highlights->method('getInternalPath')->willReturn('files/books/Notes/Thinking/highlights.md');
		$highlights->method('getParent')->willReturn($withHighlights->getParent());
		$this->root->method('searchByMime')->willReturn([$withHighlights, $without]);
		$this->searches[self::ROOT]['highlights.md'] = [$highlights];
		$this->root->method('getDirectoryListing')->willReturn([$this->folder(self::ROOT . '/Notes')]);
		$this->mapper->method('findAllForUser')->willReturn([]);
		$this->tags->method('getTagsForFolders')->willReturn([]);
		$this->tags->method('getAssignableTags')->willReturn([]);

		$library = $this->service->getLibrary($this->user);

		$this->assertEquals(['other.epub' => false, 'thinking.epub' => true], array_column($library['books'], 'hasHighlights', 'fileName'));
	}

	public function testEmptyHighlightsCreateNoFile(): void {
		$book = $this->existingBook();
		$folder = $this->root->getFirstNodeById($book->getFolderId());
		$folder->method('get')->with('highlights.md')->willThrowException(new \OCP\Files\NotFoundException());
		$folder->expects($this->once())->method('newFile')->with('highlights.md', '> First quote');

		$this->service->setHighlights($this->user, $book->getFolderId(), '');
		$this->service->setHighlights($this->user, $book->getFolderId(), '> First quote');

		$this->assertSame(['highlights'], array_column($this->events, 'type'));
	}

	public function testHomeFolderCanNotBeTheLibrary(): void {
		$this->expectException(LibraryException::class);
		$this->service->setLibraryPath($this->user, '//');
	}

	/**
	 * A library with these files, the folders in between are created as well
	 *
	 * @param list<string> $files paths relative to the library
	 * @return array<string, File|Folder> the nodes by path relative to the library
	 */
	private function library(array $files): array {
		$nodes = ['' => $this->root];
		$children = [];
		$epubs = [];
		foreach ($files as $path) {
			$parts = explode('/', $path);
			for ($i = 1; $i <= count($parts); $i++) {
				$relative = implode('/', array_slice($parts, 0, $i));
				if (isset($nodes[$relative])) {
					continue;
				}
				if ($i < count($parts)) {
					$nodes[$relative] = $this->folder(self::ROOT . '/' . $relative);
				} else {
					$file = $this->createMock(File::class);
					$file->method('getId')->willReturn($this->nextId++);
					$file->method('getPath')->willReturn(self::ROOT . '/' . $relative);
					$file->method('getInternalPath')->willReturn('files/books/' . $relative);
					$file->method('getName')->willReturn(basename($relative));
					$file->method('getMimetype')->willReturn(str_ends_with($relative, '.epub') ? 'application/epub+zip' : 'text/plain');
					$nodes[$relative] = $file;
					if (str_ends_with($relative, '.epub')) {
						$epubs[] = $file;
					}
				}
				$children[$i === 1 ? '' : implode('/', array_slice($parts, 0, $i - 1))][] = $nodes[$relative];
			}
		}
		foreach ($nodes as $relative => $node) {
			if ($node instanceof Folder) {
				$node->method('getDirectoryListing')->willReturn($children[$relative] ?? []);
				$node->method('searchByMime')->willReturn(array_values(array_filter(
					$epubs,
					fn (File $epub) => str_starts_with($epub->getPath(), $node->getPath() . '/'),
				)));
			}
		}
		$this->root->method('get')->willReturnCallback(fn (string $path) => $nodes[$path] ?? throw new NotFoundException());
		$this->root->method('getFirstNodeById')->willReturnCallback(function (int $id) use ($nodes) {
			foreach ($nodes as $node) {
				if ($node->getId() === $id) {
					return $node;
				}
			}
			return null;
		});
		return $nodes;
	}

	public static function locations(): array {
		return [
			'library' => ['', []],
			'unshelved book' => ['Emma', ['book' => 'Emma']],
			'file of an unshelved book' => ['Emma/README.md', ['book' => 'Emma']],
			'book on a shelf' => ['Classics/Persuasion', ['book' => 'Classics/Persuasion', 'shelf' => 'Classics']],
			'epub of a book on a shelf' => ['Classics/Persuasion/persuasion.epub', ['book' => 'Classics/Persuasion', 'shelf' => 'Classics']],
			'subfolder of a book' => ['Classics/Persuasion/notes/a.md', ['book' => 'Classics/Persuasion', 'shelf' => 'Classics']],
			'shelf' => ['Classics', ['shelf' => 'Classics']],
			'empty shelf' => ['Empty', ['shelf' => 'Empty']],
			'loose epub on a shelf' => ['Classics/loose.epub', ['shelf' => 'Classics']],
			'folder on a shelf which is no book' => ['Classics/Other', ['shelf' => 'Classics']],
			'loose epub in the library' => ['loose.epub', []],
			'hidden folder' => ['.hidden/Book/book.epub', []],
		];
	}

	/**
	 * @param array{book?: string, shelf?: string} $expected the book as path of its folder
	 */
	#[DataProvider('locations')]
	public function testLocate(string $path, array $expected): void {
		$nodes = $this->library([
			'Emma/emma.epub',
			'Emma/README.md',
			'Classics/Persuasion/persuasion.epub',
			'Classics/Persuasion/notes/a.md',
			'Classics/loose.epub',
			'Classics/Other/readme.txt',
			'Empty/.keep',
			'loose.epub',
			'.hidden/Book/book.epub',
		]);
		if (isset($expected['book'])) {
			$expected['book'] = $nodes[$expected['book']]->getId();
		}
		$this->assertSame($expected, $this->service->locate($this->user, $nodes[$path]->getId()));
	}

	public function testLocateOutsideOfTheLibrary(): void {
		$this->library(['Emma/emma.epub']);
		$this->assertSame([], $this->service->locate($this->user, 99999));
	}

	public function testShelvesAreTheFoldersWhichAreNoBook(): void {
		$nodes = $this->library([
			'Emma/emma.epub',
			'Classics/Persuasion/persuasion.epub',
			'Empty/.keep',
			'.hidden/Book/book.epub',
			'loose.epub',
		]);
		$this->mapper->method('findFolderIdsForUser')->willReturn([$nodes['Emma']->getId(), $nodes['Classics/Persuasion']->getId()]);
		$this->assertSame(['Classics', 'Empty'], $this->service->getShelfNames($this->user));
	}
}
