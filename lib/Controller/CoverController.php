<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Controller;

use OCA\BookLibrary\AppInfo\Application;
use OCA\BookLibrary\Lookup\LookupService;
use OCA\BookLibrary\Service\CoverService;
use OCA\BookLibrary\Service\LibraryException;
use OCA\BookLibrary\Service\LibraryService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\FileDisplayResponse;
use OCP\Files\NotFoundException;
use OCP\IRequest;
use OCP\IUserSession;

class CoverController extends Controller {
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private LibraryService $library,
		private CoverService $covers,
		private LookupService $lookup,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Cover image of a book, the "v" parameter is only used for cache busting.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[OpenAPI(OpenAPI::SCOPE_IGNORE)]
	#[FrontpageRoute(verb: 'GET', url: '/cover/{id}', requirements: ['id' => '\d+'])]
	public function get(int $id): FileDisplayResponse|DataResponse {
		$user = $this->userSession->getUser();
		if ($user === null || !$this->library->hasBook($user, $id)) {
			return new DataResponse([], Http::STATUS_NOT_FOUND);
		}
		try {
			$cover = $this->covers->get($id);
		} catch (NotFoundException) {
			return new DataResponse([], Http::STATUS_NOT_FOUND);
		}
		// covers are stored without extension, so detect the type from the content
		$mimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($cover->getContent()) ?: 'application/octet-stream';
		if (!str_starts_with($mimeType, 'image/')) {
			return new DataResponse([], Http::STATUS_NOT_FOUND);
		}
		$response = new FileDisplayResponse($cover, Http::STATUS_OK, ['Content-Type' => $mimeType]);
		$response->cacheFor(7 * 24 * 3600, false, true);
		return $response;
	}

	/**
	 * Cover of a book found by the online search, downloaded by the server
	 * so the browser doesn't contact the catalogs
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UserRateLimit(limit: 120, period: 60)]
	#[OpenAPI(OpenAPI::SCOPE_IGNORE)]
	#[FrontpageRoute(verb: 'GET', url: '/lookup/cover/{reference}', requirements: ['reference' => '[a-z]+:[A-Za-z0-9_-]+'])]
	public function lookupCover(string $reference): DataDisplayResponse|DataResponse {
		try {
			$cover = $this->lookup->fetchCover($reference);
		} catch (LibraryException $e) {
			return new DataResponse([], $e->getStatus());
		}
		if ($cover === null) {
			return new DataResponse([], Http::STATUS_NOT_FOUND);
		}
		$response = new DataDisplayResponse($cover['data'], Http::STATUS_OK, ['Content-Type' => $cover['mimeType']]);
		$response->cacheFor(24 * 3600, false, true);
		return $response;
	}
}
