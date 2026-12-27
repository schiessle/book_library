<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Highlights;

use OCP\EventDispatcher\Event;

/**
 * Dispatched when the Book library needs the highlight services. Listen to
 * it in your app to add a service:
 *
 *   $context->registerEventListener(RegisterHighlightProvidersEvent::class, MyListener::class);
 *
 *   public function handle(Event $event): void {
 *       if ($event instanceof RegisterHighlightProvidersEvent) {
 *           $event->register(MyProvider::class);
 *       }
 *   }
 *
 * @since 1.1.0
 */
class RegisterHighlightProvidersEvent extends Event {
	/** @var list<class-string<IHighlightProvider>> */
	private array $providers = [];

	/**
	 * @param class-string<IHighlightProvider> $class created by the dependency injection container
	 */
	public function register(string $class): void {
		$this->providers[] = $class;
	}

	/**
	 * @return list<class-string<IHighlightProvider>>
	 */
	public function getProviders(): array {
		return $this->providers;
	}
}
