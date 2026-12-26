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
use OCA\BookLibrary\ResponseDefinitions;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Config\IUserConfig;
use OCP\DB\Exception as DBException;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IFilenameValidator;
use OCP\Files\InvalidPathException;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IL10N;
use OCP\ITempManager;
use OCP\IUser;
use Psr\Log\LoggerInterface;

/**
 * The library is a folder in the user's files with this layout:
 *
 *   <library>/<shelf>/<book>/<book>.epub
 *   <library>/<book>/<book>.epub          (book without shelf)
 *
 * Every book has its own folder, so additional files (notes, quotes, ...)
 * can be kept next to the epub. The file id of the folder is used as book
 * id, as it stays the same when the folder is renamed or moved to another
 * shelf, and when the EPUB in it is replaced.
 *
 * @psalm-import-type BookLibraryBook from ResponseDefinitions
 * @psalm-import-type BookLibraryLibrary from ResponseDefinitions
 */
class LibraryService {
	public const DEFAULT_PATH = '/books';
	public const NOTES_FILE = 'README.md';
	private const EPUB_MIME = 'application/epub+zip';
	/** maximum number of books parsed in a single request */
	private const PARSE_BUDGET = 25;

	public function __construct(
		private IRootFolder $rootFolder,
		private IUserConfig $userConfig,
		private BookMapper $mapper,
		private EpubParser $parser,
		private CoverService $covers,
		private TagService $tags,
		private IFilenameValidator $filenameValidator,
		private IL10N $l10n,
		private ITempManager $tempManager,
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
			$folderId = $entry['folder']->getId();
			$book = $indexed[$folderId] ?? null;
			unset($indexed[$folderId]);
			if ($this->needsIndexing($entry['file'], $book)) {
				$pending++;
			}
			$books[] = ['entry' => $entry, 'book' => $book];
		}
		// whatever is left in $indexed are books which disappeared from the library
		return $this->libraryResponse($user, $books, $scan['shelves'], $scan['loose'], $pending, count($indexed));
	}

	/**
	 * Extract the metadata of new and changed books, at most PARSE_BUDGET per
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
			$folderId = $entry['folder']->getId();
			$book = $indexed[$folderId] ?? null;
			unset($indexed[$folderId]);
			if ($budget > 0 && $this->needsIndexing($entry['file'], $book)) {
				$budget--;
				$this->index($user, $entry['folder'], $entry['file'], $book);
			}
		}

		if ($indexed !== []) {
			$this->mapper->deleteByIds(array_map(fn (Book $book) => $book->getId(), array_values($indexed)));
			$this->covers->deleteUnused(array_keys($indexed));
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

	/**
	 * New books, changed EPUBs and EPUBs which were replaced by another file
	 */
	private function needsIndexing(File $file, ?Book $book): bool {
		return $book === null
			|| $book->getFileId() !== $file->getId()
			|| $book->getFileMtime() !== $file->getMTime();
	}

	/**
	 * @param list<array{entry: array{file: File, folder: Folder, shelf: ?string}, book: ?Book}> $books
	 * @param string[] $shelves
	 * @param list<array{file: File, shelf: ?string}> $loose
	 * @return BookLibraryLibrary
	 */
	private function libraryResponse(IUser $user, array $books, array $shelves, array $loose, int $pending, int $removed): array {
		$folderIds = array_map(fn ($b) => $b['entry']['folder']->getId(), $books);
		$tagsByFolder = $this->tags->getTagsForFolders($user, $folderIds);

		$result = [];
		$shelfCounts = array_fill_keys($shelves, 0);
		$usedTags = [];
		foreach ($books as $b) {
			$serialized = $this->serialize($b['entry'], $b['book'], $tagsByFolder[$b['entry']['folder']->getId()] ?? []);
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
	 * @return BookLibraryBook
	 */
	public function importBook(IUser $user, string $tmpPath, string $fileName, ?string $shelf): array {
		$fileName = basename($fileName);
		if (!str_ends_with(strtolower($fileName), '.epub')) {
			throw new LibraryException($this->l10n->t('Only EPUB files are supported'));
		}
		$meta = $this->parser->parse($tmpPath);
		if ($meta === null) {
			throw new LibraryException($this->l10n->t('"%s" is not a valid EPUB file', [$fileName]));
		}

		$root = $this->getLibraryFolder($user);
		$parent = $shelf !== null && $shelf !== '' ? $this->getShelfFolder($root, $shelf, true) : $root;
		$title = $meta->title ?? pathinfo($fileName, PATHINFO_FILENAME);
		$bookFolder = $parent->newFolder($parent->getNonExistingName($this->folderName($title)));

		$stream = fopen($tmpPath, 'rb');
		if ($stream === false) {
			throw new \RuntimeException('Could not read the uploaded file ' . $tmpPath);
		}
		try {
			$file = $bookFolder->newFile($this->filenameValidator->sanitizeFilename($fileName), $stream);
		} finally {
			fclose($stream);
		}

		$this->saveMetadata($user, $bookFolder, $file, null, $meta, time());
		return $this->getBook($user, $bookFolder->getId());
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
		$tags = $this->tags->getTagsForFolders($user, [$entry['folder']->getId()]);
		return $this->serialize($entry, $book, $tags[$entry['folder']->getId()] ?? []);
	}

	/**
	 * Only the given fields are changed. All values are validated before
	 * anything is changed. The files are changed first, as that is what
	 * fails most likely (permissions, locks), the index is saved last.
	 *
	 * @param array{title?: ?string, authors?: string[], shelf?: ?string, tags?: string[], status?: string, finishedAt?: ?int, upNext?: bool, rating?: ?int} $data
	 * @return BookLibraryBook
	 */
	public function updateBook(IUser $user, int $id, array $data): array {
		$root = $this->getLibraryFolder($user);
		$entry = $this->findEntry($root, $id);
		try {
			$book = $this->mapper->findByFolderId($user->getUID(), $id);
		} catch (DoesNotExistException) {
			$book = $this->index($user, $entry['folder'], $entry['file'], null);
		}

		if (array_key_exists('title', $data)) {
			$book->setTitle($this->validTitle($data['title']));
		}
		if (array_key_exists('authors', $data) && is_array($data['authors'])) {
			$book->setAuthorList($this->authorList($book, $data['authors']));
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
		$shelf = $entry['shelf'];
		if (array_key_exists('shelf', $data)) {
			$shelf = $this->nullIfEmpty($data['shelf']);
			if ($shelf !== null) {
				$this->validateShelfName($shelf);
			}
		}

		if (array_key_exists('tags', $data) && is_array($data['tags'])) {
			$this->tags->setTags($user, $entry['folder']->getId(), array_map('strval', $data['tags']));
		}
		if ($shelf !== $entry['shelf']) {
			$target = $shelf === null ? $root : $this->getShelfFolder($root, $shelf, true);
			/** @var Folder $folder */
			$folder = $entry['folder'];
			$folder->move($target->getPath() . '/' . $target->getNonExistingName($folder->getName()));
		}
		if ($book->getUpdatedFields() !== []) {
			$this->mapper->update($book);
		}

		return $this->getBook($user, $id);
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
	 * @return int the finish date, now if none is given
	 * @throws LibraryException if the date is not a timestamp or in the future
	 */
	private function validFinishDate(mixed $finishedAt): int {
		if ($finishedAt === null || $finishedAt === '') {
			return time();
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
	 * read books have a finish date.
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
		$entry['folder']->delete();
		try {
			$this->mapper->delete($this->mapper->findByFolderId($user->getUID(), $id));
		} catch (DoesNotExistException) {
		}
		$this->covers->deleteUnused([$id]);
	}

	public function getNotes(IUser $user, int $id): string {
		$entry = $this->findEntry($this->getLibraryFolder($user), $id);
		try {
			$notes = $entry['folder']->get(self::NOTES_FILE);
			return $notes instanceof File ? $notes->getContent() : '';
		} catch (NotFoundException) {
			return '';
		}
	}

	public function setNotes(IUser $user, int $id, string $content): void {
		$entry = $this->findEntry($this->getLibraryFolder($user), $id);
		/** @var Folder $folder */
		$folder = $entry['folder'];
		try {
			$notes = $folder->get(self::NOTES_FILE);
			if (!$notes instanceof File) {
				throw new LibraryException($this->l10n->t('%s is not a file', [self::NOTES_FILE]));
			}
			$notes->putContent($content);
		} catch (NotFoundException) {
			if ($content !== '') {
				$folder->newFile(self::NOTES_FILE, $content);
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
		if ($folder->searchByMime(self::EPUB_MIME) !== []) {
			throw new LibraryException($this->l10n->t('Only empty shelves can be deleted'));
		}
		$folder->delete();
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
	 * Find all books in the library. EPUB files which are not in a book
	 * folder (directly in the library or on a shelf) are returned as "loose",
	 * see organizeLibrary().
	 *
	 * @return array{entries: list<array{file: File, folder: Folder, shelf: ?string}>, loose: list<array{file: File, shelf: ?string}>, shelves: string[]}
	 */
	private function scan(Folder $root): array {
		$rootPath = $root->getPath();
		$byDepth = [1 => [], 2 => [], 3 => []];
		foreach ($root->searchByMime(self::EPUB_MIME) as $file) {
			if (!$file instanceof File) {
				continue;
			}
			$relative = substr($file->getPath(), strlen($rootPath) + 1);
			$parts = explode('/', $relative);
			if (array_filter($parts, fn ($p) => str_starts_with($p, '.')) !== []) {
				continue; // skip hidden folders and files
			}
			if (isset($byDepth[count($parts)])) {
				$byDepth[count($parts)][] = ['file' => $file, 'parts' => $parts];
			}
		}
		// the same EPUB wins as in findEntry() if a folder has several
		foreach ($byDepth as &$items) {
			usort($items, fn ($a, $b) => strnatcasecmp($a['file']->getPath(), $b['file']->getPath()));
		}
		unset($items);

		// a top level folder is a shelf if it contains book folders
		$shelves = [];
		foreach ($root->getDirectoryListing() as $node) {
			if ($node instanceof Folder && !str_starts_with($node->getName(), '.')) {
				$shelves[$node->getName()] = false;
			}
		}
		foreach ($byDepth[3] as $item) {
			$shelves[$item['parts'][0]] = true;
		}

		$entries = [];
		$loose = [];
		$seenFolders = [];
		$add = function (File $file, ?string $shelf) use (&$entries, &$seenFolders) {
			$folder = $file->getParent();
			// only one book per folder
			if (isset($seenFolders[$folder->getId()])) {
				return;
			}
			$seenFolders[$folder->getId()] = true;
			$entries[] = ['file' => $file, 'folder' => $folder, 'shelf' => $shelf];
		};

		foreach ($byDepth[3] as $item) {
			$add($item['file'], $item['parts'][0]);
		}
		foreach ($byDepth[2] as $item) {
			$top = $item['parts'][0];
			if ($shelves[$top] ?? false) {
				$loose[] = ['file' => $item['file'], 'shelf' => $top];
			} else {
				// a book folder without shelf
				unset($shelves[$top]);
				$add($item['file'], null);
			}
		}
		foreach ($byDepth[1] as $item) {
			$loose[] = ['file' => $item['file'], 'shelf' => null];
		}

		return ['entries' => $entries, 'loose' => $loose, 'shelves' => array_keys($shelves)];
	}

	/**
	 * Move a loose epub into its own book folder.
	 */
	private function wrapLooseFile(File $file): ?File {
		try {
			$parent = $file->getParent();
			$name = pathinfo($file->getName(), PATHINFO_FILENAME);
			$folder = $parent->newFolder($parent->getNonExistingName($this->folderName($name)));
			$moved = $file->move($folder->getPath() . '/' . $file->getName());
			return $moved instanceof File ? $moved : null;
		} catch (\Throwable $e) {
			$this->logger->warning('Could not move ' . $file->getPath() . ' into a book folder', ['exception' => $e]);
			return null;
		}
	}

	private function index(IUser $user, Folder $folder, File $file, ?Book $book): Book {
		$meta = $this->parseFile($file);
		return $this->saveMetadata($user, $folder, $file, $book, $meta ?? new EpubMetadata(), $file->getUploadTime() ?: $file->getMTime());
	}

	/**
	 * The file is copied to a local temporary file, as ZipArchive needs one.
	 * Reading it through the node works for every storage, and unlike
	 * getStorage()->getLocalFile() also for nodes from a search, whose
	 * internal path is relative to the folder that was searched.
	 */
	private function parseFile(File $file): ?EpubMetadata {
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

	/**
	 * Turn author names from the frontend into the stored author list. The
	 * sort names of already known authors are kept.
	 *
	 * @param string[] $names
	 * @return list<array{name: string, sortName: ?string}>
	 * @throws LibraryException if a name is too long
	 */
	private function authorList(Book $book, array $names): array {
		$sortNames = array_column($book->getAuthorList(), 'sortName', 'name');
		$authors = [];
		foreach ($names as $name) {
			$name = $this->nullIfEmpty($name);
			if ($name !== null && mb_strlen($name) > Book::AUTHOR_MAX_LENGTH) {
				throw new LibraryException($this->l10n->t('Author names must not be longer than %d characters', [Book::AUTHOR_MAX_LENGTH]));
			}
			if ($name !== null && !isset($authors[$name])) {
				$authors[$name] = ['name' => $name, 'sortName' => $sortNames[$name] ?? null];
			}
		}
		return array_values($authors);
	}

	private function saveMetadata(IUser $user, Folder $folder, File $file, ?Book $book, EpubMetadata $meta, int $addedAt): Book {
		$isNew = $book === null;
		$book ??= new Book();
		$book->setUserId($user->getUID());
		$book->setFolderId($folder->getId());
		$book->setFileId($file->getId());
		$book->setTitle($this->truncate($meta->title, Book::TITLE_MAX_LENGTH));
		$book->setAuthorList($meta->authors);
		$book->setLanguage($this->truncate($meta->language, 32));
		$book->setPublisher($this->truncate($meta->publisher, 512));
		$book->setPublished($this->truncate($meta->published, 64));
		$book->setDescription($meta->description);
		$book->setHasCover($meta->cover !== null && $this->covers->store($folder->getId(), $meta->cover));
		$book->setFileMtime($file->getMTime());
		if ($isNew) {
			$book->setAddedAt($addedAt);
			try {
				return $this->mapper->insert($book);
			} catch (DBException $e) {
				if ($e->getReason() !== DBException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
					throw $e;
				}
				// indexed by a parallel request (e.g. a second browser tab) in the meantime
				return $this->mapper->findByFolderId($user->getUID(), $folder->getId());
			}
		}
		return $this->mapper->update($book);
	}

	/**
	 * Find a book by its id, the file id of its folder. Follows the same
	 * rules as scan().
	 *
	 * @return array{file: File, folder: Folder, shelf: ?string}
	 * @throws LibraryException if the folder is not a book in the library
	 */
	private function findEntry(Folder $root, int $id): array {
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
		$file = $this->findEpub($folder) ?? throw $notFound;
		return ['file' => $file, 'folder' => $folder, 'shelf' => $shelf];
	}

	/**
	 * The EPUB directly in a book folder, the first by name if there are several
	 */
	private function findEpub(Folder $folder): ?File {
		$epubs = array_filter(
			$folder->getDirectoryListing(),
			fn ($node) => $node instanceof File
				&& $node->getMimetype() === self::EPUB_MIME
				&& !str_starts_with($node->getName(), '.'),
		);
		usort($epubs, fn ($a, $b) => strnatcasecmp($a->getName(), $b->getName()));
		return $epubs[0] ?? null;
	}

	private function containsBookFolders(Folder $folder): bool {
		$prefix = $folder->getPath() . '/';
		foreach ($folder->searchByMime(self::EPUB_MIME) as $file) {
			$parts = explode('/', substr($file->getPath(), strlen($prefix)));
			if (count($parts) === 2 && !str_starts_with($parts[0], '.') && !str_starts_with($parts[1], '.')) {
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
		$name = trim($this->filenameValidator->sanitizeFilename(str_replace(['/', '\\'], '-', $title)));
		$name = ltrim($name, '.');
		if (mb_strlen($name) > 120) {
			$name = rtrim(mb_substr($name, 0, 120));
		}
		return $name !== '' ? $name : $this->l10n->t('Book');
	}

	/**
	 * @return BookLibraryBook
	 */
	private function serialize(array $entry, ?Book $book, array $tags): array {
		/** @var File $file */
		$file = $entry['file'];
		/** @var Folder $folder */
		$folder = $entry['folder'];
		return [
			'id' => $folder->getId(),
			'fileId' => $file->getId(),
			'fileName' => $file->getName(),
			'folderName' => $folder->getName(),
			'path' => $this->relativeToUserFolder($folder->getPath()),
			'size' => $file->getSize(),
			'shelf' => $entry['shelf'],
			'title' => $book?->getTitle() ?? $folder->getName(),
			'author' => $book?->getAuthor(),
			'authors' => $book?->getAuthorList() ?? [],
			'language' => $book?->getLanguage(),
			'publisher' => $book?->getPublisher(),
			'published' => $book?->getPublished(),
			'description' => $book?->getDescription(),
			'hasCover' => (bool)$book?->getHasCover(),
			'coverVersion' => $book?->getFileMtime() ?? 0,
			'addedAt' => $book?->getAddedAt() ?? ($file->getUploadTime() ?: $file->getMTime()),
			'indexed' => $book !== null,
			'status' => $book?->getStatus() ?? Book::STATUS_UNREAD,
			'finishedAt' => $book?->getFinishedAt(),
			'upNext' => $book?->getUpNext(),
			'rating' => $book?->getRating(),
			'tags' => $tags,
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

	private function nullIfEmpty(mixed $value): ?string {
		if ($value === null) {
			return null;
		}
		$value = trim((string)$value);
		return $value === '' ? null : $value;
	}

	private function truncate(?string $value, int $length): ?string {
		return $value === null ? null : mb_substr($value, 0, $length);
	}
}
