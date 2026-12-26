<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Lookup;

use OCA\BookLibrary\AppInfo\Application;
use OCA\BookLibrary\Service\Isbn;
use OCA\BookLibrary\Service\LibraryException;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IConfig;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Searches online catalogs for the details of a book. Off by default: the
 * catalogs see the searched titles and ISBNs (not who searches), so an
 * admin has to turn it on.
 */
class LookupService {
	public const CONFIG_ENABLED = 'online_lookup';
	public const CONFIG_GOOGLE_KEY = 'google_books_api_key';
	private const MAX_RESULTS = 15;
	private const MAX_QUERY_LENGTH = 200;
	private const CACHE_TTL = 24 * 3600;
	private const MAX_COVER_SIZE = 5 * 1024 * 1024;
	private const MIN_COVER_SIZE = 50;

	private ICache $cache;

	public function __construct(
		private IAppConfig $appConfig,
		private IConfig $config,
		private HttpFetcher $http,
		ICacheFactory $cacheFactory,
		private IL10N $l10n,
		private LoggerInterface $logger,
	) {
		$this->cache = $cacheFactory->createDistributed(Application::APP_ID . '-lookup');
	}

	public function isEnabled(): bool {
		return $this->appConfig->getValueBool(Application::APP_ID, self::CONFIG_ENABLED)
			&& $this->config->getSystemValueBool('has_internet_connection', true);
	}

	public function hasGoogleKey(): bool {
		return $this->appConfig->getValueString(Application::APP_ID, self::CONFIG_GOOGLE_KEY) !== '';
	}

	/**
	 * @param string|null $googleKey null keeps the key, an empty string removes it
	 */
	public function configure(bool $enabled, ?string $googleKey): void {
		$this->appConfig->setValueBool(Application::APP_ID, self::CONFIG_ENABLED, $enabled);
		if ($googleKey !== null) {
			$googleKey = trim($googleKey);
			if ($googleKey !== '' && preg_match('/^[A-Za-z0-9_-]{20,100}$/', $googleKey) !== 1) {
				throw new LibraryException($this->l10n->t('This does not look like a Google API key'));
			}
			$this->appConfig->setValueString(Application::APP_ID, self::CONFIG_GOOGLE_KEY, $googleKey, false, true);
		}
	}

	/**
	 * @return array<string, LookupSource> by id
	 */
	public function sources(): array {
		$sources = [new OpenLibrary($this->http), new Dnb($this->http)];
		$googleKey = $this->appConfig->getValueString(Application::APP_ID, self::CONFIG_GOOGLE_KEY);
		if ($googleKey !== '') {
			array_unshift($sources, new GoogleBooks($this->http, $googleKey));
		}
		$byId = [];
		foreach ($sources as $source) {
			$byId[$source->id()] = $source;
		}
		return $byId;
	}

	/**
	 * Search all catalogs. A catalog which fails is skipped. The results
	 * are mixed, so every catalog shows up near the top, and books found
	 * in several catalogs (same ISBN) are shown once, completed with what
	 * the others know.
	 *
	 * @return list<BookCandidate>
	 * @throws LibraryException if the search is turned off or the query is invalid
	 */
	public function search(string $query): array {
		if (!$this->isEnabled()) {
			throw new LibraryException($this->l10n->t('The online search is turned off'), 403);
		}
		$query = trim(preg_replace('/\s+/u', ' ', $query) ?? '');
		if ($query === '') {
			return [];
		}
		if (mb_strlen($query) > self::MAX_QUERY_LENGTH) {
			throw new LibraryException($this->l10n->t('The search is too long'));
		}
		$isbn = Isbn::normalize($query);

		$lists = [];
		foreach ($this->sources() as $source) {
			$lists[] = $this->searchSource($source, $query, $isbn);
		}
		return $this->merge($lists);
	}

	/**
	 * @return list<BookCandidate>
	 */
	private function searchSource(LookupSource $source, string $query, ?string $isbn): array {
		$key = $source->id() . '-' . md5(mb_strtolower($query));
		$cached = $this->cache->get($key);
		if (is_string($cached)) {
			$candidates = @unserialize($cached, ['allowed_classes' => [BookCandidate::class]]);
			if (is_array($candidates)) {
				/** @var list<BookCandidate> $candidates */
				return $candidates;
			}
		}
		try {
			$candidates = $source->search($query, $isbn);
		} catch (\Throwable $e) {
			$this->logger->info('Searching ' . $source->name() . ' failed: ' . $e->getMessage(), ['exception' => $e]);
			return [];
		}
		$this->cache->set($key, serialize($candidates), self::CACHE_TTL);
		return $candidates;
	}

	/**
	 * @param list<list<BookCandidate>> $lists
	 * @return list<BookCandidate>
	 */
	public function merge(array $lists): array {
		$merged = [];
		$byIsbn = [];
		for ($i = 0; $lists !== [] && count($merged) < self::MAX_RESULTS; $i++) {
			$found = false;
			foreach ($lists as $list) {
				$candidate = $list[$i] ?? null;
				if ($candidate === null) {
					continue;
				}
				$found = true;
				if ($candidate->isbn !== null && isset($byIsbn[$candidate->isbn])) {
					$index = $byIsbn[$candidate->isbn];
					$merged[$index] = $merged[$index]->completedBy($candidate);
					continue;
				}
				if ($candidate->isbn !== null) {
					$byIsbn[$candidate->isbn] = count($merged);
				}
				$merged[] = $candidate;
			}
			if (!$found) {
				break;
			}
		}
		return array_slice($merged, 0, self::MAX_RESULTS);
	}

	/**
	 * Download a cover found by search()
	 *
	 * @param string $reference e.g. "dnb:9783596164530"
	 * @return array{data: string, mimeType: string}|null null if there is no usable image
	 * @throws LibraryException if the search is turned off or the reference is invalid
	 */
	public function fetchCover(string $reference): ?array {
		if (!$this->isEnabled()) {
			throw new LibraryException($this->l10n->t('The online search is turned off'), 403);
		}
		[$sourceId, $sourceReference] = array_pad(explode(':', $reference, 2), 2, '');
		$source = $this->sources()[$sourceId] ?? null;
		$url = $source?->coverUrl($sourceReference);
		if ($url === null) {
			throw new LibraryException($this->l10n->t('Cover not found'), 404);
		}
		try {
			$data = $this->http->text($url);
		} catch (\Throwable $e) {
			$this->logger->info('Downloading a cover from ' . $source?->name() . ' failed: ' . $e->getMessage(), ['exception' => $e]);
			return null;
		}
		if (strlen($data) > self::MAX_COVER_SIZE) {
			return null;
		}
		$size = @getimagesizefromstring($data);
		// catalogs return tiny placeholder images for books without cover
		if ($size === false || $size[0] < self::MIN_COVER_SIZE || $size[1] < self::MIN_COVER_SIZE
			|| !in_array($size['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
			return null;
		}
		return ['data' => $data, 'mimeType' => $size['mime']];
	}
}
