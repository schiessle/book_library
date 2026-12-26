<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Lookup;

/**
 * MARC language codes (ISO 639-2) as used by library catalogs, mapped to
 * the ISO 639-1 codes the app stores
 */
class MarcLanguages {
	private const CODES = [
		'afr' => 'af', 'alb' => 'sq', 'ara' => 'ar', 'arm' => 'hy', 'baq' => 'eu', 'bel' => 'be', 'ben' => 'bn',
		'bos' => 'bs', 'bul' => 'bg', 'cat' => 'ca', 'chi' => 'zh', 'cze' => 'cs', 'dan' => 'da', 'dut' => 'nl',
		'eng' => 'en', 'epo' => 'eo', 'est' => 'et', 'fin' => 'fi', 'fre' => 'fr', 'geo' => 'ka', 'ger' => 'de',
		'gle' => 'ga', 'glg' => 'gl', 'gre' => 'el', 'heb' => 'he', 'hin' => 'hi', 'hrv' => 'hr', 'hun' => 'hu',
		'ice' => 'is', 'ind' => 'id', 'ita' => 'it', 'jpn' => 'ja', 'kor' => 'ko', 'lat' => 'la', 'lav' => 'lv',
		'lit' => 'lt', 'ltz' => 'lb', 'mac' => 'mk', 'may' => 'ms', 'nob' => 'nb', 'nno' => 'nn', 'nor' => 'no',
		'per' => 'fa', 'pol' => 'pl', 'por' => 'pt', 'rum' => 'ro', 'rus' => 'ru', 'slo' => 'sk', 'slv' => 'sl',
		'spa' => 'es', 'srp' => 'sr', 'swe' => 'sv', 'tha' => 'th', 'tur' => 'tr', 'ukr' => 'uk', 'urd' => 'ur',
		'vie' => 'vi', 'wel' => 'cy', 'yid' => 'yi',
		// terminology codes, used by some catalogs instead of the bibliographic ones
		'deu' => 'de', 'fra' => 'fr', 'nld' => 'nl', 'zho' => 'zh', 'ces' => 'cs', 'ell' => 'el', 'slk' => 'sk',
		'ron' => 'ro', 'sqi' => 'sq', 'hye' => 'hy', 'eus' => 'eu', 'kat' => 'ka', 'isl' => 'is', 'mkd' => 'mk',
		'msa' => 'ms', 'fas' => 'fa', 'cym' => 'cy',
	];

	public static function toIso(?string $code): ?string {
		return $code === null ? null : (self::CODES[strtolower(trim($code))] ?? null);
	}
}
