<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\EbookLibrary\Controller;

use OCA\EbookLibrary\AppInfo\Application;
use OCA\EbookLibrary\Service\CoverService;
use OCA\EbookLibrary\Service\LibraryService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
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
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Cover image of a book, the "v" parameter is only used for cache busting.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[OpenAPI(OpenAPI::SCOPE_IGNORE)]
	#[FrontpageRoute(verb: 'GET', url: '/cover/{fileId}', requirements: ['fileId' => '\d+'])]
	public function get(int $fileId): FileDisplayResponse|DataResponse {
		$user = $this->userSession->getUser();
		if ($user === null || !$this->library->hasBook($user, $fileId)) {
			return new DataResponse([], Http::STATUS_NOT_FOUND);
		}
		try {
			$cover = $this->covers->get($fileId);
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
}
