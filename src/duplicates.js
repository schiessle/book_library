/*!
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Lower case, words separated by single spaces, without punctuation. The
 * same as BookComparer::normalize() on the server.
 *
 * @param {string|null|undefined} text the text
 */
export function normalize(text) {
	return (text ?? '').toLowerCase().replace(/[^\p{L}\p{N}]+/gu, ' ').trim()
}

/**
 * The book in the library a new book is a duplicate of: one with the same
 * ISBN, or with the same title and, if both have authors, one author in
 * common. The same rules as BookComparer on the server.
 *
 * @param {{title: string, authors: string[], isbn: string|null}} book the new book, isbn normalized
 * @param {object[]} books the books in the library
 * @return {object|null}
 */
export function findDuplicate(book, books) {
	if (book.isbn) {
		const sameIsbn = books.find((other) => other.isbn === book.isbn)
		if (sameIsbn) {
			return sameIsbn
		}
	}
	const title = normalize(book.title)
	if (title === '') {
		return null
	}
	const authors = book.authors.map(normalize).filter(Boolean)
	return books.find((other) => {
		if (normalize(other.title) !== title) {
			return false
		}
		const otherAuthors = other.authors.map((author) => normalize(author.name)).filter(Boolean)
		return authors.length === 0 || otherAuthors.length === 0 || authors.some((author) => otherAuthors.includes(author))
	}) ?? null
}
