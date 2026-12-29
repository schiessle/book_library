<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Highlights;

/**
 * Writes highlights as Markdown: every passage is a quote, followed by its
 * page and the note of the user
 */
class HighlightFormatter {
	/**
	 * Sort by the position in the book. If a highlight has no position, all
	 * are sorted by the time they were made.
	 *
	 * @param list<Highlight> $highlights
	 * @return list<Highlight>
	 */
	public function sort(array $highlights): array {
		$positions = array_map(fn (Highlight $highlight) => Cfi::parse($highlight->cfi), $highlights);
		$keys = array_keys($highlights);
		if (!in_array(null, $positions, true)) {
			/** @var list<list<int>> $positions */
			usort($keys, fn (int $a, int $b) => Cfi::compare($positions[$a], $positions[$b]) ?: $a <=> $b);
		} else {
			usort($keys, fn (int $a, int $b) => ($highlights[$a]->createdAt ?? 0) <=> ($highlights[$b]->createdAt ?? 0) ?: $a <=> $b);
		}
		return array_map(fn (int $key) => $highlights[$key], $keys);
	}

	/**
	 * @param list<Highlight> $highlights
	 * @param string $noteLabel translated "Note:"
	 * @param ?\Closure(int, int): string $pageLabel translated "Page 56" for one page, "Pages 56–57" for several
	 */
	public function format(array $highlights, string $noteLabel, ?\Closure $pageLabel = null): string {
		$blocks = [];
		foreach ($highlights as $highlight) {
			$parts = [];
			$text = self::clean($highlight->text);
			if ($text !== '') {
				$parts[] = implode("\n", array_map(
					fn (string $line) => rtrim('> ' . self::escape($line)),
					explode("\n", $text),
				));
			}
			$page = $highlight->page ?? $highlight->endPage;
			if ($pageLabel !== null && $page !== null && $page > 0) {
				$parts[] = $pageLabel($page, max($page, $highlight->endPage ?? $page));
			}
			$note = self::clean($highlight->note ?? '');
			if ($note !== '') {
				$lines = array_map(fn (string $line) => self::escape($line), explode("\n", $note));
				$parts[] = '**' . $noteLabel . '** ' . implode("\n", $lines);
			}
			if ($parts !== []) {
				$blocks[] = implode("\n\n", $parts);
			}
		}
		return implode("\n\n", $blocks);
	}

	/**
	 * Normalized text to find out whether a passage is already in a file,
	 * e.g. imported before by another tool
	 */
	public static function fingerprint(string $text): string {
		$text = mb_strtolower($text);
		return preg_replace('/[^\p{L}\p{N}]+/u', '', $text) ?? '';
	}

	/**
	 * Without control characters and empty lines at the start or end,
	 * line breaks as \n, runs of empty lines as one
	 */
	private static function clean(string $text): string {
		$text = str_replace(["\r\n", "\r"], "\n", $text);
		$text = preg_replace('/[^\P{Cc}\t\n]/u', '', $text) ?? '';
		$text = preg_replace("/\n\s*\n+/", "\n\n", $text) ?? '';
		return trim($text);
	}

	/**
	 * Characters of the passage that Markdown would read as formatting.
	 * Only what changes the meaning is escaped, to keep the file readable.
	 */
	private static function escape(string $line): string {
		$line = preg_replace('/([\\\\`*_\[\]<>|])/', '\\\\$1', $line) ?? '';
		// headings, lists and rules at the start of a line
		$line = preg_replace('/^(\s*)([#+\-=])/', '$1\\\\$2', $line) ?? '';
		return preg_replace('/^(\s*\d+)([.)])/', '$1\\\\$2', $line) ?? '';
	}
}
