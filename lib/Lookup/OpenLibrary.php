<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Lookup;

use OCA\BookLibrary\Service\Isbn;

/**
 * Open Library (openlibrary.org): free, worldwide, run by the Internet Archive
 */
class OpenLibrary implements LookupSource {
	private const LIMIT = 8;

	public function __construct(
		private HttpFetcher $http,
	) {
	}

	#[\Override]
	public function id(): string {
		return 'openlibrary';
	}

	#[\Override]
	public function name(): string {
		return 'Open Library';
	}

	#[\Override]
	public function search(string $query, ?string $isbn): array {
		return $isbn !== null ? $this->byIsbn($isbn) : $this->byText($query);
	}

	/**
	 * An edition, with publisher and date
	 *
	 * @return list<BookCandidate>
	 */
	private function byIsbn(string $isbn): array {
		$data = $this->http->json('https://openlibrary.org/api/books?' . http_build_query([
			'bibkeys' => 'ISBN:' . $isbn,
			'jscmd' => 'data',
			'format' => 'json',
		]));
		$result = [];
		foreach ($data as $book) {
			if (!is_array($book) || !is_string($book['title'] ?? null)) {
				continue;
			}
			$isbns = [...($book['identifiers']['isbn_13'] ?? []), ...($book['identifiers']['isbn_10'] ?? [])];
			$result[] = new BookCandidate(
				$this->id(),
				$book['title'],
				$this->names($book['authors'] ?? []),
				Isbn::normalize((string)($isbns[0] ?? $isbn)) ?? $isbn,
				$this->names($book['publishers'] ?? [])[0] ?? null,
				is_string($book['publish_date'] ?? null) ? $book['publish_date'] : null,
				null,
				null,
				$this->coverReference($book['cover']['large'] ?? $book['cover']['medium'] ?? null),
				is_string($book['url'] ?? null) ? $book['url'] : null,
			);
		}
		return $result;
	}

	/**
	 * Works, which combine all editions of a book: there is no ISBN or
	 * publisher, and the year is the one of the first edition
	 *
	 * @return list<BookCandidate>
	 */
	private function byText(string $query): array {
		$data = $this->http->json('https://openlibrary.org/search.json?' . http_build_query([
			'q' => $query,
			'fields' => 'key,title,author_name,first_publish_year,cover_i,language',
			'limit' => self::LIMIT,
		]));
		$result = [];
		foreach ($data['docs'] ?? [] as $doc) {
			if (!is_array($doc) || !is_string($doc['title'] ?? null)) {
				continue;
			}
			$languages = is_array($doc['language'] ?? null) ? $doc['language'] : [];
			$result[] = new BookCandidate(
				$this->id(),
				$doc['title'],
				array_values(array_filter($doc['author_name'] ?? [], 'is_string')),
				null,
				null,
				isset($doc['first_publish_year']) ? (string)$doc['first_publish_year'] : null,
				count($languages) === 1 ? MarcLanguages::toIso((string)$languages[0]) : null,
				null,
				is_int($doc['cover_i'] ?? null) && $doc['cover_i'] > 0 ? $this->id() . ':' . $doc['cover_i'] : null,
				is_string($doc['key'] ?? null) ? 'https://openlibrary.org' . $doc['key'] : null,
			);
		}
		return $result;
	}

	/**
	 * @return list<string>
	 */
	private function names(mixed $entries): array {
		$names = [];
		foreach (is_array($entries) ? $entries : [] as $entry) {
			if (is_array($entry) && is_string($entry['name'] ?? null) && trim($entry['name']) !== '') {
				$names[] = trim($entry['name']);
			}
		}
		return $names;
	}

	private function coverReference(mixed $url): ?string {
		return is_string($url) && preg_match('#/b/id/(\d+)-#', $url, $matches) === 1 ? $this->id() . ':' . $matches[1] : null;
	}

	#[\Override]
	public function coverUrl(string $reference): ?string {
		return preg_match('/^\d{1,12}$/', $reference) === 1 ? "https://covers.openlibrary.org/b/id/$reference-L.jpg" : null;
	}
}
