<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Controller;

use OCA\BookLibrary\AppInfo\Application;
use OCA\BookLibrary\Ereader\EreaderService;
use OCA\BookLibrary\Highlights\HighlightSyncService;
use OCA\BookLibrary\Lookup\LookupService;
use OCA\BookLibrary\Service\LibraryService;
use OCA\Text\Event\LoadEditor;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Util;

class PageController extends Controller {
	public function __construct(
		IRequest $request,
		private IInitialState $initialState,
		private LookupService $lookup,
		private IEventDispatcher $eventDispatcher,
		private HighlightSyncService $highlightSync,
		private IUserSession $userSession,
		private EreaderService $ereaders,
		private LibraryService $library,
		private IURLGenerator $urlGenerator,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[OpenAPI(OpenAPI::SCOPE_IGNORE)]
	#[FrontpageRoute(verb: 'GET', url: '/')]
	public function index(): TemplateResponse {
		Util::addScript(Application::APP_ID, Application::APP_ID . '-main');
		Util::addStyle(Application::APP_ID, Application::APP_ID . '-main');
		// the editor of the Text app for notes and highlights, if it is enabled
		$textEditor = class_exists(LoadEditor::class);
		if ($textEditor) {
			$this->eventDispatcher->dispatchTyped(new LoadEditor());
		}
		// its script can run after the app's, the app waits for it
		$this->initialState->provideInitialState('textEditor', $textEditor);
		$this->initialState->provideInitialState('lookup', [
			'enabled' => $this->lookup->isEnabled(),
			'sources' => array_values(array_map(fn ($source) => $source->name(), $this->lookup->sources())),
		]);
		$user = $this->userSession->getUser();
		$this->initialState->provideInitialState('highlightProviders', $user === null ? [] : $this->highlightSync->getProviders($user));
		$this->initialState->provideInitialState('ereaders', $user === null ? ['ereaders' => [], 'sender' => ''] : $this->ereaders->getSettings($user));
		return new TemplateResponse(Application::APP_ID, 'main');
	}

	/**
	 * "Show in Books" in the Files app: open the book a file or folder of the
	 * library belongs to, or the shelf it is on
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[OpenAPI(OpenAPI::SCOPE_IGNORE)]
	#[FrontpageRoute(verb: 'GET', url: '/open/{fileId}', requirements: ['fileId' => '\d+'])]
	public function open(int $fileId): RedirectResponse {
		$user = $this->userSession->getUser();
		$place = $user === null ? [] : $this->library->locate($user, $fileId);
		if (isset($place['shelf'])) {
			$fragment = '/shelf/' . rawurlencode($place['shelf']);
		} else {
			$fragment = isset($place['book']) ? '/unshelved' : '/';
		}
		if (isset($place['book'])) {
			$fragment .= '?book=' . $place['book'];
		}
		return new RedirectResponse($this->urlGenerator->linkToRoute(Application::APP_ID . '.page.index') . '#' . $fragment);
	}
}
