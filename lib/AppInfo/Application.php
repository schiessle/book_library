<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\AppInfo;

use OCA\BookLibrary\Dashboard\RecentlyFinishedWidget;
use OCA\BookLibrary\Dashboard\UpNextWidget;
use OCA\BookLibrary\Listener\BookFolderMovedListener;
use OCA\BookLibrary\Listener\BookShareListener;
use OCA\BookLibrary\Listener\LoadFilesScriptsListener;
use OCA\BookLibrary\Listener\SharedBookDeletedListener;
use OCA\BookLibrary\Listener\UserDeletedListener;
use OCA\BookLibrary\Notification\Notifier;
use OCA\BookLibrary\Search\LibrarySearchProvider;
use OCA\Files\Event\LoadAdditionalScriptsEvent;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Files\Events\Node\BeforeNodeDeletedEvent;
use OCP\Files\Events\Node\NodeDeletedEvent;
use OCP\Files\Events\Node\NodeRenamedEvent;
use OCP\Share\Events\ShareAcceptedEvent;
use OCP\Share\Events\ShareDeletedEvent;
use OCP\Share\Events\ShareDeletedFromSelfEvent;
use OCP\User\Events\UserDeletedEvent;

class Application extends App implements IBootstrap {
	public const APP_ID = 'book_library';

	public function __construct(array $urlParams = []) {
		parent::__construct(self::APP_ID, $urlParams);
	}

	#[\Override]
	public function register(IRegistrationContext $context): void {
		$context->registerEventListener(UserDeletedEvent::class, UserDeletedListener::class);
		$context->registerEventListener(LoadAdditionalScriptsEvent::class, LoadFilesScriptsListener::class);
		$context->registerEventListener(NodeRenamedEvent::class, BookFolderMovedListener::class);
		$context->registerEventListener(ShareAcceptedEvent::class, BookShareListener::class);
		$context->registerEventListener(ShareDeletedEvent::class, BookShareListener::class);
		$context->registerEventListener(ShareDeletedFromSelfEvent::class, BookShareListener::class);
		$context->registerEventListener(BeforeNodeDeletedEvent::class, SharedBookDeletedListener::class);
		$context->registerEventListener(NodeDeletedEvent::class, SharedBookDeletedListener::class);
		$context->registerEventListener(SharedBookDeletedListener::RESTORED_EVENT, SharedBookDeletedListener::class);
		$context->registerNotifierService(Notifier::class);
		$context->registerSearchProvider(LibrarySearchProvider::class);
		$context->registerDashboardWidget(UpNextWidget::class);
		$context->registerDashboardWidget(RecentlyFinishedWidget::class);
	}

	#[\Override]
	public function boot(IBootContext $context): void {
	}
}
