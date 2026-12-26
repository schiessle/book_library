<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * The tests extend PHPUnit's TestCase on purpose, not the server's
 * \Test\TestCase: that one deletes everything in the data directory after
 * each test class, which is only acceptable on a throwaway instance.
 */

use OCA\EbookLibrary\AppInfo\Application;
use OCP\App\IAppManager;
use OCP\Server;

// the app is expected in a folder next to the server's apps folder, e.g. apps-extra or dev_apps
require_once __DIR__ . '/../../../tests/bootstrap.php';
require_once __DIR__ . '/../vendor/autoload.php';

Server::get(IAppManager::class)->loadApp(Application::APP_ID);
OC_Hook::clear();
