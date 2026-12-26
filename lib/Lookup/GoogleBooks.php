<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Lookup;

use OCA\BookLibrary\Service\Isbn;

/**
 * Google Books, only used with an API key of the instance: requests without
 * key share a daily quota which is used up most of the time.
 */
class GoogleBooks implements LookupSource {
	private const LIMIT = 8;

	public function __construct(
		private HttpFetcher $http,
		private string $apiKey,
	) {
	}

	#[\Override]
	public function id(): string {
		return 'googlebooks';
	}

	#[\Override]
	public function name(): string {
		return 'Google Books';
	}

	#[\Override]
	public function search(string $query, ?string $isbn): array {
		$data = $this->http->json('https://www.googleapis.com/books/v1/volumes?' . http_build_query([
			'q' => $isbn !== null ? 'isbn:' . $isbn : $query,
			'maxResults' => self::LIMIT,
			'printType' => 'books',
			'key' => $this->apiKey,
		]));
		$result = [];
		foreach ($data['items'] ?? [] as $item) {
			$info = is_array($item) ? ($item['volumeInfo'] ?? null) : null;
			if (!is_array($info) || !is_string($info['title'] ?? null) || !is_string($item['id'] ?? null)) {
				continue;
			}
			$isbns = [];
			foreach ($info['industryIdentifiers'] ?? [] as $identifier) {
				if (is_array($identifier) && in_array($identifier['type'] ?? '', ['ISBN_13', 'ISBN_10'], true)) {
					$isbns[$identifier['type']] = Isbn::normalize((string)($identifier['identifier'] ?? ''));
				}
			}
			$description = is_string($info['description'] ?? null)
				? trim(html_entity_decode(strip_tags($info['description']), ENT_QUOTES | ENT_HTML5))
				: null;
			$result[] = new BookCandidate(
				$this->id(),
				$info['title'],
				array_values(array_filter($info['authors'] ?? [], 'is_string')),
				$isbns['ISBN_13'] ?? $isbns['ISBN_10'] ?? null,
				is_string($info['publisher'] ?? null) ? $info['publisher'] : null,
				is_string($info['publishedDate'] ?? null) ? $info['publishedDate'] : null,
				is_string($info['language'] ?? null) ? $info['language'] : null,
				$description !== '' ? $description : null,
				isset($info['imageLinks']) && $this->coverUrl($item['id']) !== null ? $this->id() . ':' . $item['id'] : null,
				'https://books.google.com/books?id=' . rawurlencode($item['id']),
			);
		}
		return $result;
	}

	#[\Override]
	public function coverUrl(string $reference): ?string {
		return preg_match('/^[A-Za-z0-9_-]{4,32}$/', $reference) === 1
			? 'https://books.google.com/books/content?id=' . $reference . '&printsec=frontcover&img=1&zoom=1&fife=w400-h600'
			: null;
	}
}
