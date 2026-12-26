<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Service;

class Isbn {
	/**
	 * The ISBN without hyphens, spaces and prefixes like "ISBN" or
	 * "urn:isbn:", null if it is no valid ISBN-10 or ISBN-13
	 */
	public static function normalize(string $value): ?string {
		$value = preg_replace('/^\s*(urn:)?isbn(-1[03])?:?\s*/i', '', $value) ?? '';
		$isbn = strtoupper(preg_replace('/[\s\-]/', '', $value) ?? '');
		if (preg_match('/^\d{9}[\dX]$/', $isbn) === 1) {
			$sum = 0;
			for ($i = 0; $i < 10; $i++) {
				$digit = $isbn[$i] === 'X' ? 10 : (int)$isbn[$i];
				$sum += $digit * (10 - $i);
			}
			return $sum % 11 === 0 ? $isbn : null;
		}
		if (preg_match('/^97[89]\d{10}$/', $isbn) === 1) {
			$sum = 0;
			for ($i = 0; $i < 13; $i++) {
				$sum += (int)$isbn[$i] * ($i % 2 === 0 ? 1 : 3);
			}
			return $sum % 10 === 0 ? $isbn : null;
		}
		return null;
	}
}
