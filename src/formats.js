/*!
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import BookVariantIcon from 'vue-material-design-icons/BookVariant.vue'
import HeadphonesIcon from 'vue-material-design-icons/Headphones.vue'
import TabletIcon from 'vue-material-design-icons/Tablet.vue'
import { t } from './l10n.js'

export const FORMAT_PAPER = 'paper'
export const FORMAT_EBOOK = 'ebook'
export const FORMAT_AUDIO = 'audio'

/**
 * The formats a book can be owned in, in the order they are shown.
 * Audiobooks can have a link, e.g. to a streaming service; ebooks are
 * added as EPUB file instead.
 */
export const FORMATS = [
	{ value: FORMAT_PAPER, label: t('Paper book'), name: t('Paper books'), icon: BookVariantIcon, linkable: false },
	{ value: FORMAT_EBOOK, label: t('Ebook'), name: t('Ebooks'), icon: TabletIcon, linkable: false },
	{ value: FORMAT_AUDIO, label: t('Audiobook'), name: t('Audiobooks'), icon: HeadphonesIcon, linkable: true },
]

/**
 * @param {string} value one of the FORMAT_* constants
 */
export function formatInfo(value) {
	return FORMATS.find((format) => format.value === value) ?? FORMATS[0]
}

/**
 * Well-known streaming services and stores of audiobooks by domain, the domain itself is
 * shown for all others
 */
const SERVICES = [
	['audible.', 'Audible'],
	['spotify.com', 'Spotify'],
	['storytel.', 'Storytel'],
	['bookbeat.', 'BookBeat'],
	['nextory.', 'Nextory'],
	['libro.fm', 'Libro.fm'],
	['audiobooks.com', 'Audiobooks.com'],
	['books.apple.com', 'Apple Books'],
	['play.google.com', 'Google Play Books'],
	['kobo.com', 'Kobo'],
	['libbyapp.com', 'Libby'],
	['overdrive.com', 'OverDrive'],
	['deezer.com', 'Deezer'],
	['youtube.com', 'YouTube'],
	['music.youtube.com', 'YouTube Music'],
	['thalia.', 'Thalia'],
	['legimi.', 'Legimi'],
]

/**
 * The name of the service a link points to, e.g. "Spotify"
 *
 * @param {string} url the link
 */
export function serviceName(url) {
	let host
	try {
		host = new URL(url).hostname.toLowerCase()
	} catch {
		return url
	}
	host = host.replace(/^www\./, '')
	const matches = SERVICES.filter(([domain]) => domain.endsWith('.')
		// any top level domain, e.g. audible.de and audible.co.uk
		? host.startsWith(domain) || host.includes('.' + domain)
		: host === domain || host.endsWith('.' + domain))
	// the most specific domain wins, e.g. music.youtube.com over youtube.com
	matches.sort((a, b) => b[0].length - a[0].length)
	return matches[0]?.[1] ?? host
}

/**
 * Text of the link of an audiobook, e.g. "Listen on Spotify"
 *
 * @param {{format: string, url: string}} link the link
 */
export function linkLabel(link) {
	return t('Listen on {service}', { service: serviceName(link.url) })
}

/**
 * The formats and links of a book after a change, the same as the server
 * applies it: a link adds its format, the EPUB file keeps a book an ebook,
 * links of formats the book is not owned in are removed.
 *
 * @param {object} book the book
 * @param {object} changes formats (list) and/or links (URL or null by format)
 * @return {{formats: string[], links: {format: string, url: string}[]}}
 */
export function withFormatChanges(book, changes) {
	const changedLinks = changes.links ?? {}
	let formats = [...(changes.formats ?? book.formats)]
	const links = book.links.filter((link) => !(link.format in changedLinks))
	for (const [format, url] of Object.entries(changedLinks)) {
		if (url && url.trim()) {
			links.push({ format, url: url.trim() })
			formats.push(format)
		}
	}
	if (book.fileId) {
		formats.push(FORMAT_EBOOK)
	}
	formats = FORMATS.map((format) => format.value).filter((value) => formats.includes(value))
	if (formats.length === 0) {
		// a book always has a format
		formats = [FORMAT_PAPER]
	}
	return {
		formats,
		links: formats.flatMap((format) => links.filter((link) => link.format === format)),
	}
}

/**
 * Whether the text is a link which can be stored: http or https only
 *
 * @param {string} url the text
 */
export function isWebLink(url) {
	try {
		const parsed = new URL(url.trim())
		return (parsed.protocol === 'https:' || parsed.protocol === 'http:') && parsed.hostname !== ''
	} catch {
		return false
	}
}
