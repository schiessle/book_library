<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Controller;

use OCA\BookLibrary\AppInfo\Application;
use OCA\BookLibrary\ResponseDefinitions;
use OCA\BookLibrary\Service\LibraryException;
use OCA\BookLibrary\Service\ShareService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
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
 * Share books with other users
 *
 * @psalm-import-type BookLibraryError from ResponseDefinitions
 * @psalm-import-type BookLibraryBookShare from ResponseDefinitions
 */
class ShareController extends OCSController {
	public function __construct(
		IRequest $request,
		private ShareService $shares,
		private IUserSession $userSession,
		private IL10N $l10n,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Get the users a book is shared with
	 *
	 * @param int $id Id of the book, the file id of its folder
	 * @return DataResponse<Http::STATUS_OK, array{shares: list<BookLibraryBookShare>}, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The users the book is shared with, empty for a book without EPUB file
	 * 400: Not used
	 * 404: Book not found
	 * 423: Not used
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/books/{id}/shares', requirements: ['id' => '\d+'])]
	public function getShares(int $id): DataResponse {
		return $this->handle(fn (IUser $user) => ['shares' => $this->shares->getShares($user, $id)]);
	}

	/**
	 * Share a book with a user
	 *
	 * The EPUB file of the book is shared read-only. When the user accepts
	 * the share, or right away if they don't have to accept shares, it
	 * becomes a book in their library.
	 *
	 * @param int $id Id of the book, the file id of its folder
	 * @param string $userId The user to share the book with
	 * @return DataResponse<Http::STATUS_CREATED, array{share: BookLibraryBookShare}, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 201: The book was shared
	 * 400: The book has no EPUB file, was shared with the user, or can't be shared with them
	 * 404: Book or user not found
	 * 423: The EPUB file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 3600)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/books/{id}/shares', requirements: ['id' => '\d+'])]
	public function share(int $id, string $userId): DataResponse {
		return $this->handle(fn (IUser $user) => ['share' => $this->shares->share($user, $id, $userId)], Http::STATUS_CREATED);
	}

	/**
	 * Stop sharing a book with a user
	 *
	 * The book stays in the user's library, without the EPUB file.
	 *
	 * @param int $id Id of the book, the file id of its folder
	 * @param string $shareId Id of the share
	 * @return DataResponse<Http::STATUS_OK, array{}, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The book is no longer shared with the user
	 * 400: Not used
	 * 404: Book or share not found
	 * 423: The EPUB file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/books/{id}/shares/{shareId}', requirements: ['id' => '\d+', 'shareId' => '\d+'])]
	public function unshare(int $id, string $shareId): DataResponse {
		return $this->handle(function (IUser $user) use ($id, $shareId) {
			$this->shares->unshare($user, $id, $shareId);
			return [];
		});
	}

	/**
	 * @template T of array
	 * @template S of Http::STATUS_*
	 * @param callable(IUser): T $callback
	 * @param S $status status of a successful response
	 * @return DataResponse<S, T, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 */
	private function handle(callable $callback, int $status = Http::STATUS_OK): DataResponse {
		try {
			$user = $this->userSession->getUser() ?? throw new \LogicException('No user is logged in');
			return new DataResponse($callback($user), $status);
		} catch (LibraryException $e) {
			return new DataResponse(['message' => $e->getMessage()], $e->getStatus() === Http::STATUS_NOT_FOUND ? Http::STATUS_NOT_FOUND : Http::STATUS_BAD_REQUEST);
		} catch (LockedException) {
			return new DataResponse(['message' => $this->l10n->t('The file is currently in use, please try again')], Http::STATUS_LOCKED);
		} catch (NotPermittedException) {
			return new DataResponse(['message' => $this->l10n->t('You are not allowed to share this book')], Http::STATUS_BAD_REQUEST);
		} catch (\Throwable $e) {
			$this->logger->error('Sharing a book failed: ' . $e->getMessage(), ['exception' => $e]);
			return new DataResponse(['message' => $this->l10n->t('Something went wrong')], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}
}
