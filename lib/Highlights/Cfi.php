<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Highlights;

/**
 * Compares positions in an EPUB given as EPUB canonical fragment identifier
 * (CFI), e.g. "#epubcfi(/6/4[chap01]!/4/2/18/2/1:22)". The steps are
 * compared as numbers; the assertions in brackets are ignored.
 *
 * @see https://idpf.org/epub/linking/cfi/
 */
class Cfi {
	/**
	 * @return ?list<int> null if it is no CFI
	 */
	public static function parse(?string $cfi): ?array {
		if ($cfi === null || preg_match('/epubcfi\((.*)\)/', $cfi, $match) !== 1) {
			return null;
		}
		// assertions like [chap01] or [;s=a] may contain any character
		$path = preg_replace('/\[[^\]]*\]/', '', $match[1]) ?? '';
		// for a range "parent,start,end" the start is the position
		$parts = explode(',', $path);
		$path = $parts[0] . ($parts[1] ?? '');
		if (preg_match_all('/[\/:!~@](\d+)?/', $path, $steps) === 0) {
			return null;
		}
		$numbers = [];
		foreach ($steps[0] as $i => $step) {
			if ($step[0] === '!') {
				continue; // indirection into the content document
			}
			if ($steps[1][$i] === '') {
				return null;
			}
			$numbers[] = (int)$steps[1][$i];
		}
		return $numbers === [] ? null : $numbers;
	}

	/**
	 * @param list<int> $a
	 * @param list<int> $b
	 */
	public static function compare(array $a, array $b): int {
		foreach ($a as $i => $step) {
			if (!isset($b[$i])) {
				return 1;
			}
			if ($step !== $b[$i]) {
				return $step <=> $b[$i];
			}
		}
		return count($a) <=> count($b);
	}
}
