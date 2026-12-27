<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Listener;

use OCA\BookLibrary\AppInfo\Application;
use OCA\BookLibrary\Service\LibraryService;
use OCA\Files\Event\LoadAdditionalScriptsEvent;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use OCP\Util;

/**
 * Adds "Show in Books" to the actions of the files and folders in the
 * library in the Files app. The script only compares paths with the
 * library path, so this only reads the user's setting and doesn't touch
 * the file system: it runs on every page of the Files app.
 *
 * @template-implements IEventListener<LoadAdditionalScriptsEvent>
 */
class LoadFilesScriptsListener implements IEventListener {
	public function __construct(
		private IUserSession $userSession,
		private LibraryService $library,
		private IInitialState $initialState,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		$user = $this->userSession->getUser();
		if (!$event instanceof LoadAdditionalScriptsEvent || $user === null) {
			return;
		}
		$this->initialState->provideInitialState('libraryPath', $this->library->getLibraryPath($user));
		Util::addScript(Application::APP_ID, Application::APP_ID . '-files');
	}
}
