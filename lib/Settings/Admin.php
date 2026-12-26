<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Settings;

use OCA\BookLibrary\AppInfo\Application;
use OCA\BookLibrary\Lookup\LookupService;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IL10N;
use OCP\Settings\IDelegatedSettings;
use OCP\Util;

/**
 * Admin settings of the app: the online search. Can be delegated to other
 * groups like Nextcloud's own admin settings.
 */
class Admin implements IDelegatedSettings {
	public function __construct(
		private LookupService $lookup,
		private IInitialState $initialState,
		private IL10N $l10n,
	) {
	}

	#[\Override]
	public function getForm(): TemplateResponse {
		$this->initialState->provideInitialState('admin-lookup', [
			'enabled' => $this->lookup->isEnabled(),
			'googleBooks' => $this->lookup->hasGoogleKey(),
		]);
		Util::addScript(Application::APP_ID, Application::APP_ID . '-admin');
		Util::addStyle(Application::APP_ID, Application::APP_ID . '-admin');
		return new TemplateResponse(Application::APP_ID, 'admin', [], TemplateResponse::RENDER_AS_BLANK);
	}

	#[\Override]
	public function getSection(): string {
		return Application::APP_ID;
	}

	#[\Override]
	public function getPriority(): int {
		return 10;
	}

	#[\Override]
	public function getName(): ?string {
		return $this->l10n->t('Online search');
	}

	#[\Override]
	public function getAuthorizedAppConfig(): array {
		return [Application::APP_ID => ['/^' . LookupService::CONFIG_ENABLED . '$/', '/^' . LookupService::CONFIG_GOOGLE_KEY . '$/']];
	}
}
