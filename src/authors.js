/*!
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Key to group spelling variants of the same author, e.g. "J.K. Rowling"
 * and "J. K. Rowling"
 *
 * @param {string} name the author's name
 */
export function authorKey(name) {
	return name.normalize('NFKC').toLocaleLowerCase().replace(/[\s.]+/g, '')
}

/**
 * Sort form of a name: the one from the EPUB ("Rowling, J. K.") or a guess
 * based on the last word of the name.
 *
 * @param {{name: string, sortName: ?string}} author the author
 */
export function authorSortName(author) {
	if (author.sortName) {
		return author.sortName
	}
	const parts = author.name.trim().split(/\s+/)
	if (parts.length < 2 || author.name.includes(',')) {
		return author.name
	}
	return `${parts.pop()}, ${parts.join(' ')}`
}

/**
 * The letter an author is listed under in the A–Z index
 *
 * @param {string} sortName the sort form of the name
 */
export function indexLetter(sortName) {
	const letter = sortName.normalize('NFD').replace(/\p{M}/gu, '').charAt(0).toLocaleUpperCase()
	return /\p{L}/u.test(letter) ? letter : '#'
}

export const compareNames = (a, b) => a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' })
