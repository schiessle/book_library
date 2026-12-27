<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Controller;

use OCA\BookLibrary\AppInfo\Application;
use OCA\BookLibrary\Highlights\HighlightProviderException;
use OCA\BookLibrary\Highlights\HighlightSyncService;
use OCA\BookLibrary\ResponseDefinitions;
use OCA\BookLibrary\Service\LibraryException;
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
 * Import the highlights made on an e-reader, e.g. a PocketBook, into the
 * highlights.md of a book
 *
 * @psalm-import-type BookLibraryError from ResponseDefinitions
 * @psalm-import-type BookLibraryHighlightProvider from ResponseDefinitions
 * @psalm-import-type BookLibraryHighlightSync from ResponseDefinitions
 */
class HighlightSyncController extends OCSController {
	public function __construct(
		IRequest $request,
		private HighlightSyncService $sync,
		private IUserSession $userSession,
		private IL10N $l10n,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Get the highlight services and the accounts connected to them
	 *
	 * @return DataResponse<Http::STATUS_OK, array{providers: list<BookLibraryHighlightProvider>}, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The services
	 * 400: Not used
	 * 404: Not used
	 * 423: Not used
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/highlight-sync')]
	public function getProviders(): DataResponse {
		return $this->handle(fn (IUser $user) => ['providers' => $this->sync->getProviders($user)]);
	}

	/**
	 * Connect an account of a highlight service
	 *
	 * @param string $provider Id of the service
	 * @param array<string, string> $values The values of the service's fields, e.g. email and password
	 * @return DataResponse<Http::STATUS_OK, BookLibraryHighlightProvider, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The account was connected
	 * 400: The account could not be connected, e.g. a wrong password
	 * 404: Unknown service
	 * 423: Not used
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 300)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/highlight-sync/{provider}', requirements: ['provider' => '[a-z0-9_-]+'])]
	public function connect(string $provider, array $values = []): DataResponse {
		return $this->handle(fn (IUser $user) => $this->sync->connect($user, $provider, $values));
	}

	/**
	 * Disconnect the account of a highlight service
	 *
	 * The links between the books and the books in the service are removed
	 * as well.
	 *
	 * @param string $provider Id of the service
	 * @return DataResponse<Http::STATUS_OK, BookLibraryHighlightProvider, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The account was disconnected
	 * 400: Not used
	 * 404: Unknown service
	 * 423: Not used
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/highlight-sync/{provider}', requirements: ['provider' => '[a-z0-9_-]+'])]
	public function disconnect(string $provider): DataResponse {
		return $this->handle(fn (IUser $user) => $this->sync->disconnect($user, $provider));
	}

	/**
	 * Import the new highlights of a book from a highlight service
	 *
	 * The first time, the book is searched in the service. If it is not
	 * clear which one it is, nothing is imported and the books of the
	 * service are returned to choose from; call again with the chosen
	 * remoteId.
	 *
	 * @param int $id Id of the book, the file id of its folder
	 * @param string $provider Id of the service
	 * @param ?string $remoteId Id of the book in the service, to link it
	 * @return DataResponse<Http::STATUS_OK, BookLibraryHighlightSync, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The highlights were imported, or the book has to be chosen
	 * 400: The service failed or no account is connected
	 * 404: Book or service not found
	 * 423: highlights.md is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 300)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/books/{id}/highlights/sync', requirements: ['id' => '\d+'])]
	public function sync(int $id, string $provider, ?string $remoteId = null): DataResponse {
		return $this->handle(fn (IUser $user) => $this->sync->sync($user, $id, $provider, $remoteId === '' ? null : $remoteId));
	}

	/**
	 * @template T of array
	 * @param callable(IUser): T $callback
	 * @return DataResponse<Http::STATUS_OK, T, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 */
	private function handle(callable $callback): DataResponse {
		try {
			$user = $this->userSession->getUser() ?? throw new \LogicException('No user is logged in');
			return new DataResponse($callback($user));
		} catch (LibraryException $e) {
			return new DataResponse(['message' => $e->getMessage()], $e->getStatus() === Http::STATUS_NOT_FOUND ? Http::STATUS_NOT_FOUND : Http::STATUS_BAD_REQUEST);
		} catch (HighlightProviderException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (LockedException) {
			return new DataResponse(['message' => $this->l10n->t('The file is currently in use, please try again')], Http::STATUS_LOCKED);
		} catch (NotPermittedException) {
			return new DataResponse(['message' => $this->l10n->t('You do not have permission to change this')], Http::STATUS_BAD_REQUEST);
		} catch (\Throwable $e) {
			$this->logger->error('Highlight sync failed: ' . $e->getMessage(), ['exception' => $e]);
			return new DataResponse(['message' => $this->l10n->t('Something went wrong')], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}
}
