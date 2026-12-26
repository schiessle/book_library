/*!
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { getLanguage } from '@nextcloud/l10n'

/** ISO 639-1 codes, books store the language as one of these or a longer tag like "en-US" */
const CODES = 'aa ab af ak am an ar as av ay az ba be bg bi bm bn bo br bs ca ce ch co cr cs cu cv cy da de dv dz ee el en eo es et eu fa ff fi fj fo fr fy ga gd gl gn gu gv ha he hi ho hr ht hu hy hz ia id ie ig ii ik io is it iu ja jv ka kg ki kj kk kl km kn ko kr ks ku kv kw ky la lb lg li ln lo lt lu lv mg mh mi mk ml mn mr ms mt my na nb nd ne ng nl nn no nr nv ny oc oj om or os pa pi pl ps pt qu rm rn ro ru rw sa sc sd se sg si sk sl sm sn so sq sr ss st su sv sw ta te tg th ti tk tl tn to tr ts tt tw ty ug uk ur uz ve vi vo wa wo xh yi yo za zh zu'.split(' ')

/**
 * Name of a language in the user's language, e.g. "de-DE" → "German"; the code if unknown
 *
 * @param {string} code language code, e.g. "de-DE"
 */
export function languageName(code) {
	try {
		return new Intl.DisplayNames([getLanguage()], { type: 'language' }).of(code.split(/[-_]/)[0]) ?? code
	} catch {
		return code
	}
}

/**
 * All languages as options for a select, sorted by name
 *
 * @return {{value: string, label: string}[]}
 */
export function languageOptions() {
	const collator = new Intl.Collator(getLanguage())
	return CODES
		.map((code) => ({ value: code, label: languageName(code) }))
		.sort((a, b) => collator.compare(a.label, b.label))
}
