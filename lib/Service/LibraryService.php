<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Service;

use OCA\BookLibrary\AppInfo\Application;
use OCA\BookLibrary\Db\Book;
use OCA\BookLibrary\Db\BookMapper;
use OCA\BookLibrary\Db\BookShare;
use OCA\BookLibrary\Db\BookShareMapper;
use OCA\BookLibrary\Db\HighlightLinkMapper;
use OCA\BookLibrary\ResponseDefinitions;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Config\IUserConfig;
use OCP\DB\Exception as DBException;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IFilenameValidator;
use OCP\Files\InvalidPathException;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\IL10N;
use OCP\ITempManager;
use OCP\IUser;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * The library is a folder in the user's files with this layout:
 *
 *   <library>/<shelf>/<book>/<book>.epub
 *   <library>/<book>/<book>.epub          (book without shelf)
 *
 * Every book has its own folder, so additional files (notes, quotes, ...)
 * can be kept next to it. A paper book is a book folder with a metadata.opf
 * instead of an EPUB. Ebooks can have a metadata.opf as well, it holds the
 * metadata the user edited and wins over the EPUB's. A cover image
 * (cover.jpg, cover.png, ...) wins over the EPUB's cover.
 *
 * The file id of the folder is used as book id, as it stays the same when
 * the folder is renamed or moved to another shelf, and when the files in it
 * are replaced.
 *
 * @psalm-import-type BookLibraryBook from ResponseDefinitions
 * @psalm-import-type BookLibraryBookShare from ResponseDefinitions
 * @psalm-import-type BookLibrarySharedRating from ResponseDefinitions
 * @psalm-import-type BookLibraryTag from ResponseDefinitions
 * @psalm-import-type BookLibraryLibrary from ResponseDefinitions
 */
class LibraryService {
	public const DEFAULT_PATH = '/books';
	public const NOTES_FILE = 'README.md';
	public const HIGHLIGHTS_FILE = 'highlights.md';
	public const OPF_FILE = 'metadata.opf';
	public const COVER_FILES = ['cover.jpg', 'cover.jpeg', 'cover.png', 'cover.webp'];
	private const COVER_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
	private const EPUB_MIME = 'application/epub+zip';
	private const MAX_OPF_SIZE = 5 * 1024 * 1024;
	private const MAX_COVER_SIZE = 15 * 1024 * 1024;
	private const MAX_LINK_LENGTH = 2048;
	/** maximum number of books parsed in a single request */
	private const PARSE_BUDGET = 25;

	public function __construct(
		private IRootFolder $rootFolder,
		private IUserConfig $userConfig,
		private BookMapper $mapper,
		private HighlightLinkMapper $highlightLinks,
		private EpubParser $parser,
		private OpfWriter $opfWriter,
		private CoverService $covers,
		private TagService $tags,
		private IFilenameValidator $filenameValidator,
		private IL10N $l10n,
		private ITempManager $tempManager,
		private HistoryService $history,
		private BookComparer $comparer,
		private BookShareMapper $shares,
		private ShareLookup $shareLookup,
		private SharedRatings $sharedRatings,
		private IUserManager $userManager,
		private LoggerInterface $logger,
	) {
	}

	public function getLibraryPath(IUser $user): string {
		return $this->userConfig->getValueString($user->getUID(), Application::APP_ID, 'library_path', self::DEFAULT_PATH);
	}

	public function setLibraryPath(IUser $user, string $path): void {
		$path = '/' . trim($path, '/');
		if ($path === '/') {
			throw new LibraryException($this->l10n->t('Please choose a folder, not your whole home folder'));
		}
		$userFolder = $this->rootFolder->getUserFolder($user->getUID());
		try {
			$node = $userFolder->get($path);
			if (!$node instanceof Folder) {
				throw new LibraryException($this->l10n->t('The library has to be a folder'));
			}
		} catch (NotFoundException) {
			$userFolder->newFolder($path);
		}
		$this->userConfig->setValueString($user->getUID(), Application::APP_ID, 'library_path', $path);
	}

	/**
	 * The library folder, created if it doesn't exist yet
	 */
	public function getLibraryFolder(IUser $user): Folder {
		return $this->findLibraryFolder($user)
			?? $this->rootFolder->getUserFolder($user->getUID())->newFolder($this->getLibraryPath($user));
	}

	/**
	 * The library folder, null if it doesn't exist (yet)
	 */
	private function findLibraryFolder(IUser $user): ?Folder {
		$path = $this->getLibraryPath($user);
		try {
			$node = $this->rootFolder->getUserFolder($user->getUID())->get($path);
		} catch (NotFoundException) {
			return null;
		}
		if (!$node instanceof Folder) {
			throw new LibraryException($this->l10n->t('The library path "%s" is not a folder', [$path]));
		}
		return $node;
	}

	/**
	 * Everything the frontend needs to render the library. This only reads:
	 * books which are not indexed yet are returned with what is known from
	 * the file system and counted as "pending", see indexLibrary().
	 * @return BookLibraryLibrary
	 */
	public function getLibrary(IUser $user): array {
		$root = $this->findLibraryFolder($user);
		if ($root === null) {
			return $this->libraryResponse($user, [], [], [], 0, 0);
		}
		$scan = $this->scan($root);
		$indexed = $this->mapper->findAllForUser($user->getUID());

		$books = [];
		$pending = 0;
		foreach ($scan['entries'] as $entry) {
			$id = $entry->folder->getId();
			$book = $indexed[$id] ?? null;
			unset($indexed[$id]);
			if ($this->needsIndexing($entry, $book)) {
				$pending++;
			}
			$books[] = ['entry' => $entry, 'book' => $book];
		}
		// whatever is left in $indexed are books which disappeared from the library
		return $this->libraryResponse($user, $books, $scan['shelves'], $scan['loose'], $pending, count($indexed));
	}

	/**
	 * Read the metadata of new and changed books, at most PARSE_BUDGET per
	 * call, and remove books which disappeared from the library from the
	 * index. The frontend calls this until nothing is pending any more.
	 * @return BookLibraryLibrary
	 */
	public function indexLibrary(IUser $user): array {
		$root = $this->findLibraryFolder($user);
		if ($root === null) {
			return $this->getLibrary($user);
		}
		$indexed = $this->mapper->findAllForUser($user->getUID());
		$budget = self::PARSE_BUDGET;
		foreach ($this->scan($root)['entries'] as $entry) {
			$id = $entry->folder->getId();
			$book = $indexed[$id] ?? null;
			unset($indexed[$id]);
			if ($budget > 0 && $this->needsIndexing($entry, $book)) {
				$budget--;
				$this->index($user, $entry, $book);
			}
		}

		if ($indexed !== []) {
			$this->mapper->deleteByIds(array_map(fn (Book $book) => $book->getId(), array_values($indexed)));
			$this->shares->deleteEndedForBooks($user->getUID(), array_keys($indexed));
			$this->covers->deleteUnused(array_keys($indexed));
			foreach ($indexed as $book) {
				$this->history->record($user->getUID(), $book->getFolderId(), HistoryService::REMOVED, HistoryService::snapshot($book));
			}
		}
		return $this->getLibrary($user);
	}

	/**
	 * Move EPUB files which are not in a book folder yet (directly in the
	 * library or on a shelf) into a folder of their own. Only done when the
	 * user asks for it, as it changes their files.
	 * @return BookLibraryLibrary
	 */
	public function organizeLibrary(IUser $user): array {
		$root = $this->findLibraryFolder($user);
		if ($root !== null) {
			foreach ($this->scan($root)['loose'] as $loose) {
				$this->wrapLooseFile($loose['file']);
			}
		}
		return $this->getLibrary($user);
	}

	private function needsIndexing(BookEntry $entry, ?Book $book): bool {
		return $book === null || $book->getSourceVersion() !== $entry->sourceVersion();
	}

	/**
	 * @param list<array{entry: BookEntry, book: ?Book}> $books
	 * @param string[] $shelves
	 * @param list<array{file: File, shelf: ?string}> $loose
	 * @return BookLibraryLibrary
	 */
	private function libraryResponse(IUser $user, array $books, array $shelves, array $loose, int $pending, int $removed): array {
		$folderIds = array_map(fn ($b) => $b['entry']->folder->getId(), $books);
		$tagsByFolder = $this->tags->getTagsForFolders($user, $folderIds);
		$received = $books === [] ? [] : $this->shares->findReceived($user->getUID());
		$sharedByFile = $books === [] ? [] : $this->shareLookup->byFile($user);
		$ratings = $books === [] ? [] : $this->sharedRatings->forUser($user->getUID());

		$result = [];
		$shelfCounts = array_fill_keys($shelves, 0);
		$usedTags = [];
		foreach ($books as $b) {
			$id = $b['entry']->folder->getId();
			$epubId = $b['entry']->epub?->getId();
			$sharedWith = $epubId === null ? [] : $sharedByFile[$epubId] ?? [];
			$serialized = $this->serialize($b['entry'], $b['book'], $tagsByFolder[$id] ?? [], $received[$id] ?? null, $sharedWith, $ratings[$id] ?? []);
			$result[] = $serialized;
			if ($serialized['shelf'] !== null) {
				$shelfCounts[$serialized['shelf']] = ($shelfCounts[$serialized['shelf']] ?? 0) + 1;
			}
			foreach ($serialized['tags'] as $tag) {
				$usedTags[$tag['id']] ??= ['id' => $tag['id'], 'name' => $tag['name'], 'count' => 0];
				$usedTags[$tag['id']]['count']++;
			}
		}

		$shelfList = [];
		foreach ($shelfCounts as $name => $count) {
			$shelfList[] = ['name' => (string)$name, 'count' => $count];
		}
		usort($shelfList, fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));
		$usedTags = array_values($usedTags);
		usort($usedTags, fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));

		return [
			'libraryPath' => $this->getLibraryPath($user),
			'books' => $result,
			'shelves' => $shelfList,
			'tags' => $usedTags,
			'availableTags' => $this->tags->getAssignableTags($user),
			// books which still have to be indexed
			'pending' => $pending,
			// books which disappeared and still have to be removed from the index
			'removed' => $removed,
			'looseFiles' => array_map(fn (array $l) => [
				'name' => $l['file']->getName(),
				'path' => $this->relativeToUserFolder($l['file']->getPath()),
			], $loose),
		];
	}

	/**
	 * Import an uploaded epub into the library.
	 *
	 * @param bool $allowDuplicate add it even if the book is in the library already
	 * @return BookLibraryBook
	 * @throws DuplicateBookException if the book is in the library already, nothing is added then
	 */
	public function importBook(IUser $user, string $tmpPath, string $fileName, ?string $shelf, bool $allowDuplicate = true): array {
		$fileName = basename($fileName);
		$meta = $this->parseUploadedEpub($tmpPath, $fileName);
		if (!$allowDuplicate) {
			$this->checkDuplicate($user, $meta);
		}

		$root = $this->getLibraryFolder($user);
		$parent = $shelf !== null && $shelf !== '' ? $this->getShelfFolder($root, $shelf, true) : $root;
		$title = $meta->title ?? pathinfo($fileName, PATHINFO_FILENAME);
		$bookFolder = $parent->newFolder($parent->getNonExistingName($this->folderName($title)));
		$file = $this->storeUpload($bookFolder, $tmpPath, $this->filenameValidator->sanitizeFilename($fileName));

		$entry = new BookEntry($bookFolder, $parent === $root ? null : $parent->getName(), $file, null, null);
		$this->saveMetadata($user, $entry, null, $meta, time());
		return $this->getBook($user, $bookFolder->getId());
	}

	/**
	 * @throws DuplicateBookException if the book is in the library already
	 */
	private function checkDuplicate(IUser $user, BookMetadata $meta): void {
		$duplicate = $this->comparer->findDuplicate($meta, $this->mapper->findAllForUser($user->getUID()));
		if ($duplicate === null) {
			return;
		}
		try {
			$book = $this->getBook($user, $duplicate->getFolderId());
		} catch (LibraryException) {
			return; // removed from the library meanwhile
		}
		throw new DuplicateBookException($this->l10n->t('"%s" is already in your library', [$book['title']]), $book);
	}

	/**
	 * Add a book without EPUB file, e.g. a paper book or an audiobook: a
	 * book folder with a metadata.opf file
	 *
	 * @param array<string, mixed> $data title (required), authors, isbn, language, publisher, published, description, shelf, formats (paper if missing) and links
	 * @return BookLibraryBook
	 */
	public function createPaperBook(IUser $user, array $data): array {
		$meta = new BookMetadata();
		// the title is checked even if it is missing
		$this->applyMetadataChanges($meta, array_intersect_key($data, array_flip(BookMetadata::EDITABLE)) + ['title' => null], [], true);
		$this->applyFormatChanges($meta, array_intersect_key($data, array_flip(['formats', 'links'])), false);
		$shelf = $this->nullIfEmpty($data['shelf'] ?? null);

		$root = $this->getLibraryFolder($user);
		$parent = $shelf !== null ? $this->getShelfFolder($root, $shelf, true) : $root;
		$bookFolder = $parent->newFolder($parent->getNonExistingName($this->folderName((string)$meta->title)));
		$opf = $bookFolder->newFile(self::OPF_FILE, $this->opfWriter->write(null, $meta));

		$this->index($user, new BookEntry($bookFolder, $shelf === null ? null : $parent->getName(), null, $opf, null), null);
		return $this->getBook($user, $bookFolder->getId());
	}

	/**
	 * Add the EPUB file to a paper book
	 *
	 * @return BookLibraryBook
	 */
	public function addEpub(IUser $user, int $id, string $tmpPath, string $fileName): array {
		$fileName = basename($fileName);
		$this->parseUploadedEpub($tmpPath, $fileName);
		$root = $this->getLibraryFolder($user);
		$entry = $this->findEntry($root, $id);
		if ($entry->epub !== null) {
			throw new LibraryException($this->l10n->t('This book already has an EPUB file'));
		}
		$folder = $entry->folder;
		$opfMeta = $entry->opf === null ? null : $this->readOpf($entry->opf);
		if ($opfMeta !== null && $opfMeta->formats === null) {
			// the user has the paper book and now the ebook as well
			$opfMeta->formats = [BookMetadata::PAPER];
			$this->writeOpf($entry, $opfMeta);
		}
		$this->storeUpload($folder, $tmpPath, $folder->getNonExistingName($this->filenameValidator->sanitizeFilename($fileName)));
		return $this->reindex($user, $root, $id);
	}

	/**
	 * Store an uploaded image as cover.<extension> in the book folder. It
	 * replaces the cover of the EPUB.
	 *
	 * @return BookLibraryBook
	 */
	public function setCover(IUser $user, int $id, string $tmpPath): array {
		$size = @filesize($tmpPath);
		if ($size === false || $size > self::MAX_COVER_SIZE) {
			throw new LibraryException($this->l10n->t('The image is too large'));
		}
		$type = (new \finfo(FILEINFO_MIME_TYPE))->file($tmpPath);
		$extension = is_string($type) ? (self::COVER_TYPES[$type] ?? null) : null;
		if ($extension === null || @getimagesize($tmpPath) === false) {
			throw new LibraryException($this->l10n->t('Please choose a JPEG, PNG or WebP image'));
		}
		$root = $this->getLibraryFolder($user);
		$entry = $this->findEntry($root, $id);
		foreach ($entry->folder->getDirectoryListing() as $node) {
			if ($node instanceof File && in_array(strtolower($node->getName()), self::COVER_FILES, true)) {
				$node->delete();
			}
		}
		$this->storeUpload($entry->folder, $tmpPath, 'cover.' . $extension);
		return $this->reindex($user, $root, $id);
	}

	/**
	 * Read the files of a book again after they were changed
	 *
	 * @return BookLibraryBook
	 */
	private function reindex(IUser $user, Folder $root, int $id): array {
		$entry = $this->findEntry($root, $id);
		try {
			$book = $this->mapper->findByFolderId($user->getUID(), $id);
		} catch (DoesNotExistException) {
			$book = null;
		}
		$this->index($user, $entry, $book);
		return $this->getBook($user, $id);
	}

	/**
	 * @throws LibraryException if it is no EPUB file
	 */
	private function parseUploadedEpub(string $tmpPath, string $fileName): BookMetadata {
		if (!str_ends_with(strtolower($fileName), '.epub')) {
			throw new LibraryException($this->l10n->t('Only EPUB files are supported'));
		}
		return $this->parser->parse($tmpPath)
			?? throw new LibraryException($this->l10n->t('"%s" is not a valid EPUB file', [$fileName]));
	}

	private function storeUpload(Folder $folder, string $tmpPath, string $name): File {
		$stream = fopen($tmpPath, 'rb');
		if ($stream === false) {
			throw new \RuntimeException('Could not read the uploaded file ' . $tmpPath);
		}
		try {
			return $folder->newFile($name, $stream);
		} finally {
			// newFile() closes the stream on some storages
			/** @psalm-suppress RedundantCondition */
			if (is_resource($stream)) {
				fclose($stream);
			}
		}
	}

	/**
	 * @return BookLibraryBook
	 */
	public function getBook(IUser $user, int $id): array {
		$root = $this->findLibraryFolder($user);
		if ($root === null) {
			throw new LibraryException($this->l10n->t('Book not found'), 404);
		}
		$entry = $this->findEntry($root, $id);
		try {
			$book = $this->mapper->findByFolderId($user->getUID(), $id);
		} catch (DoesNotExistException) {
			$book = null; // not indexed yet
		}
		$tags = $this->tags->getTagsForFolders($user, [$id]);
		$received = $this->shares->findReceived($user->getUID())[$id] ?? null;
		$sharedWith = $entry->epub === null || $received !== null ? [] : $this->shareLookup->ofFile($user, $entry->epub);
		$ratings = $this->sharedRatings->forUser($user->getUID())[$id] ?? [];
		return $this->serialize($entry, $book, $tags[$id] ?? [], $received, $sharedWith, $ratings);
	}

	/**
	 * Only the given fields are changed. All values are validated before
	 * anything is changed. The files are changed first, as that is what
	 * fails most likely (permissions, locks), the index is saved last.
	 *
	 * Changes of the metadata (title, authors, ISBN, ...), the formats and
	 * the links are written to the book's metadata.opf, so they are kept
	 * with the book.
	 *
	 * @param array<string, mixed> $data the fields of BookMetadata::EDITABLE and shelf, tags, status, finishedAt, upNext, rating, formats, links
	 * @return BookLibraryBook
	 */
	public function updateBook(IUser $user, int $id, array $data): array {
		$root = $this->getLibraryFolder($user);
		$entry = $this->findEntry($root, $id);
		try {
			$book = $this->mapper->findByFolderId($user->getUID(), $id);
		} catch (DoesNotExistException) {
			$book = $this->index($user, $entry, null);
		}
		$before = clone $book;

		$metadataChanges = array_intersect_key($data, array_flip(BookMetadata::EDITABLE));
		$formatChanges = array_intersect_key($data, array_flip(['formats', 'links']));
		$opfMeta = null;
		if ($metadataChanges !== [] || $formatChanges !== []) {
			$opfMeta = new BookMetadata();
			if ($entry->opf !== null) {
				$opfMeta = $this->readOpf($entry->opf)
					?? throw new LibraryException($this->l10n->t('The file %s of this book can not be read', [self::OPF_FILE]));
			}
			$this->applyMetadataChanges($opfMeta, $metadataChanges, $book->getAuthorList(), $entry->isPaper());
			$this->applyFormatChanges($opfMeta, $formatChanges, !$entry->isPaper());
		}
		if (array_key_exists('status', $data)) {
			$this->setStatus($book, (string)$data['status']);
		}
		if (array_key_exists('finishedAt', $data) && $book->getStatus() === Book::STATUS_READ) {
			$book->setFinishedAt($this->validFinishDate($data['finishedAt']));
		}
		if (array_key_exists('rating', $data)) {
			$rating = $this->validRating($data['rating']);
			if ($rating !== null && $book->getStatus() !== Book::STATUS_READ) {
				throw new LibraryException($this->l10n->t('Only books you have read can be rated'));
			}
			$book->setRating($rating);
		}
		if (array_key_exists('upNext', $data)) {
			$wanted = filter_var($data['upNext'], FILTER_VALIDATE_BOOLEAN);
			if ($wanted && $book->getUpNext() === null) {
				$book->setUpNext($this->mapper->maxUpNext($user->getUID()) + 1);
			} elseif (!$wanted) {
				$book->setUpNext(null);
			}
		}
		$shelf = $entry->shelf;
		if (array_key_exists('shelf', $data)) {
			$shelf = $this->nullIfEmpty($data['shelf']);
			if ($shelf !== null) {
				$this->validateShelfName($shelf);
			}
		}

		if (array_key_exists('tags', $data) && is_array($data['tags'])) {
			$this->tags->setTags($user, $id, array_map('strval', $data['tags']));
		}
		if ($shelf !== $entry->shelf) {
			$target = $shelf === null ? $root : $this->getShelfFolder($root, $shelf, true);
			$entry->folder->move($target->getPath() . '/' . $target->getNonExistingName($entry->folder->getName()));
		}
		if ($opfMeta !== null) {
			// the index was up to date before the change, so only what changed has to be read
			$upToDate = $book->getSourceVersion() === $entry->sourceVersion();
			// the folder might have been moved, so look it up again
			$this->writeOpf($this->findEntry($root, $id), $opfMeta);
			$changed = $this->findEntry($root, $id);
			if ($metadataChanges === [] && $upToDate) {
				// only the formats or links: reading the EPUB and the cover again would be slow
				$this->setFormats($book, $changed, $opfMeta);
				$book->setSourceVersion($changed->sourceVersion());
				$this->mapper->update($book);
			} else {
				$this->index($user, $changed, $book);
			}
		} elseif ($book->getUpdatedFields() !== []) {
			$this->mapper->update($book);
		}
		$this->recordChanges($before, $book, $shelf);

		return $this->getBook($user, $id);
	}

	/**
	 * Add the changes of the reading status, finish date and rating to the
	 * reading history
	 */
	private function recordChanges(Book $before, Book $book, ?string $shelf): void {
		$userId = $book->getUserId();
		$id = $book->getFolderId();
		$status = $book->getStatus();
		if ($status === Book::STATUS_READ
			&& ($before->getStatus() !== $status || $before->getFinishedAt() !== $book->getFinishedAt())) {
			$data = HistoryService::snapshot($book) + ['shelf' => $shelf, 'from' => $before->getStatus()];
			if ($book->getFinishedAt() === null) {
				// read some time before, e.g. a book of the user's past added to the library
				$data['earlier'] = true;
			}
			if ($before->getStatus() === Book::STATUS_READ) {
				// a corrected finish date, not another time read
				$data['replaces'] = $before->getFinishedAt();
			}
			if ($before->getUpNext() !== null) {
				$data['upNext'] = true;
			}
			$this->history->record($userId, $id, HistoryService::FINISHED, $data, $book->getFinishedAt());
		} elseif ($before->getStatus() !== $status) {
			$this->history->record($userId, $id, HistoryService::STATUS, ['from' => $before->getStatus(), 'to' => $status]);
		}
		if ($before->getRating() !== $book->getRating()) {
			$this->history->record($userId, $id, HistoryService::RATED, ['rating' => $book->getRating(), 'previous' => $before->getRating()]);
		}
	}

	/**
	 * Validate the changed metadata fields and apply them
	 *
	 * @param array<string, mixed> $changes
	 * @param list<array{name: string, sortName: ?string}> $currentAuthors to keep the sort names of known authors
	 * @param bool $paper paper books need a title
	 * @throws LibraryException if a value is invalid
	 */
	private function applyMetadataChanges(BookMetadata $meta, array $changes, array $currentAuthors, bool $paper): void {
		foreach ($changes as $field => $value) {
			if ($field !== 'authors' && $value !== null && !is_scalar($value)) {
				throw new LibraryException($this->l10n->t('Invalid value for %s', [$field]));
			}
			switch ($field) {
				case 'title':
					$meta->title = $this->validTitle($value);
					if ($meta->title === null && $paper) {
						throw new LibraryException($this->l10n->t('Please enter a title'));
					}
					break;
				case 'authors':
					$meta->authors = $this->authorList($currentAuthors, is_array($value) ? $value : []);
					break;
				case 'isbn':
					$isbn = $this->nullIfEmpty($value);
					$meta->isbn = $isbn === null ? null
						: (Isbn::normalize($isbn) ?? throw new LibraryException($this->l10n->t('"%s" is not a valid ISBN', [$isbn])));
					break;
				case 'language':
					$language = $this->nullIfEmpty($value);
					if ($language !== null && preg_match('/^[a-z]{2,3}([_-][a-z0-9]{1,8})*$/i', $language) !== 1) {
						throw new LibraryException($this->l10n->t('Invalid language'));
					}
					$meta->language = $language === null ? null : mb_substr($language, 0, Book::LANGUAGE_MAX_LENGTH);
					break;
				case 'publisher':
					$meta->publisher = $this->limitedText($value, Book::PUBLISHER_MAX_LENGTH, $this->l10n->t('Publisher'));
					break;
				case 'published':
					$meta->published = $this->limitedText($value, Book::PUBLISHED_MAX_LENGTH, $this->l10n->t('Published'));
					break;
				case 'description':
					$meta->description = $this->limitedText($value, Book::DESCRIPTION_MAX_LENGTH, $this->l10n->t('Description'));
					break;
			}
		}
	}

	/**
	 * Validate the changed formats and links and apply them. A link adds its
	 * format, links of formats the book is not owned in are removed.
	 *
	 * @param array<string, mixed> $changes formats: list of BookMetadata::FORMATS,
	 *                                      links: URL (empty to remove) by format
	 * @throws LibraryException if a value is invalid
	 */
	private function applyFormatChanges(BookMetadata $meta, array $changes, bool $hasEpub): void {
		if ($changes === []) {
			return;
		}
		$formats = $meta->formats ?? ($hasEpub ? [] : [BookMetadata::PAPER]);
		if (array_key_exists('formats', $changes)) {
			$formats = $changes['formats'];
			if (!is_array($formats) || array_diff($formats, BookMetadata::FORMATS) !== []) {
				throw new LibraryException($this->l10n->t('Unknown format'));
			}
		}
		if (array_key_exists('links', $changes)) {
			if (!is_array($changes['links'])) {
				throw new LibraryException($this->l10n->t('Invalid value for %s', ['links']));
			}
			foreach ($changes['links'] as $format => $url) {
				if (!in_array($format, BookMetadata::LINK_FORMATS, true) || ($url !== null && !is_string($url))) {
					throw new LibraryException($this->l10n->t('Invalid value for %s', ['links']));
				}
				$url = $this->nullIfEmpty($url);
				if ($url === null) {
					unset($meta->links[$format]);
					continue;
				}
				if (mb_strlen($url) > self::MAX_LINK_LENGTH || !EpubParser::isWebLink($url)) {
					throw new LibraryException($this->l10n->t('Please enter a link starting with https://'));
				}
				$meta->links[$format] = $url;
				$formats[] = $format;
			}
		}
		if (!$hasEpub && array_intersect(BookMetadata::FORMATS, $formats) === []) {
			throw new LibraryException($this->l10n->t('A book needs at least one format'));
		}
		if ($hasEpub) {
			// the EPUB file makes it an ebook, without it the book isn't one any more
			$formats = array_diff($formats, [BookMetadata::EBOOK]);
		}
		$meta->formats = array_values(array_intersect(BookMetadata::FORMATS, $formats));
		$meta->links = array_intersect_key($meta->links, array_flip($meta->effectiveFormats($hasEpub)));
	}

	/**
	 * @throws LibraryException if the text is too long
	 */
	private function limitedText(mixed $value, int $maxLength, string $label): ?string {
		$text = $this->nullIfEmpty($value);
		if ($text !== null && mb_strlen($text) > $maxLength) {
			throw new LibraryException($this->l10n->t('%1$s must not be longer than %2$d characters', [$label, $maxLength]));
		}
		return $text;
	}

	private function writeOpf(BookEntry $entry, BookMetadata $meta): void {
		$xml = $this->opfWriter->write($entry->opf?->getContent(), $meta);
		if ($entry->opf !== null) {
			$entry->opf->putContent($xml);
		} else {
			$entry->folder->newFile(self::OPF_FILE, $xml);
		}
	}

	/**
	 * Store the order of the "Up next" list. Books of the list which are
	 * missing in $ids are appended in their current order.
	 *
	 * @param int[] $ids book ids
	 */
	public function reorderUpNext(IUser $user, array $ids): void {
		$books = $this->mapper->findAllForUser($user->getUID());
		$current = array_filter($books, fn (Book $book) => $book->getUpNext() !== null);
		uasort($current, fn (Book $a, Book $b) => $a->getUpNext() <=> $b->getUpNext());

		$order = [];
		foreach ($ids as $id) {
			if (isset($current[(int)$id])) {
				$order[(int)$id] = $current[(int)$id];
			}
		}
		$order += $current;

		$position = 0;
		foreach ($order as $book) {
			if ($book->getUpNext() !== $position) {
				$book->setUpNext($position);
				$this->mapper->update($book);
			}
			$position++;
		}
	}

	/**
	 * @throws LibraryException if the title is too long
	 */
	private function validTitle(mixed $title): ?string {
		$title = $this->nullIfEmpty($title);
		if ($title !== null && mb_strlen($title) > Book::TITLE_MAX_LENGTH) {
			throw new LibraryException($this->l10n->t('The title must not be longer than %d characters', [Book::TITLE_MAX_LENGTH]));
		}
		return $title;
	}

	/**
	 * @return ?int the finish date, null for a book read earlier, when exactly doesn't matter
	 * @throws LibraryException if the date is not a timestamp or in the future
	 */
	private function validFinishDate(mixed $finishedAt): ?int {
		if ($finishedAt === null || $finishedAt === '') {
			return null;
		}
		// a day of tolerance for clients in other time zones
		$value = filter_var($finishedAt, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => time() + 86400]]);
		if ($value === false) {
			throw new LibraryException($this->l10n->t('Invalid finish date'));
		}
		return $value;
	}

	/**
	 * The rating is kept when the status changes, so a book read again keeps its stars
	 *
	 * @throws LibraryException if the rating is not null or a whole number from 1 to 5
	 */
	private function validRating(mixed $rating): ?int {
		if ($rating === null || $rating === '' || $rating === 0 || $rating === '0') {
			return null;
		}
		$value = filter_var($rating, FILTER_VALIDATE_INT, ['options' => ['min_range' => Book::RATING_MIN, 'max_range' => Book::RATING_MAX]]);
		if ($value === false) {
			throw new LibraryException($this->l10n->t('The rating must be between %1$d and %2$d stars', [Book::RATING_MIN, Book::RATING_MAX]));
		}
		return $value;
	}

	/**
	 * Starting or finishing a book takes it off the "Up next" list, only
	 * read books have a finish date. It is now, until the user changes it,
	 * or removes it for a book read earlier.
	 */
	private function setStatus(Book $book, string $status): void {
		if (!in_array($status, Book::STATUSES, true)) {
			throw new LibraryException($this->l10n->t('Unknown reading status'));
		}
		if ($status === $book->getStatus()) {
			return;
		}
		$book->setStatus($status);
		$book->setFinishedAt($status === Book::STATUS_READ ? time() : null);
		if ($status !== Book::STATUS_UNREAD) {
			$book->setUpNext(null);
		}
	}

	/**
	 * Moves the whole book folder to the trash bin.
	 */
	public function deleteBook(IUser $user, int $id): void {
		$root = $this->getLibraryFolder($user);
		$entry = $this->findEntry($root, $id);
		$entry->folder->delete();
		try {
			$book = $this->mapper->findByFolderId($user->getUID(), $id);
			$this->mapper->delete($book);
			$this->history->record($user->getUID(), $id, HistoryService::REMOVED, HistoryService::snapshot($book) + ['shelf' => $entry->shelf]);
		} catch (DoesNotExistException) {
		}
		$this->highlightLinks->deleteByFolder($user->getUID(), $id);
		$this->shares->deleteEndedForBooks($user->getUID(), [$id]);
		$this->covers->deleteUnused([$id]);
	}

	/**
	 * The EPUB file of a book, null for a paper book
	 */
	public function getEpubFile(IUser $user, int $id): ?File {
		return $this->findEntry($this->getLibraryFolder($user), $id)->epub;
	}

	/**
	 * Put an EPUB file shared with the recipient into their library. If
	 * they have the book without EPUB file, e.g. as paper book or from an
	 * earlier share, the EPUB is added to it. Otherwise it gets a new book
	 * folder, not on a shelf, with the metadata and the cover of the
	 * owner's book, so the recipient keeps them when the owner stops
	 * sharing the book. The recipient's reading status, rating, notes and
	 * highlights are their own.
	 *
	 * @param File $received the shared EPUB file, where the share put it in the recipient's files
	 * @return int the id of the recipient's book
	 * @throws LibraryException if the owner's book is gone or the file can't be moved into the library
	 */
	public function receiveSharedBook(IUser $owner, int $ownerBookId, IUser $recipient, File $received): int {
		$ownerRoot = $this->findLibraryFolder($owner) ?? throw new LibraryException($this->l10n->t('Book not found'), 404);
		$meta = $this->readMetadata($this->findEntry($ownerRoot, $ownerBookId));
		$root = $this->getLibraryFolder($recipient);

		$existing = $this->findBookWithoutEpub($recipient, $root, $meta);
		if ($existing !== null) {
			$opfMeta = $existing->opf === null ? null : $this->readOpf($existing->opf);
			if ($opfMeta !== null && $opfMeta->formats === null) {
				// the user has the paper book and now the ebook as well, see addEpub()
				$opfMeta->formats = [BookMetadata::PAPER];
				$this->writeOpf($existing, $opfMeta);
			}
			$this->moveInto($received, $existing->folder, false);
			return $this->reindex($recipient, $root, $existing->folder->getId())['id'];
		}

		// the recipient gets the ebook, not the owner's paper book or audiobook
		$meta->formats = [BookMetadata::EBOOK];
		$meta->links = [];
		$title = $meta->title ?? pathinfo($received->getName(), PATHINFO_FILENAME);
		$folder = $root->newFolder($root->getNonExistingName($this->folderName($title)));
		$epub = $this->moveInto($received, $folder, true);
		$opf = $folder->newFile(self::OPF_FILE, $this->opfWriter->write(null, $meta));
		$cover = null;
		if ($meta->cover !== null) {
			$type = (new \finfo(FILEINFO_MIME_TYPE))->buffer($meta->cover);
			$extension = is_string($type) ? (self::COVER_TYPES[$type] ?? null) : null;
			if ($extension !== null) {
				$cover = $folder->newFile('cover.' . $extension, $meta->cover);
			}
		}
		$this->saveMetadata($recipient, new BookEntry($folder, null, $epub, $opf, $cover), null, $meta, time());
		return $folder->getId();
	}

	/**
	 * The user's book without EPUB file which is the same book, null if
	 * there is none. Whether it has an EPUB file is checked in its folder:
	 * the index may not know yet, e.g. that the EPUB of an earlier share
	 * is gone.
	 */
	private function findBookWithoutEpub(IUser $user, Folder $root, BookMetadata $meta): ?BookEntry {
		foreach ($this->mapper->findAllForUser($user->getUID()) as $book) {
			if ($this->comparer->findDuplicate($meta, [$book]) === null) {
				continue;
			}
			try {
				$entry = $this->findEntry($root, $book->getFolderId());
			} catch (LibraryException) {
				continue; // removed from the library meanwhile
			}
			if ($entry->epub === null) {
				return $entry;
			}
		}
		return null;
	}

	/**
	 * @param bool $newFolder whether the folder was just created for the file, it is removed again if the move fails
	 * @throws LibraryException if Nextcloud doesn't allow the move, e.g. into a shared folder
	 */
	private function moveInto(File $file, Folder $folder, bool $newFolder): File {
		try {
			$moved = $file->move($folder->getPath() . '/' . $folder->getNonExistingName($file->getName()));
		} catch (\Exception $e) {
			if ($newFolder) {
				$folder->delete();
			}
			throw new LibraryException($e->getMessage());
		}
		if (!$moved instanceof File) {
			throw new \LogicException('Moving a file gave a folder');
		}
		return $moved;
	}

	public function getNotes(IUser $user, int $id): string {
		return $this->readTextFile($user, $id, self::NOTES_FILE);
	}

	public function setNotes(IUser $user, int $id, string $content): void {
		$this->writeTextFile($user, $id, self::NOTES_FILE, $content);
		if (trim($content) !== '') {
			$this->history->record($user->getUID(), $id, HistoryService::NOTES);
		}
	}

	/**
	 * The highlights are a highlights.md in the book folder, filled by the
	 * user, e.g. with an export of their reading app
	 */
	public function getHighlights(IUser $user, int $id): string {
		return $this->readTextFile($user, $id, self::HIGHLIGHTS_FILE);
	}

	/**
	 * @param bool $byHand false for highlights imported from a highlight
	 *                     service, which records its own event
	 */
	public function setHighlights(IUser $user, int $id, string $content, bool $byHand = true): void {
		$this->writeTextFile($user, $id, self::HIGHLIGHTS_FILE, $content);
		if ($byHand && trim($content) !== '') {
			$this->history->record($user->getUID(), $id, HistoryService::HIGHLIGHTS);
		}
	}

	private function readTextFile(IUser $user, int $id, string $name): string {
		$folder = $this->findEntry($this->getLibraryFolder($user), $id)->folder;
		try {
			$file = $folder->get($name);
			return $file instanceof File ? $file->getContent() : '';
		} catch (NotFoundException) {
			return '';
		}
	}

	/**
	 * A missing file is only created for content: opening an empty tab
	 * leaves nothing behind. An existing file is kept, even if emptied.
	 */
	private function writeTextFile(IUser $user, int $id, string $name, string $content): void {
		$folder = $this->findEntry($this->getLibraryFolder($user), $id)->folder;
		try {
			$file = $folder->get($name);
			if (!$file instanceof File) {
				throw new LibraryException($this->l10n->t('%s is not a file', [$name]));
			}
			$file->putContent($content);
		} catch (NotFoundException) {
			if ($content !== '') {
				$folder->newFile($name, $content);
			}
		}
	}

	public function createShelf(IUser $user, string $name): void {
		$root = $this->getLibraryFolder($user);
		$name = $this->validateShelfName($name);
		if ($root->nodeExists($name)) {
			throw new LibraryException($this->l10n->t('A shelf or book with this name already exists'));
		}
		$root->newFolder($name);
	}

	public function renameShelf(IUser $user, string $name, string $newName): void {
		$root = $this->getLibraryFolder($user);
		$folder = $this->getShelfFolder($root, $name, false);
		$newName = $this->validateShelfName($newName);
		if ($newName === $name) {
			return;
		}
		if ($root->nodeExists($newName)) {
			throw new LibraryException($this->l10n->t('A shelf or book with this name already exists'));
		}
		$folder->move($root->getPath() . '/' . $newName);
	}

	/**
	 * Only empty shelves can be deleted, books have to be moved away first.
	 */
	public function deleteShelf(IUser $user, string $name): void {
		$root = $this->getLibraryFolder($user);
		$folder = $this->getShelfFolder($root, $name, false);
		if ($folder->searchByMime(self::EPUB_MIME) !== [] || $this->searchOpfFiles($folder) !== []) {
			throw new LibraryException($this->l10n->t('Only empty shelves can be deleted'));
		}
		$folder->delete();
	}

	/**
	 * Where a file or folder of the library is shown in the app, for "Show
	 * in Books" in the Files app: the book whose folder it is or is in, else
	 * the shelf it is on. Empty for the library folder itself and for
	 * anything which is neither in a book folder nor on a shelf.
	 *
	 * @return array{book?: int, shelf?: string}
	 */
	public function locate(IUser $user, int $fileId): array {
		try {
			$root = $this->findLibraryFolder($user);
		} catch (LibraryException) {
			return [];
		}
		$node = $root?->getFirstNodeById($fileId);
		if ($root === null || $node === null || $node->getId() === $root->getId()
			|| !str_starts_with($node->getPath(), $root->getPath() . '/')) {
			return [];
		}
		$parts = explode('/', substr($node->getPath(), strlen($root->getPath()) + 1));
		if (array_filter($parts, fn ($p) => str_starts_with($p, '.')) !== []) {
			return [];
		}
		// the folder of an unshelved book, or of a book on a shelf
		foreach ([1, 2] as $depth) {
			if (count($parts) < $depth || (count($parts) === $depth && !$node instanceof Folder)) {
				break;
			}
			try {
				$folder = $root->get(implode('/', array_slice($parts, 0, $depth)));
				$entry = $this->findEntry($root, $folder->getId());
				return array_filter(['book' => $entry->folder->getId(), 'shelf' => $entry->shelf], fn ($v) => $v !== null);
			} catch (LibraryException|NotFoundException) {
			}
		}
		if (count($parts) > 1 || $node instanceof Folder) {
			return ['shelf' => $parts[0]];
		}
		return [];
	}

	/**
	 * Names of the shelves: the folders directly in the library which are
	 * not the folder of a book. Unlike scan() this only lists the library
	 * folder, so shelves are only known as such when their books are indexed.
	 *
	 * @return list<string>
	 */
	public function getShelfNames(IUser $user): array {
		try {
			$root = $this->findLibraryFolder($user);
		} catch (LibraryException) {
			return [];
		}
		if ($root === null) {
			return [];
		}
		$books = array_flip($this->mapper->findFolderIdsForUser($user->getUID()));
		$shelves = [];
		foreach ($root->getDirectoryListing() as $node) {
			if ($node instanceof Folder && !str_starts_with($node->getName(), '.') && !isset($books[$node->getId()])) {
				$shelves[] = $node->getName();
			}
		}
		usort($shelves, 'strnatcasecmp');
		return $shelves;
	}

	/**
	 * Whether the book has notes and highlights, without reading the rest
	 * of the book folder
	 *
	 * @return array{notes: bool, highlights: bool}
	 */
	public function hasTextFiles(IUser $user, int $id): array {
		$result = ['notes' => false, 'highlights' => false];
		try {
			$folder = $this->findLibraryFolder($user)?->getFirstNodeById($id);
		} catch (LibraryException) {
			return $result;
		}
		if (!$folder instanceof Folder) {
			return $result;
		}
		foreach (['notes' => self::NOTES_FILE, 'highlights' => self::HIGHLIGHTS_FILE] as $key => $name) {
			try {
				$file = $folder->get($name);
				$result[$key] = $file instanceof File && $file->getSize() > 0;
			} catch (NotFoundException) {
			}
		}
		return $result;
	}

	public function hasBook(IUser $user, int $id): bool {
		try {
			$this->mapper->findByFolderId($user->getUID(), $id);
			return true;
		} catch (DoesNotExistException) {
			return false;
		}
	}

	/**
	 * Find all books in the library: folders with an EPUB or a metadata.opf,
	 * directly in the library or on a shelf. EPUB files which are not in a
	 * book folder are returned as "loose", see organizeLibrary().
	 *
	 * @return array{entries: list<BookEntry>, loose: list<array{file: File, shelf: ?string}>, shelves: string[]}
	 */
	private function scan(Folder $root): array {
		$found = [
			'epub' => $this->relativeFiles($root, $root->searchByMime(self::EPUB_MIME)),
			'opf' => $this->relativeFiles($root, $this->searchOpfFiles($root)),
			'cover' => $this->relativeFiles($root, array_filter(
				$root->search('cover.'),
				fn (Node $node) => in_array(strtolower($node->getName()), self::COVER_FILES, true),
			)),
			'highlights' => $this->relativeFiles($root, array_filter(
				$root->search(self::HIGHLIGHTS_FILE),
				fn (Node $node) => strtolower($node->getName()) === self::HIGHLIGHTS_FILE,
			)),
		];

		// a top level folder is a shelf if it contains book folders
		$shelves = [];
		foreach ($root->getDirectoryListing() as $node) {
			if ($node instanceof Folder && !str_starts_with($node->getName(), '.')) {
				$shelves[$node->getName()] = false;
			}
		}
		foreach ([...$found['epub'], ...$found['opf']] as $item) {
			if (count($item['parts']) === 3) {
				$shelves[$item['parts'][0]] = true;
			}
		}

		/** @var array<int, array{folder: Folder, shelf: ?string, epub: ?File, opf: ?File, cover: ?File, highlights: ?File}> $books */
		$books = [];
		$loose = [];
		foreach (['epub', 'opf'] as $kind) {
			foreach ($found[$kind] as ['file' => $file, 'parts' => $parts]) {
				$shelf = null;
				if (count($parts) === 3) {
					$shelf = $parts[0];
				} elseif (count($parts) === 2 && ($shelves[$parts[0]] ?? false)) {
					if ($kind === 'epub') {
						$loose[] = ['file' => $file, 'shelf' => $parts[0]];
					}
					continue;
				} elseif (count($parts) === 2) {
					// a book folder without shelf
					unset($shelves[$parts[0]]);
				} else {
					if ($kind === 'epub') {
						$loose[] = ['file' => $file, 'shelf' => null];
					}
					continue;
				}
				$folder = $this->parentFolder($file);
				$books[$folder->getId()] ??= ['folder' => $folder, 'shelf' => $shelf, 'epub' => null, 'opf' => null, 'cover' => null, 'highlights' => null];
				// the first file by name wins, the same as in findEntry()
				$books[$folder->getId()][$kind] ??= $file;
			}
		}
		foreach (['cover', 'highlights'] as $kind) {
			foreach ($found[$kind] as ['file' => $file]) {
				$folderId = $this->parentFolder($file)->getId();
				if (isset($books[$folderId])) {
					$books[$folderId][$kind] ??= $file;
				}
			}
		}

		$entries = array_map(
			fn (array $b) => new BookEntry($b['folder'], $b['shelf'], $b['epub'], $b['opf'], $b['cover'], $b['highlights']),
			array_values($books),
		);
		return ['entries' => $entries, 'loose' => $loose, 'shelves' => array_keys($shelves)];
	}

	/**
	 * Visible files with their path relative to the root, sorted by path
	 *
	 * @param Node[] $nodes
	 * @return list<array{file: File, parts: list<string>}>
	 */
	private function relativeFiles(Folder $root, array $nodes): array {
		$prefix = $root->getPath() . '/';
		$files = [];
		foreach ($nodes as $node) {
			if (!$node instanceof File || !str_starts_with($node->getPath(), $prefix)) {
				continue;
			}
			$parts = explode('/', substr($node->getPath(), strlen($prefix)));
			if (array_filter($parts, fn ($p) => str_starts_with($p, '.')) !== []) {
				continue; // hidden folders and files
			}
			$files[] = ['file' => $node, 'parts' => $parts];
		}
		usort($files, fn ($a, $b) => strnatcasecmp($a['file']->getPath(), $b['file']->getPath()));
		return $files;
	}

	/**
	 * @return Node[] the metadata.opf files in the folder and its subfolders
	 */
	private function searchOpfFiles(Folder $folder): array {
		return array_values(array_filter(
			$folder->search(self::OPF_FILE),
			fn (Node $node) => strtolower($node->getName()) === self::OPF_FILE,
		));
	}

	/**
	 * The folder a node is in. For a node which is the root of its own mount,
	 * e.g. a single file shared with the user, getParent() takes the parent's
	 * id from the owner's storage: the owner's folder, with the user's path.
	 * Look the parent up by path then.
	 */
	private function parentFolder(Node $node): Folder {
		if ($node->getInternalPath() !== '') {
			return $node->getParent();
		}
		$parent = $this->rootFolder->get(dirname($node->getPath()));
		if (!$parent instanceof Folder) {
			throw new NotFoundException('The parent of ' . $node->getPath() . ' is not a folder');
		}
		return $parent;
	}

	/**
	 * Move a loose epub into its own book folder.
	 */
	private function wrapLooseFile(File $file): ?File {
		try {
			$parent = $this->parentFolder($file);
			$name = pathinfo($file->getName(), PATHINFO_FILENAME);
			$folder = $parent->newFolder($parent->getNonExistingName($this->folderName($name)));
			$moved = $file->move($folder->getPath() . '/' . $file->getName());
			return $moved instanceof File ? $moved : null;
		} catch (\Throwable $e) {
			$this->logger->warning('Could not move ' . $file->getPath() . ' into a book folder', ['exception' => $e]);
			return null;
		}
	}

	/**
	 * Read the metadata from the book's files: metadata.opf wins over the
	 * EPUB, the cover image over the EPUB's cover.
	 */
	private function index(IUser $user, BookEntry $entry, ?Book $book): Book {
		return $this->saveMetadata($user, $entry, $book, $this->readMetadata($entry), $entry->addedAt());
	}

	private function readMetadata(BookEntry $entry): BookMetadata {
		$epubMeta = $entry->epub !== null ? $this->parseFile($entry->epub) : null;
		$opfMeta = $entry->opf !== null ? $this->readOpf($entry->opf) : null;
		$meta = BookMetadata::merge($opfMeta, $epubMeta);
		if ($entry->cover !== null) {
			$meta->cover = $this->readFile($entry->cover, self::MAX_COVER_SIZE) ?? $meta->cover;
		}
		return $meta;
	}

	/**
	 * The file is copied to a local temporary file, as ZipArchive needs one.
	 * Reading it through the node works for every storage, and unlike
	 * getStorage()->getLocalFile() also for nodes from a search, whose
	 * internal path is relative to the folder that was searched.
	 */
	private function parseFile(File $file): ?BookMetadata {
		$tmpPath = null;
		try {
			$in = $file->fopen('rb');
			if ($in === false) {
				return null;
			}
			try {
				$tmpPath = $this->tempManager->getTemporaryFile('.epub');
				if ($tmpPath === false) {
					return null;
				}
				$out = fopen($tmpPath, 'wb');
				if ($out === false) {
					return null;
				}
				stream_copy_to_stream($in, $out);
				fclose($out);
			} finally {
				fclose($in);
			}
			return $this->parser->parse($tmpPath);
		} catch (\Throwable $e) {
			$this->logger->info('Could not parse ' . $file->getPath(), ['exception' => $e]);
			return null;
		} finally {
			if (is_string($tmpPath)) {
				@unlink($tmpPath);
			}
		}
	}

	private function readOpf(File $file): ?BookMetadata {
		$xml = $this->readFile($file, self::MAX_OPF_SIZE);
		return $xml === null ? null : $this->parser->parseOpf($xml);
	}

	private function readFile(File $file, int $maxSize): ?string {
		try {
			return $file->getSize() > $maxSize ? null : $file->getContent();
		} catch (\Throwable $e) {
			$this->logger->info('Could not read ' . $file->getPath(), ['exception' => $e]);
			return null;
		}
	}

	/**
	 * Turn author names from the frontend into an author list. The sort
	 * names of already known authors are kept.
	 *
	 * @param list<array{name: string, sortName: ?string}> $currentAuthors
	 * @param array<mixed> $names
	 * @return list<array{name: string, sortName: ?string}>
	 * @throws LibraryException if a name is too long
	 */
	private function authorList(array $currentAuthors, array $names): array {
		$sortNames = array_column($currentAuthors, 'sortName', 'name');
		$authors = [];
		foreach ($names as $name) {
			$name = is_scalar($name) ? $this->nullIfEmpty($name) : null;
			if ($name !== null && mb_strlen($name) > Book::AUTHOR_MAX_LENGTH) {
				throw new LibraryException($this->l10n->t('Author names must not be longer than %d characters', [Book::AUTHOR_MAX_LENGTH]));
			}
			if ($name !== null && !isset($authors[$name])) {
				$authors[$name] = ['name' => $name, 'sortName' => $sortNames[$name] ?? null];
			}
		}
		return array_values($authors);
	}

	private function saveMetadata(IUser $user, BookEntry $entry, ?Book $book, BookMetadata $meta, int $addedAt): Book {
		$isNew = $book === null;
		$folderId = $entry->folder->getId();
		$book ??= new Book();
		$book->setUserId($user->getUID());
		$book->setFolderId($folderId);
		$book->setFileId($entry->epub?->getId());
		$book->setTitle($this->truncate($meta->title, Book::TITLE_MAX_LENGTH));
		$book->setAuthorList($meta->authors);
		$book->setIsbn($meta->isbn);
		$book->setLanguage($this->truncate($meta->language, Book::LANGUAGE_MAX_LENGTH));
		$book->setPublisher($this->truncate($meta->publisher, Book::PUBLISHER_MAX_LENGTH));
		$book->setPublished($this->truncate($meta->published, Book::PUBLISHED_MAX_LENGTH));
		$book->setDescription($meta->description);
		$book->setHasCover($meta->cover !== null && $this->covers->store($folderId, $meta->cover));
		$this->setFormats($book, $entry, $meta);
		$book->setSourceVersion($entry->sourceVersion());
		if ($isNew) {
			$book->setAddedAt($addedAt);
			try {
				$book = $this->mapper->insert($book);
				$this->history->record($user->getUID(), $folderId, HistoryService::ADDED, HistoryService::snapshot($book) + ['shelf' => $entry->shelf], $addedAt);
				return $book;
			} catch (DBException $e) {
				if ($e->getReason() !== DBException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
					throw $e;
				}
				// indexed by a parallel request (e.g. a second browser tab) in the meantime
				return $this->mapper->findByFolderId($user->getUID(), $folderId);
			}
		}
		return $this->mapper->update($book);
	}

	private function setFormats(Book $book, BookEntry $entry, BookMetadata $meta): void {
		$formats = $meta->effectiveFormats($entry->epub !== null);
		$book->setFormatList($formats);
		$book->setLinkMap(array_intersect_key($meta->links, array_flip($formats)));
	}

	/**
	 * Find a book by its id, the file id of its folder. Follows the same
	 * rules as scan().
	 *
	 * @throws LibraryException if the folder is not a book in the library
	 */
	private function findEntry(Folder $root, int $id): BookEntry {
		$notFound = new LibraryException($this->l10n->t('Book not found'), 404);
		$folder = $root->getFirstNodeById($id);
		if (!$folder instanceof Folder || $folder->getId() === $root->getId()) {
			throw $notFound;
		}
		$parts = explode('/', substr($folder->getPath(), strlen($root->getPath()) + 1));
		if (array_filter($parts, fn ($p) => str_starts_with($p, '.')) !== []) {
			throw $notFound;
		}
		$shelf = match (count($parts)) {
			2 => $parts[0],
			1 => null,
			default => throw $notFound,
		};
		// a top level folder with book folders in it is a shelf, not a book
		if ($shelf === null && $this->containsBookFolders($folder)) {
			throw $notFound;
		}

		$epubs = [];
		$covers = [];
		$opf = null;
		$highlights = null;
		foreach ($folder->getDirectoryListing() as $node) {
			if (!$node instanceof File || str_starts_with($node->getName(), '.')) {
				continue;
			}
			$name = strtolower($node->getName());
			if ($node->getMimetype() === self::EPUB_MIME) {
				$epubs[] = $node;
			} elseif ($name === self::OPF_FILE) {
				$opf = $node;
			} elseif ($name === self::HIGHLIGHTS_FILE) {
				$highlights = $node;
			} elseif (in_array($name, self::COVER_FILES, true)) {
				$covers[] = $node;
			}
		}
		$byName = fn (File $a, File $b) => strnatcasecmp($a->getName(), $b->getName());
		usort($epubs, $byName);
		usort($covers, $byName);
		if ($epubs === [] && $opf === null) {
			throw $notFound;
		}
		return new BookEntry($folder, $shelf, $epubs[0] ?? null, $opf, $covers[0] ?? null, $highlights);
	}

	private function containsBookFolders(Folder $folder): bool {
		$files = $this->relativeFiles($folder, [...$folder->searchByMime(self::EPUB_MIME), ...$this->searchOpfFiles($folder)]);
		foreach ($files as $item) {
			if (count($item['parts']) === 2) {
				return true;
			}
		}
		return false;
	}

	private function getShelfFolder(Folder $root, string $name, bool $create): Folder {
		$name = $this->validateShelfName($name);
		try {
			$node = $root->get($name);
			if ($node instanceof Folder) {
				return $node;
			}
		} catch (NotFoundException) {
			if ($create) {
				return $root->newFolder($name);
			}
		}
		throw new LibraryException($this->l10n->t('Shelf not found'), 404);
	}

	private function validateShelfName(string $name): string {
		$name = trim($name);
		if ($name === '' || str_starts_with($name, '.')) {
			throw new LibraryException($this->l10n->t('Invalid shelf name'));
		}
		try {
			$this->filenameValidator->validateFilename($name);
		} catch (InvalidPathException $e) {
			throw new LibraryException($e->getMessage());
		}
		return $name;
	}

	private function folderName(string $title): string {
		// control characters, e.g. from catalog data, don't belong in a file name
		$title = preg_replace('/\p{Cc}/u', '', $title) ?? $title;
		$name = trim($this->filenameValidator->sanitizeFilename(str_replace(['/', '\\'], '-', $title)));
		$name = ltrim($name, '.');
		if (mb_strlen($name) > 120) {
			$name = rtrim(mb_substr($name, 0, 120));
		}
		return $name !== '' ? $name : $this->l10n->t('Book');
	}

	/**
	 * @param list<BookLibraryTag> $tags
	 * @param ?BookShare $received the connection to the owner's book, if it is a book shared with the user
	 * @param list<BookLibraryBookShare> $sharedWith the users the user shared the book with
	 * @param list<BookLibrarySharedRating> $sharedRatings the users who see the user's rating, with theirs
	 * @return BookLibraryBook
	 */
	private function serialize(BookEntry $entry, ?Book $book, array $tags, ?BookShare $received, array $sharedWith, array $sharedRatings): array {
		$folder = $entry->folder;
		$sharedBy = null;
		if ($received !== null && $entry->epub !== null) {
			$sharedBy = [
				'userId' => $received->getOwnerId(),
				'displayName' => $this->userManager->getDisplayName($received->getOwnerId()) ?? $received->getOwnerId(),
			];
		}
		return [
			'id' => $folder->getId(),
			'formats' => $book?->getFormatList() ?? [$entry->isPaper() ? BookMetadata::PAPER : BookMetadata::EBOOK],
			'links' => array_map(
				fn (string $format, string $url) => ['format' => $format, 'url' => $url],
				array_keys($book?->getLinkMap() ?? []),
				array_values($book?->getLinkMap() ?? []),
			),
			'fileId' => $entry->epub?->getId(),
			'fileName' => $entry->epub?->getName(),
			'folderName' => $folder->getName(),
			'path' => $this->relativeToUserFolder($folder->getPath()),
			'size' => $entry->epub?->getSize(),
			'shelf' => $entry->shelf,
			'title' => $book?->getTitle() ?? $folder->getName(),
			'author' => $book?->getAuthor(),
			'authors' => $book?->getAuthorList() ?? [],
			'isbn' => $book?->getIsbn(),
			'language' => $book?->getLanguage(),
			'publisher' => $book?->getPublisher(),
			'published' => $book?->getPublished(),
			'description' => $book?->getDescription(),
			'hasCover' => (bool)$book?->getHasCover(),
			'coverVersion' => $book === null ? 0 : crc32($book->getSourceVersion()),
			'addedAt' => $book?->getAddedAt() ?? $entry->addedAt(),
			'indexed' => $book !== null,
			'status' => $book?->getStatus() ?? Book::STATUS_UNREAD,
			'finishedAt' => $book?->getFinishedAt(),
			'upNext' => $book?->getUpNext(),
			'rating' => $book?->getRating(),
			'hasHighlights' => $entry->highlights !== null,
			'tags' => $tags,
			'sharedBy' => $sharedBy,
			'sharedWith' => $sharedWith,
			'sharedRatings' => $sharedRatings,
		];
	}

	/**
	 * Paths are returned relative to the user's home folder, as the Files
	 * app expects them.
	 */
	private function relativeToUserFolder(string $absolutePath): string {
		// absolute paths look like /<uid>/files/<path>
		$parts = explode('/', ltrim($absolutePath, '/'), 3);
		return '/' . ($parts[2] ?? '');
	}

	/**
	 * The trimmed text without control characters (line breaks and tabs are
	 * kept), null if nothing is left
	 */
	private function nullIfEmpty(mixed $value): ?string {
		if ($value === null) {
			return null;
		}
		$value = trim(preg_replace('/[^\P{Cc}\t\n\r]/u', '', (string)$value) ?? '');
		return $value === '' ? null : $value;
	}

	private function truncate(?string $value, int $length): ?string {
		return $value === null ? null : mb_substr($value, 0, $length);
	}
}
