<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Highlights;

use OCA\BookLibrary\Service\Isbn;

/**
 * Finds the book in a highlight service that belongs to a book in the
 * library. The same file (hash) is certain; the same file name or size,
 * ISBN or title make it likely.
 */
class BookMatcher {
	private const CERTAIN = 100;
	/** a book with this score is linked without asking the user */
	private const LIKELY = 50;

	/**
	 * @param array{title: string, authors: list<string>, isbn: ?string, fileName: ?string, size: ?int, md5: ?string} $book
	 * @param list<RemoteBook> $candidates
	 * @return array{match: ?RemoteBook, ranked: list<RemoteBook>} the match if there is a single likely one; all candidates, the most likely first
	 */
	public function match(array $book, array $candidates): array {
		$scores = array_map(fn (RemoteBook $candidate) => $this->score($book, $candidate), $candidates);
		$keys = array_keys($candidates);
		usort($keys, fn (int $a, int $b) => $scores[$b] <=> $scores[$a]
			?: strcasecmp($candidates[$a]->title, $candidates[$b]->title));
		$ranked = array_map(fn (int $key) => $candidates[$key], $keys);

		$best = $keys === [] ? 0 : $scores[$keys[0]];
		$second = count($keys) > 1 ? $scores[$keys[1]] : 0;
		$match = $best >= self::LIKELY && $best > $second ? $ranked[0] : null;
		return ['match' => $match, 'ranked' => $ranked];
	}

	/**
	 * @param array{title: string, authors: list<string>, isbn: ?string, fileName: ?string, size: ?int, md5: ?string} $book
	 */
	public function score(array $book, RemoteBook $candidate): int {
		if ($book['md5'] !== null && $candidate->md5 !== null && strcasecmp($book['md5'], $candidate->md5) === 0) {
			return self::CERTAIN;
		}
		$score = 0;
		$isbn = $book['isbn'] === null ? null : Isbn::normalize($book['isbn']);
		if ($isbn !== null && $candidate->isbn !== null && $isbn === Isbn::normalize($candidate->isbn)) {
			$score += 50;
		}
		if ($book['fileName'] !== null && $candidate->fileName !== null
			&& mb_strtolower($book['fileName']) === mb_strtolower($candidate->fileName)) {
			$score += 30;
		}
		if ($book['size'] !== null && $book['size'] === $candidate->size) {
			$score += 30;
		}
		$title = self::normalize($book['title']);
		$candidateTitle = self::normalize($candidate->title);
		if ($title !== '' && $title === $candidateTitle) {
			$score += 40;
		} elseif ($title !== '' && $candidateTitle !== '' && (str_contains($title, $candidateTitle) || str_contains($candidateTitle, $title))) {
			$score += 20;
		}
		$authors = array_map(self::normalize(...), $book['authors']);
		foreach ($candidate->authors as $author) {
			if (in_array(self::normalize($author), $authors, true)) {
				$score += 10;
				break;
			}
		}
		return min($score, self::CERTAIN - 1);
	}

	private static function normalize(string $text): string {
		return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($text)) ?? '';
	}
}
