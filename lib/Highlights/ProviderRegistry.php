<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Highlights;

use OCA\BookLibrary\Highlights\PocketBook\PocketBookProvider;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The highlight services: the ones of the Book library and the ones other
 * apps register with RegisterHighlightProvidersEvent
 */
class ProviderRegistry {
	/** @var list<class-string<IHighlightProvider>> */
	private const BUILT_IN = [PocketBookProvider::class];

	/** @var ?array<string, IHighlightProvider> */
	private ?array $providers = null;

	public function __construct(
		private ContainerInterface $container,
		private IEventDispatcher $eventDispatcher,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @return array<string, IHighlightProvider> by id
	 */
	public function getProviders(): array {
		if ($this->providers !== null) {
			return $this->providers;
		}
		$event = new RegisterHighlightProvidersEvent();
		$this->eventDispatcher->dispatchTyped($event);
		$this->providers = [];
		foreach ([...self::BUILT_IN, ...$event->getProviders()] as $class) {
			try {
				$provider = $this->container->get($class);
			} catch (\Throwable $e) {
				$this->logger->error('Could not load the highlight service ' . $class, ['exception' => $e]);
				continue;
			}
			if (!$provider instanceof IHighlightProvider) {
				$this->logger->error($class . ' is no highlight service, it does not implement IHighlightProvider');
				continue;
			}
			$id = $provider->getId();
			if (preg_match('/^[a-z0-9_-]{1,32}$/', $id) !== 1 || isset($this->providers[$id])) {
				$this->logger->error('The highlight service ' . $class . ' has an invalid or duplicate id: ' . $id);
				continue;
			}
			$this->providers[$id] = $provider;
		}
		return $this->providers;
	}

	public function getProvider(string $id): ?IHighlightProvider {
		return $this->getProviders()[$id] ?? null;
	}
}
