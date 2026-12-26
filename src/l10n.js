/*!
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { translate, translatePlural } from '@nextcloud/l10n'

export const APP_ID = 'ebook_library'

/*
 * Translations are only shown as text (Vue templates, attributes, toasts), which
 * escape on their own. HTML escaping here would show "Stars &amp; Sky" for a
 * title like "Stars & Sky", so it is off unless a caller asks for it.
 */
const PLAIN_TEXT = { escape: false, sanitize: false }

export const t = (text, vars, options) => translate(APP_ID, text, vars, { ...PLAIN_TEXT, ...options })
export const n = (singular, plural, count, vars, options) => translatePlural(APP_ID, singular, plural, count, vars, { ...PLAIN_TEXT, ...options })
