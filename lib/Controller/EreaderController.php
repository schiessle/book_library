<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Controller;

use OCA\BookLibrary\AppInfo\Application;
use OCA\BookLibrary\Ereader\EreaderService;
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
 * Send books to the user's e-readers by email, e.g. to a Kindle or a
 * PocketBook
 *
 * @psalm-import-type BookLibraryError from ResponseDefinitions
 * @psalm-import-type BookLibraryEreader from ResponseDefinitions
 * @psalm-import-type BookLibraryEreaderSettings from ResponseDefinitions
 */
class EreaderController extends OCSController {
	public function __construct(
		IRequest $request,
		private EreaderService $ereaders,
		private IUserSession $userSession,
		private IL10N $l10n,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Get the user's e-readers and who the books can be sent from
	 *
	 * @return DataResponse<Http::STATUS_OK, BookLibraryEreaderSettings, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The e-readers and the sender address
	 * 400: Not used
	 * 404: Not used
	 * 423: Not used
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/ereaders')]
	public function getEreaders(): DataResponse {
		return $this->handle(fn (IUser $user) => $this->ereaders->getSettings($user));
	}

	/**
	 * Replace the user's e-readers
	 *
	 * @param list<array{id?: string, name: string, email: string, sender?: string}> $ereaders All e-readers; entries with the id of an existing one change it, entries without id are added. The sender is the id of one of the senders, empty for the mail settings of Nextcloud
	 * @return DataResponse<Http::STATUS_OK, BookLibraryEreaderSettings, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The e-readers were saved
	 * 400: A name or email address is invalid, or there are too many
	 * 404: Not used
	 * 423: Not used
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/ereaders')]
	public function setEreaders(array $ereaders = []): DataResponse {
		return $this->handle(function (IUser $user) use ($ereaders) {
			$this->ereaders->setEreaders($user, $ereaders);
			return $this->ereaders->getSettings($user);
		});
	}

	/**
	 * Send the EPUB file of a book to an e-reader
	 *
	 * The file is sent by email with the mail settings of Nextcloud. The
	 * e-reader only accepts it if the sender address is approved there.
	 *
	 * @param int $id Id of the book, the file id of its folder
	 * @param string $ereader Id of the e-reader
	 * @return DataResponse<Http::STATUS_OK, array{ereader: BookLibraryEreader}, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The mail was sent
	 * 400: The book has no EPUB file, it is too large, or the mail could not be sent
	 * 404: Book or e-reader not found
	 * 423: The EPUB file is locked, try again later
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 20, period: 3600)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/books/{id}/send', requirements: ['id' => '\d+'])]
	public function send(int $id, string $ereader): DataResponse {
		return $this->handle(fn (IUser $user) => ['ereader' => $this->ereaders->send($user, $id, $ereader)]);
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
		} catch (LockedException) {
			return new DataResponse(['message' => $this->l10n->t('The file is currently in use, please try again')], Http::STATUS_LOCKED);
		} catch (NotPermittedException) {
			return new DataResponse(['message' => $this->l10n->t('You do not have permission to change this')], Http::STATUS_BAD_REQUEST);
		} catch (\Throwable $e) {
			$this->logger->error('Sending to an e-reader failed: ' . $e->getMessage(), ['exception' => $e]);
			return new DataResponse(['message' => $this->l10n->t('Something went wrong')], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}
}
