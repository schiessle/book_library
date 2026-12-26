<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Controller;

use OCA\BookLibrary\AppInfo\Application;
use OCA\BookLibrary\Lookup\BookCandidate;
use OCA\BookLibrary\Lookup\LookupService;
use OCA\BookLibrary\ResponseDefinitions;
use OCA\BookLibrary\Service\LibraryException;
use OCA\BookLibrary\Settings\Admin;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Search online catalogs for the details of a book, and the admin settings
 * of the search
 *
 * @psalm-import-type BookLibraryCandidate from ResponseDefinitions
 * @psalm-import-type BookLibraryError from ResponseDefinitions
 * @psalm-import-type BookLibraryLookupSettings from ResponseDefinitions
 */
class LookupController extends OCSController {
	public function __construct(
		IRequest $request,
		private LookupService $lookup,
		private IL10N $l10n,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Search the online catalogs
	 *
	 * Searches Open Library, the German National Library and, if an API key
	 * is configured, Google Books. Only works if an admin turned the online
	 * search on.
	 *
	 * @param string $query Title and author, or an ISBN
	 * @return DataResponse<Http::STATUS_OK, array{results: list<BookLibraryCandidate>}, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The books found, empty if none
	 * 400: The query is too long
	 * 403: The online search is turned off
	 * 500: Unexpected error
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/lookup')]
	public function search(string $query = ''): DataResponse {
		return $this->handle(fn () => [
			'results' => array_map(fn (BookCandidate $candidate) => $candidate->toArray(), $this->lookup->search($query)),
		]);
	}

	/**
	 * Get the settings of the online search
	 *
	 * @return DataResponse<Http::STATUS_OK, BookLibraryLookupSettings, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The settings, the Google API key is not returned
	 * 400: Not used
	 * 403: Only admins (and groups they delegated the setting to) can see the settings
	 * 500: Unexpected error
	 */
	#[AuthorizedAdminSetting(settings: Admin::class)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/settings/lookup')]
	public function getSettings(): DataResponse {
		return $this->handle(fn () => $this->settings());
	}

	/**
	 * Change the settings of the online search
	 *
	 * @param bool $enabled Whether users can search the online catalogs
	 * @param ?string $googleBooksKey API key for Google Books, empty to remove it, null to keep it
	 * @return DataResponse<Http::STATUS_OK, BookLibraryLookupSettings, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 *
	 * 200: The settings were changed
	 * 400: The API key is invalid
	 * 403: Only admins (and groups they delegated the setting to) can change the settings
	 * 500: Unexpected error
	 */
	#[AuthorizedAdminSetting(settings: Admin::class)]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/settings/lookup')]
	public function setSettings(bool $enabled, ?string $googleBooksKey = null): DataResponse {
		return $this->handle(function () use ($enabled, $googleBooksKey) {
			$this->lookup->configure($enabled, $googleBooksKey);
			return $this->settings();
		});
	}

	/**
	 * @return BookLibraryLookupSettings
	 */
	private function settings(): array {
		return [
			'enabled' => $this->lookup->isEnabled(),
			'googleBooks' => $this->lookup->hasGoogleKey(),
			'sources' => array_map(fn ($source) => $source->name(), $this->lookup->sources()),
		];
	}

	/**
	 * @template T of array
	 * @param callable(): T $callback
	 * @return DataResponse<Http::STATUS_OK, T, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_INTERNAL_SERVER_ERROR, BookLibraryError, array{}>
	 */
	private function handle(callable $callback): DataResponse {
		try {
			return new DataResponse($callback());
		} catch (LibraryException $e) {
			$status = $e->getStatus() === Http::STATUS_FORBIDDEN ? Http::STATUS_FORBIDDEN : Http::STATUS_BAD_REQUEST;
			return new DataResponse(['message' => $e->getMessage()], $status);
		} catch (\Throwable $e) {
			$this->logger->error('Online search failed: ' . $e->getMessage(), ['exception' => $e]);
			return new DataResponse(['message' => $this->l10n->t('Something went wrong')], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}
}
