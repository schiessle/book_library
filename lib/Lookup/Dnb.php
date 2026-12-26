<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Lookup;

use DOMDocument;
use DOMElement;
use DOMXPath;
use OCA\BookLibrary\Service\Isbn;

/**
 * Catalog of the German National Library (Deutsche Nationalbibliothek): all
 * books published in Germany or in German, and translations from German.
 * Searched with its SRU interface, records in MARC 21.
 */
class Dnb implements LookupSource {
	private const LIMIT = 8;
	private const MAX_WORDS = 6;
	private const MARC_NS = 'http://www.loc.gov/MARC21/slim';

	public function __construct(
		private HttpFetcher $http,
	) {
	}

	#[\Override]
	public function id(): string {
		return 'dnb';
	}

	#[\Override]
	public function name(): string {
		return 'Deutsche Nationalbibliothek';
	}

	#[\Override]
	public function search(string $query, ?string $isbn): array {
		$cql = $isbn !== null ? 'num=' . $isbn : $this->textQuery($query);
		if ($cql === null) {
			return [];
		}
		$xml = $this->http->text('https://services.dnb.de/sru/dnb?' . http_build_query([
			'version' => '1.1',
			'operation' => 'searchRetrieve',
			'query' => $cql,
			'recordSchema' => 'MARC21-xml',
			'maximumRecords' => self::LIMIT,
		]));
		return $this->parse($xml);
	}

	/**
	 * Every word has to be in the title or a name: "Der Schwarm Schätzing"
	 * finds the novel, a search in all fields finds many other books first.
	 * Only letters and digits are kept, and every word is quoted, so words
	 * like "or" are no operators.
	 */
	public function textQuery(string $query): ?string {
		$words = preg_split('/[^\p{L}\p{N}]+/u', $query, -1, PREG_SPLIT_NO_EMPTY) ?: [];
		$words = array_slice($words, 0, self::MAX_WORDS);
		if ($words === []) {
			return null;
		}
		return implode(' and ', array_map(fn (string $word) => "(tit=\"$word\" or per=\"$word\")", $words));
	}

	/**
	 * @return list<BookCandidate>
	 */
	public function parse(string $xml): array {
		$previous = libxml_use_internal_errors(true);
		try {
			$dom = new DOMDocument();
			if (!$dom->loadXML($xml, LIBXML_NONET)) {
				throw new \RuntimeException('Unexpected response from the DNB');
			}
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors($previous);
		}
		$xpath = new DOMXPath($dom);
		$xpath->registerNamespace('m', self::MARC_NS);
		$records = $xpath->query('//m:record');

		$result = [];
		foreach ($records === false ? [] : $records as $record) {
			/** @var DOMElement $record */
			$candidate = $this->candidate($xpath, $record);
			if ($candidate !== null) {
				$result[] = $candidate;
			}
		}
		return $result;
	}

	private function candidate(DOMXPath $xpath, DOMElement $record): ?BookCandidate {
		$title = $this->clean($this->subfield($xpath, $record, '245', 'a'));
		if ($title === null) {
			return null;
		}
		$authors = [];
		foreach (['100', '700'] as $tag) {
			foreach ($this->fields($xpath, $record, $tag) as $field) {
				$roles = $this->subfieldValues($xpath, $field, '4');
				$name = $this->clean($this->subfieldValues($xpath, $field, 'a')[0] ?? null);
				if ($name !== null && ($roles === [] || in_array('aut', $roles, true))) {
					$authors[] = $this->displayName($name);
				}
			}
		}
		$isbn = null;
		foreach ($this->fields($xpath, $record, '020') as $field) {
			foreach ($this->subfieldValues($xpath, $field, 'a') as $value) {
				$normalized = Isbn::normalize($value);
				if ($normalized !== null && ($isbn === null || strlen($normalized) > strlen($isbn))) {
					$isbn = $normalized;
				}
			}
		}
		$publisher = $this->clean($this->subfield($xpath, $record, '264', 'b') ?? $this->subfield($xpath, $record, '260', 'b'));
		$date = $this->subfield($xpath, $record, '264', 'c') ?? $this->subfield($xpath, $record, '260', 'c');
		$published = $date !== null && preg_match('/\d{4}/', $date, $matches) === 1 ? $matches[0] : null;
		$id = $xpath->evaluate("string(m:controlfield[@tag='001'])", $record);

		return new BookCandidate(
			$this->id(),
			$title,
			array_values(array_unique($authors)),
			$isbn,
			$publisher,
			$published,
			MarcLanguages::toIso($this->subfield($xpath, $record, '041', 'a')),
			$this->clean($this->subfield($xpath, $record, '520', 'a')),
			$isbn !== null ? $this->id() . ':' . $isbn : null,
			is_string($id) && $id !== '' ? 'https://d-nb.info/' . rawurlencode($id) : null,
		);
	}

	/**
	 * @return list<DOMElement>
	 */
	private function fields(DOMXPath $xpath, DOMElement $record, string $tag): array {
		$nodes = $xpath->query("m:datafield[@tag='$tag']", $record);
		return $nodes === false ? [] : array_values(array_filter(iterator_to_array($nodes), fn ($n) => $n instanceof DOMElement));
	}

	private function subfield(DOMXPath $xpath, DOMElement $record, string $tag, string $code): ?string {
		foreach ($this->fields($xpath, $record, $tag) as $field) {
			$values = $this->subfieldValues($xpath, $field, $code);
			if ($values !== []) {
				return $values[0];
			}
		}
		return null;
	}

	/**
	 * @return list<string>
	 */
	private function subfieldValues(DOMXPath $xpath, DOMElement $field, string $code): array {
		$nodes = $xpath->query("m:subfield[@code='$code']", $field);
		$values = [];
		foreach ($nodes === false ? [] : $nodes as $node) {
			if ($node instanceof DOMElement) {
				$values[] = $node->textContent;
			}
		}
		return $values;
	}

	/**
	 * Trailing punctuation of catalog records removed, e.g. "Der Schwarm :",
	 * and control characters: MARC marks an article which is skipped for
	 * sorting with U+0098 and U+009C, e.g. "<98>Die<9C> Schule".
	 */
	private function clean(?string $value): ?string {
		$value = preg_replace('/\p{Cc}/u', '', $value ?? '') ?? '';
		$value = trim(preg_replace('/\s+/u', ' ', $value) ?? '', " \t\n:;,/=");
		return $value === '' ? null : $value;
	}

	/**
	 * "Schätzing, Frank" → "Frank Schätzing"
	 */
	private function displayName(string $name): string {
		$parts = array_map('trim', explode(',', $name, 2));
		return count($parts) === 2 && $parts[1] !== '' ? $parts[1] . ' ' . $parts[0] : $name;
	}

	#[\Override]
	public function coverUrl(string $reference): ?string {
		$isbn = Isbn::normalize($reference);
		return $isbn === null ? null : 'https://portal.dnb.de/opac/mvb/cover?isbn=' . $isbn;
	}
}
