<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Controller;

use OCA\BookLibrary\AppInfo\Application;
use OCA\BookLibrary\ResponseDefinitions;
use OCA\BookLibrary\Service\BookMetadata;
use OCA\BookLibrary\Service\DuplicateBookException;
use OCA\BookLibrary\Service\LibraryException;
use OCA\BookLibrary\Service\LibraryService;
use OCA\BookLibrary\Service\ShareService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\Files\NotPermittedException;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;

/**
 * The API used by the app's frontend. All endpoints work on the library of
 * the logged in user.
 *
 * @psalm-import-type BookLibraryBook from ResponseDefinitions
 * @psalm-import-type BookLibraryDuplicate from ResponseDefinitions
 * @psalm-import-type BookLibraryError from ResponseDefinitions
 * @psalm-import-type BookLibraryLibrary from ResponseDefinitions
 */
class ApiController extends OCSController {
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private LibraryService $library,
		private ShareService $shares,
		private IL10N $l10n,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Get all books, shelves and tags of the library
	 *
	 * Read only: books which are not indexed yet are returned with what is
	 * known from the file system and counted in "pending", see the index
	 * endpoint. EPUB files which are not in a book folder are returned in
	 * "looseFiles", see the organize endpoint.
	 *
	 * @return DataResponse<Http::STATUS_OK, BookLibraryLibrary, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The library
	 * 400: The library path is not a folder
	 * 403: Not allowed to access the library folder
	 * 404: Book or shelf not found
	 * 423: A file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/library')]
	public function library(): DataResponse {
		return $this->handle(function (IUser $user) {
			$library = $this->library->getLibrary($user);
			// books shared with the user are put into the library while indexing
			$library['pending'] += $this->shares->countPending($user);
			return $library;
		});
	}

	/**
	 * Index new and changed books
	 *
	 * Reads the metadata of a limited number of books per request and
	 * removes deleted books from the index. Books other users shared are
	 * put into the library first. Call it again while "pending"
	 * is greater than 0.
	 *
	 * @return DataResponse<Http::STATUS_OK, BookLibraryLibrary, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The library
	 * 400: The library path is not a folder
	 * 403: Not allowed to access the library folder
	 * 404: Book or shelf not found
	 * 423: A file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/library/index')]
	public function indexLibrary(): DataResponse {
		return $this->handle(function (IUser $user) {
			$this->shares->receivePending($user);
			return $this->library->indexLibrary($user);
		});
	}

	/**
	 * Move EPUB files which are not in a book folder yet into folders of their own
	 *
	 * @return DataResponse<Http::STATUS_OK, BookLibraryLibrary, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The library
	 * 400: The library path is not a folder
	 * 403: Not allowed to access the library folder
	 * 404: Book or shelf not found
	 * 423: A file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/library/organize')]
	public function organizeLibrary(): DataResponse {
		return $this->handle(fn (IUser $user) => $this->library->organizeLibrary($user));
	}

	/**
	 * Upload a new book
	 *
	 * The EPUB file is sent as multipart form field "book". Unless
	 * allowDuplicate is set, a book which is in the library already, with
	 * the same ISBN or the same title and author, is not added: the answer
	 * is the book in the library, to add the file to it or add it anyway.
	 *
	 * @param ?string $shelf Shelf to put the book on, none if empty
	 * @param bool $allowDuplicate Add the book even if it is in the library already
	 * @return DataResponse<Http::STATUS_CREATED, BookLibraryBook, array{}>|DataResponse<Http::STATUS_CONFLICT, BookLibraryDuplicate, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 201: The book was added to the library
	 * 409: The book is in the library already, nothing was added
	 * 400: No valid EPUB file was uploaded or the shelf name is invalid
	 * 403: Not allowed to write to the library folder
	 * 404: Book or shelf not found
	 * 423: A file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/books')]
	public function upload(?string $shelf = null, bool $allowDuplicate = false): DataResponse {
		try {
			return $this->handle(function (IUser $user) use ($shelf, $allowDuplicate) {
				$file = $this->uploadedFile('book');
				return $this->library->importBook($user, $file['tmp_name'], $file['name'], $shelf, $allowDuplicate);
			}, Http::STATUS_CREATED);
		} catch (DuplicateBookException $e) {
			return new DataResponse(['message' => $e->getMessage(), 'book' => $e->book], Http::STATUS_CONFLICT);
		}
	}

	/**
	 * Add a book without EPUB file
	 *
	 * Creates a book folder with a metadata.opf file, e.g. for a paper book
	 * or an audiobook. The other fields are the same as for changing a
	 * book; without formats it is a paper book.
	 *
	 * @param string $title Title of the book
	 * @param ?string $shelf Shelf to put the book on, none if empty
	 * @return DataResponse<Http::STATUS_CREATED, BookLibraryBook, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 201: The book was added to the library
	 * 400: A value is invalid, e.g. the title is missing
	 * 403: Not allowed to write to the library folder
	 * 404: Not used for books which are created
	 * 423: A file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/books/paper')]
	public function createPaperBook(string $title = '', ?string $shelf = null): DataResponse {
		$data = array_intersect_key($this->request->getParams(), array_flip([...BookMetadata::EDITABLE, 'formats', 'links']));
		$data['title'] = $title;
		$data['shelf'] = $shelf;
		return $this->handle(fn (IUser $user) => $this->library->createPaperBook($user, $data), Http::STATUS_CREATED);
	}

	/**
	 * Add the EPUB file to a book without one
	 *
	 * The EPUB file is sent as multipart form field "book". Afterwards the
	 * book is an ebook as well, the metadata entered before is kept.
	 *
	 * @param int $id Id of the book, the file id of its folder
	 * @return DataResponse<Http::STATUS_OK, BookLibraryBook, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The EPUB file was added
	 * 400: No valid EPUB file was uploaded or the book already has one
	 * 403: Not allowed to write to the book folder
	 * 404: Book not found
	 * 423: A file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/books/{id}/epub', requirements: ['id' => '\d+'])]
	public function addEpub(int $id): DataResponse {
		return $this->handle(function (IUser $user) use ($id) {
			$file = $this->uploadedFile('book');
			return $this->library->addEpub($user, $id, $file['tmp_name'], $file['name']);
		});
	}

	/**
	 * Set the cover of a book
	 *
	 * The image (JPEG, PNG or WebP) is sent as multipart form field "cover"
	 * and stored as cover.<extension> in the book folder. It replaces the
	 * cover of the EPUB file.
	 *
	 * @param int $id Id of the book, the file id of its folder
	 * @return DataResponse<Http::STATUS_OK, BookLibraryBook, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The cover was changed
	 * 400: No supported image was uploaded
	 * 403: Not allowed to write to the book folder
	 * 404: Book not found
	 * 423: A file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/books/{id}/cover', requirements: ['id' => '\d+'])]
	public function setCover(int $id): DataResponse {
		return $this->handle(function (IUser $user) use ($id) {
			return $this->library->setCover($user, $id, $this->uploadedFile('cover')['tmp_name']);
		});
	}

	/**
	 * @return array{tmp_name: string, name: string}
	 * @throws LibraryException if no file was uploaded
	 */
	private function uploadedFile(string $field): array {
		$file = $this->request->getUploadedFile($field);
		$error = is_array($file) ? ($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
		if (!is_array($file) || !isset($file['tmp_name']) || $error !== UPLOAD_ERR_OK) {
			throw new LibraryException(match ($error) {
				UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => $this->l10n->t('The file is too large'),
				UPLOAD_ERR_NO_FILE => $this->l10n->t('No file was uploaded'),
				default => $this->l10n->t('The upload failed'),
			});
		}
		return ['tmp_name' => (string)$file['tmp_name'], 'name' => (string)($file['name'] ?? '')];
	}

	/**
	 * Get a book
	 *
	 * @param int $id Id of the book, the file id of its folder
	 * @return DataResponse<Http::STATUS_OK, BookLibraryBook, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The book
	 * 400: Invalid input
	 * 403: Not allowed to change the book
	 * 404: Book not found
	 * 423: A file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/books/{id}', requirements: ['id' => '\d+'])]
	public function getBook(int $id): DataResponse {
		return $this->handle(fn (IUser $user) => $this->library->getBook($user, $id));
	}

	/**
	 * Change a book
	 *
	 * Only the fields which are sent are changed: title, authors (list of
	 * names), isbn, language (e.g. "en"), publisher, published (e.g. a year)
	 * and description are written to the metadata.opf in the book folder;
	 * for ebooks empty values fall back to the EPUB's metadata. shelf
	 * (string, empty for none), tags (list of tag names, missing tags are
	 * created), status (unread, reading, read or dnf), finishedAt (unix
	 * timestamp, null for a book read earlier without date, read books
	 * only; a book marked as read is finished now), upNext (bool) and
	 * rating (1 to 5, empty for none, read books only). formats (list of
	 * paper, ebook and audio; a book with EPUB file is always an ebook) and
	 * links (object with a URL for audio, empty to remove it; a link adds
	 * its format) are written to the metadata.opf as well.
	 *
	 * @param int $id Id of the book, the file id of its folder
	 * @return DataResponse<Http::STATUS_OK, BookLibraryBook, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The changed book
	 * 400: Invalid input
	 * 403: Not allowed to change the book
	 * 404: Book not found
	 * 423: A file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/books/{id}', requirements: ['id' => '\d+'])]
	public function updateBook(int $id): DataResponse {
		$params = $this->request->getParams();
		$data = array_intersect_key($params, array_flip([...BookMetadata::EDITABLE, 'shelf', 'tags', 'status', 'finishedAt', 'upNext', 'rating', 'formats', 'links']));
		return $this->handle(fn (IUser $user) => $this->library->updateBook($user, $id, $data));
	}

	/**
	 * Move a book with its folder to the trash bin
	 *
	 * @param int $id Id of the book, the file id of its folder
	 * @return DataResponse<Http::STATUS_OK, list<empty>, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The book was deleted
	 * 400: Invalid input
	 * 403: Not allowed to change the book
	 * 404: Book not found
	 * 423: A file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/books/{id}', requirements: ['id' => '\d+'])]
	public function deleteBook(int $id): DataResponse {
		return $this->handle(function (IUser $user) use ($id) {
			$this->library->deleteBook($user, $id);
			return [];
		});
	}

	/**
	 * Get the notes of a book
	 *
	 * The notes are stored in a README.md next to the book.
	 *
	 * @param int $id Id of the book, the file id of its folder
	 * @return DataResponse<Http::STATUS_OK, array{content: string}, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The notes, empty if there are none
	 * 400: Invalid input
	 * 403: Not allowed to change the book
	 * 404: Book not found
	 * 423: A file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/books/{id}/notes', requirements: ['id' => '\d+'])]
	public function getNotes(int $id): DataResponse {
		return $this->handle(fn (IUser $user) => ['content' => $this->library->getNotes($user, $id)]);
	}

	/**
	 * Save the notes of a book
	 *
	 * @param int $id Id of the book, the file id of its folder
	 * @param string $content The notes in Markdown
	 * @return DataResponse<Http::STATUS_OK, array{content: string}, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The notes were saved
	 * 400: Invalid input
	 * 403: Not allowed to change the book
	 * 404: Book not found
	 * 423: A file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/books/{id}/notes', requirements: ['id' => '\d+'])]
	public function setNotes(int $id, string $content = ''): DataResponse {
		return $this->handle(function (IUser $user) use ($id, $content) {
			$this->library->setNotes($user, $id, $content);
			return ['content' => $content];
		});
	}

	/**
	 * Get the highlights of a book
	 *
	 * The highlights are stored in a highlights.md next to the book, e.g. an
	 * export of the reading app.
	 *
	 * @param int $id Id of the book, the file id of its folder
	 * @return DataResponse<Http::STATUS_OK, array{content: string}, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The highlights, empty if there are none
	 * 400: Invalid input
	 * 403: Not allowed to read the book
	 * 404: Book not found
	 * 423: A file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/books/{id}/highlights', requirements: ['id' => '\d+'])]
	public function getHighlights(int $id): DataResponse {
		return $this->handle(fn (IUser $user) => ['content' => $this->library->getHighlights($user, $id)]);
	}

	/**
	 * Save the highlights of a book
	 *
	 * highlights.md is only created if the content is not empty.
	 *
	 * @param int $id Id of the book, the file id of its folder
	 * @param string $content The highlights in Markdown
	 * @return DataResponse<Http::STATUS_OK, array{content: string}, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The highlights were saved
	 * 400: Invalid input
	 * 403: Not allowed to change the book
	 * 404: Book not found
	 * 423: A file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/books/{id}/highlights', requirements: ['id' => '\d+'])]
	public function setHighlights(int $id, string $content = ''): DataResponse {
		return $this->handle(function (IUser $user) use ($id, $content) {
			$this->library->setHighlights($user, $id, $content);
			return ['content' => $content];
		});
	}

	/**
	 * Change the order of the "Up next" list
	 *
	 * @param list<int> $ids Ids of the books in the new order, books of the list which are missing are appended
	 * @return DataResponse<Http::STATUS_OK, list<empty>, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The order was saved
	 * 400: Invalid input
	 * 403: Not allowed to change the files
	 * 404: Book or shelf not found
	 * 423: A file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/upnext')]
	public function reorderUpNext(array $ids = []): DataResponse {
		return $this->handle(function (IUser $user) use ($ids) {
			$this->library->reorderUpNext($user, array_map('intval', $ids));
			return [];
		});
	}

	/**
	 * Create a shelf
	 *
	 * @param string $name Name of the shelf, a folder with this name is created in the library
	 * @return DataResponse<Http::STATUS_CREATED, list<empty>, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 201: The shelf was created
	 * 400: Invalid name or a shelf or book with this name exists already
	 * 403: Not allowed to write to the library folder
	 * 404: Not used for shelves which are created
	 * 423: A file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/shelves')]
	public function createShelf(string $name): DataResponse {
		return $this->handle(function (IUser $user) use ($name) {
			$this->library->createShelf($user, $name);
			return [];
		}, Http::STATUS_CREATED);
	}

	/**
	 * Rename a shelf
	 *
	 * @param string $name Current name of the shelf
	 * @param string $newName New name of the shelf
	 * @return DataResponse<Http::STATUS_OK, list<empty>, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The shelf was renamed
	 * 400: Invalid name or a shelf or book with this name exists already
	 * 403: Not allowed to rename the folder
	 * 404: Shelf not found
	 * 423: A file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/shelves')]
	public function renameShelf(string $name, string $newName): DataResponse {
		return $this->handle(function (IUser $user) use ($name, $newName) {
			$this->library->renameShelf($user, $name, $newName);
			return [];
		});
	}

	/**
	 * Delete an empty shelf
	 *
	 * @param string $name Name of the shelf
	 * @return DataResponse<Http::STATUS_OK, list<empty>, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The shelf was deleted
	 * 400: The shelf is not empty
	 * 403: Not allowed to delete the folder
	 * 404: Shelf not found
	 * 423: A file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/shelves')]
	public function deleteShelf(string $name): DataResponse {
		return $this->handle(function (IUser $user) use ($name) {
			$this->library->deleteShelf($user, $name);
			return [];
		});
	}

	/**
	 * Change the library folder
	 *
	 * @param string $libraryPath Folder relative to the user's home, created if it doesn't exist
	 * @return DataResponse<Http::STATUS_OK, array{libraryPath: string}, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The library folder was changed
	 * 400: The path is the home folder or not a folder
	 * 403: Not allowed to create the folder
	 * 404: Book or shelf not found
	 * 423: A file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/settings')]
	public function setSettings(string $libraryPath): DataResponse {
		return $this->handle(function (IUser $user) use ($libraryPath) {
			$this->library->setLibraryPath($user, $libraryPath);
			return ['libraryPath' => $this->library->getLibraryPath($user)];
		});
	}

	/**
	 * Run the callback for the logged in user and turn exceptions into
	 * error responses with a message that can be shown to the user
	 *
	 * @template T of array
	 * @template S of Http::STATUS_*
	 * @param callable(IUser): T $callback
	 * @param S $status status of a successful response
	 * @return DataResponse<S, T, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 */
	private function handle(callable $callback, int $status = Http::STATUS_OK): DataResponse {
		try {
			// all endpoints require a logged in user, so this can't happen
			$user = $this->userSession->getUser() ?? throw new \LogicException('No user is logged in');
			return new DataResponse($callback($user), $status);
		} catch (DuplicateBookException $e) {
			// only uploads answer with the book in the library
			throw $e;
		} catch (LibraryException $e) {
			return new DataResponse(['message' => $e->getMessage()], $e->getStatus());
		} catch (LockedException) {
			return new DataResponse(['message' => $this->l10n->t('The file is currently in use, please try again')], Http::STATUS_LOCKED);
		} catch (NotPermittedException) {
			return new DataResponse(['message' => $this->l10n->t('You do not have permission to change this')], Http::STATUS_FORBIDDEN);
		} catch (\Throwable $e) {
			$this->logger->error('Book library request failed: ' . $e->getMessage(), ['exception' => $e]);
			return new DataResponse(['message' => $this->l10n->t('Something went wrong')], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}
}
