/*!
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * The ISBN without hyphens, spaces and an "ISBN" prefix, null if it is no
 * valid ISBN-10 or ISBN-13. The same check as the server's Isbn::normalize().
 *
 * @param {string} value the entered ISBN
 * @return {string|null}
 */
export function normalizeIsbn(value) {
	const isbn = value.replace(/^\s*(urn:)?isbn(-1[03])?:?\s*/i, '').replace(/[\s-]/g, '').toUpperCase()
	if (/^\d{9}[\dX]$/.test(isbn)) {
		let sum = 0
		for (let i = 0; i < 10; i++) {
			sum += (isbn[i] === 'X' ? 10 : Number(isbn[i])) * (10 - i)
		}
		return sum % 11 === 0 ? isbn : null
	}
	if (/^97[89]\d{10}$/.test(isbn)) {
		let sum = 0
		for (let i = 0; i < 13; i++) {
			sum += Number(isbn[i]) * (i % 2 === 0 ? 1 : 3)
		}
		return sum % 10 === 0 ? isbn : null
	}
	return null
}
