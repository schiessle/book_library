/*!
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showError, showInfo, showLoading, showSuccess } from '@nextcloud/dialogs'
import { loadState } from '@nextcloud/initial-state'
import { computed, reactive } from 'vue'
import { authorKey, authorSortName, compareNames, indexLetter } from './authors.js'
import { withFormatChanges } from './formats.js'
import { n, t } from './l10n.js'
import logger from './logger.js'
import * as api from './services/api.js'
import { STATUS_DNF, STATUS_READ, STATUS_READING, STATUS_UNREAD } from './status.js'

export const state = reactive({
	loading: true,
	loaded: false,
	libraryPath: '',
	books: [],
	shelves: [],
	tags: [],
	availableTags: [],
	pending: 0,
	/** EPUB files which are not in a book folder yet, see organizeLibrary() */
	looseFiles: [],
	uploads: [],
	/** id of the book the "Rate the book" dialog is shown for */
	ratingBookId: null,
	/** an uploaded EPUB file whose book is in the library already: name, book and resolve(choice) */
	duplicateUpload: null,
	/** whether the online search is on, and the names of the catalogs it searches */
	lookup: loadState('book_library', 'lookup', { enabled: false, sources: [] }),
	/** the services to import highlights from, e.g. the PocketBook cloud */
	highlightProviders: loadState('book_library', 'highlightProviders', []),
	/** the user's e-readers to send books to, and the address the mails come from */
	ereaders: loadState('book_library', 'ereaders', { ereaders: [], sender: '' }),
})

/** the highlight services the user connected an account of */
export const connectedHighlightProviders = computed(() => state.highlightProviders.filter((provider) => provider.account))

export const booksById = computed(() => new Map(state.books.map((book) => [book.id, book])))

export const recentBooks = computed(() => [...state.books].sort((a, b) => b.addedAt - a.addedAt))

const byTitle = (a, b) => compareNames(a.title, b.title)

export const readingBooks = computed(() => state.books.filter((book) => book.status === STATUS_READING).sort(byTitle))

/** the "Up next" list in the order chosen by the user */
export const upNextBooks = computed(() => state.books
	.filter((book) => book.upNext !== null && book.upNext !== undefined)
	.sort((a, b) => a.upNext - b.upNext))

export const readBooks = computed(() => state.books
	.filter((book) => book.status === STATUS_READ)
	.sort((a, b) => (b.finishedAt ?? 0) - (a.finishedAt ?? 0)))

export const dnfBooks = computed(() => state.books.filter((book) => book.status === STATUS_DNF).sort(byTitle))

/**
 * Books by person, sorted by name, the books by title
 *
 * @param {Array<{book: object, userId: string, displayName: string}>} entries a book and a person
 * @return {Array<{userId: string, displayName: string, books: object[]}>}
 */
function groupByPerson(entries) {
	const groups = new Map()
	for (const { book, userId, displayName } of entries) {
		if (!groups.has(userId)) {
			groups.set(userId, { userId, displayName, books: [] })
		}
		groups.get(userId).books.push(book)
	}
	return [...groups.values()]
		.map((group) => ({ ...group, books: group.books.sort(byTitle) }))
		.sort((a, b) => compareNames(a.displayName, b.displayName))
}

/** the books others shared with the user, by owner */
export const sharedWithYou = computed(() => groupByPerson(state.books
	.filter((book) => book.sharedBy)
	.map((book) => ({ book, ...book.sharedBy }))))

/** the books the user shared, by recipient: a book shared with several people is in each group */
export const sharedByYou = computed(() => groupByPerson(state.books
	.flatMap((book) => (book.sharedWith ?? []).map((share) => ({ book, userId: share.userId, displayName: share.displayName })))))

/**
 * All authors of the library with their books, sorted by last name
 */
export const authors = computed(() => {
	const byKey = new Map()
	for (const book of state.books) {
		for (const author of book.authors ?? []) {
			const key = authorKey(author.name)
			let entry = byKey.get(key)
			if (!entry) {
				entry = { key, name: author.name, sortName: null, books: [] }
				byKey.set(key, entry)
			}
			entry.sortName ??= author.sortName
			entry.books.push(book)
		}
	}
	return [...byKey.values()]
		.map((entry) => {
			const sortName = authorSortName(entry)
			return { ...entry, sortName, letter: indexLetter(sortName) }
		})
		.sort((a, b) => compareNames(a.sortName, b.sortName))
})

export const authorsByKey = computed(() => new Map(authors.value.map((author) => [author.key, author])))

/**
 * Show the library returned by the server
 *
 * @param {object} library books, shelves, tags and indexing state
 */
function applyLibrary(library) {
	Object.assign(state, {
		libraryPath: library.libraryPath,
		books: library.books,
		shelves: library.shelves,
		tags: library.tags,
		availableTags: library.availableTags,
		pending: library.pending,
		looseFiles: library.looseFiles,
		loaded: true,
	})
}

let indexing = null

/**
 * Let the server index new and changed books. Every request handles a
 * limited number of books, so we repeat until nothing is pending. Only one
 * run at a time.
 */
function indexLibrary() {
	indexing ??= (async () => {
		try {
			let library
			do {
				const before = state.pending
				library = await api.indexLibrary()
				applyLibrary(library)
				if (library.pending > 0 && library.pending >= before) {
					break // no progress, don't loop forever
				}
			} while (library.pending > 0)
		} catch (error) {
			logger.error('Could not index the library', { error })
			showError(api.errorMessage(error, t('Could not read the metadata of all books')))
		} finally {
			indexing = null
		}
	})()
	return indexing
}

/**
 * Load the library and index new books if needed
 */
export async function loadLibrary() {
	state.loading = true
	let library
	try {
		library = await api.fetchLibrary()
		applyLibrary(library)
	} catch (error) {
		logger.error('Could not load the library', { error })
		showError(api.errorMessage(error, t('Could not load your library')))
		return
	} finally {
		state.loading = false
	}
	if (library.pending > 0 || library.removed > 0) {
		await indexLibrary()
	}
}

/**
 * Move the EPUB files which are not in a book folder yet into folders of
 * their own, so they show up in the library
 */
export async function organizeLibrary() {
	try {
		applyLibrary(await api.organizeLibrary())
		await indexLibrary()
	} catch (error) {
		showError(api.errorMessage(error, t('Could not move the files')))
	}
}

/**
 * Replace a book in the list, or add it if it is new
 *
 * @param {object} book the book as returned by the server
 */
function replaceBook(book) {
	const index = state.books.findIndex((b) => b.id === book.id)
	if (index === -1) {
		state.books.push(book)
	} else {
		state.books.splice(index, 1, book)
	}
}

/**
 * Load a book again, e.g. after it was shared
 *
 * @param {number} id the book
 */
export async function reloadBook(id) {
	try {
		replaceBook(await api.getBook(id))
	} catch (error) {
		logger.error('Could not load the book again', { error })
	}
}

/**
 * Upload epub files, one after another
 *
 * @param {File[]} files the files to upload
 * @param {string|null} shelf shelf to put the books on
 */
export async function uploadBooks(files, shelf = null) {
	const epubs = [...files].filter((file) => file.name.toLowerCase().endsWith('.epub'))
	if (epubs.length < files.length) {
		showError(t('Only EPUB files can be added'))
	}
	const uploads = epubs.map((file) => reactive({ name: file.name, progress: 0, file }))
	state.uploads.push(...uploads)
	let added = 0
	for (const upload of uploads) {
		const onProgress = (event) => {
			upload.progress = event.total ? Math.round(event.loaded / event.total * 100) : 0
		}
		try {
			let book
			try {
				book = await api.uploadBook(upload.file, shelf, onProgress)
			} catch (error) {
				const existing = error?.response?.status === 409 ? error.response.data?.ocs?.data?.book : null
				if (!existing) {
					throw error
				}
				const choice = await askAboutDuplicate(upload.name, existing)
				upload.progress = 0
				if (choice === 'add' && !existing.fileId) {
					book = await api.addEpub(existing.id, upload.file, onProgress)
				} else if (choice === 'new') {
					book = await api.uploadBook(upload.file, shelf, onProgress, true)
				} else {
					continue
				}
			}
			replaceBook(book)
			added++
		} catch (error) {
			showError(api.errorMessage(error, t('Could not add {name}', { name: upload.name })))
		} finally {
			state.uploads.splice(state.uploads.indexOf(upload), 1)
		}
	}
	if (added > 0) {
		showSuccess(n('Added {count} book', 'Added {count} books', added, { count: added }))
		// the shelves might have changed
		await loadLibrary()
	}
}

/**
 * Ask what to do with an uploaded file whose book is in the library already
 *
 * @param {string} name the file name
 * @param {object} book the book in the library
 * @return {Promise<'add'|'new'|'skip'>}
 */
function askAboutDuplicate(name, book) {
	return new Promise((resolve) => {
		let answered = false
		state.duplicateUpload = {
			name,
			book,
			// closing the dialog after a choice would answer again
			resolve: (choice) => {
				if (!answered) {
					answered = true
					state.duplicateUpload = null
					resolve(choice)
				}
			},
		}
	})
}

/**
 * Add a paper book, and its cover if one was chosen
 *
 * @param {object} fields title, authors, isbn, language, publisher, published, description and shelf
 * @param {File|null} cover the cover image
 * @return {Promise<object>} the new book
 */
export async function createPaperBook(fields, cover = null) {
	let book
	try {
		book = await api.createPaperBook(fields)
	} catch (error) {
		showError(api.errorMessage(error, t('Could not add the book')))
		throw error
	}
	replaceBook(book)
	if (cover) {
		book = await setCover(book, cover).catch(() => book)
	}
	showSuccess(t('Added "{title}"', { title: book.title }))
	// the shelves might have changed; not awaited, as it can take a while
	loadLibrary()
	return book
}

/**
 * Remember that a book has highlights now, so their tab stays
 *
 * @param {number} id the book id
 */
export function markHighlights(id) {
	const book = booksById.value.get(id)
	if (book) {
		book.hasHighlights = true
	}
}

/**
 * Replace a highlight service with its new state from the server
 *
 * @param {object} provider the service
 */
function replaceHighlightProvider(provider) {
	const index = state.highlightProviders.findIndex((p) => p.id === provider.id)
	if (index !== -1) {
		state.highlightProviders.splice(index, 1, provider)
	}
}

/**
 * Connect an account of a highlight service
 *
 * @param {object} provider the service
 * @param {object} values values of its fields, e.g. email and password
 * @return {Promise<boolean>} whether it worked
 */
export async function connectHighlightProvider(provider, values) {
	try {
		replaceHighlightProvider(await api.connectHighlightProvider(provider.id, values))
		showSuccess(t('Connected to {service}', { service: provider.name }))
		return true
	} catch (error) {
		showError(api.errorMessage(error, t('Could not connect to {service}', { service: provider.name })))
		return false
	}
}

/**
 * Disconnect the account of a highlight service
 *
 * @param {object} provider the service
 */
export async function disconnectHighlightProvider(provider) {
	try {
		replaceHighlightProvider(await api.disconnectHighlightProvider(provider.id))
	} catch (error) {
		showError(api.errorMessage(error, t('Could not disconnect from {service}', { service: provider.name })))
	}
}

/**
 * Import the new highlights of a book from a highlight service
 *
 * @param {object} book the book
 * @param {object} provider the service
 * @param {string|null} remoteId the book in the service the user chose, null to find it
 * @return {Promise<object|null>} the result, with status "choose" if the user has to choose the book in the service; null if it failed
 */
export async function syncHighlights(book, provider, remoteId = null) {
	// a sync can take a while, the service may need a request per highlight
	const progress = showLoading(t('Syncing the highlights of "{title}" from {service} …', { title: book.title, service: provider.name }))
	let result
	try {
		result = await api.syncHighlights(book.id, provider.id, remoteId)
	} catch (error) {
		showError(api.errorMessage(error, t('Could not import the highlights from {service}', { service: provider.name })))
		return null
	} finally {
		progress.hideToast()
	}
	if (result.status !== 'synced') {
		return result
	}
	if (result.book) {
		replaceBook(result.book)
	}
	if (result.total === 0) {
		showInfo(t('{service} has no highlights of "{title}"', { service: provider.name, title: book.title }))
	} else if (result.added === 0) {
		showSuccess(t('No new highlights in {service}', { service: provider.name }))
	} else {
		showSuccess(n('Imported {count} highlight from {service}', 'Imported {count} highlights from {service}', result.added, { count: result.added, service: provider.name }))
	}
	return result
}

/**
 * Replace the user's e-readers
 *
 * @param {object[]} ereaders all e-readers: id (for existing ones), name and email
 * @return {Promise<boolean>} whether they were saved
 */
export async function saveEreaders(ereaders) {
	try {
		state.ereaders = await api.saveEreaders(ereaders)
		return true
	} catch (error) {
		showError(api.errorMessage(error, t('Could not save the e-readers')))
		return false
	}
}

/**
 * Send the EPUB file of a book to an e-reader by email
 *
 * @param {object} book the book
 * @param {object} ereader the e-reader
 */
export async function sendToEreader(book, ereader) {
	const progress = showLoading(t('Sending "{title}" to {ereader} …', { title: book.title, ereader: ereader.name }))
	try {
		await api.sendToEreader(book.id, ereader.id)
		showSuccess(t('Sent "{title}" to {ereader}', { title: book.title, ereader: ereader.name }))
	} catch (error) {
		showError(api.errorMessage(error, t('Could not send "{title}" to {ereader}', { title: book.title, ereader: ereader.name })))
	} finally {
		progress.hideToast()
	}
}

/**
 * Add the EPUB file to a paper book
 *
 * @param {object} book the book
 * @param {File} file the epub file
 */
export async function addEpub(book, file) {
	const upload = reactive({ name: file.name, progress: 0, file })
	state.uploads.push(upload)
	try {
		replaceBook(await api.addEpub(book.id, file, (event) => {
			upload.progress = event.total ? Math.round(event.loaded / event.total * 100) : 0
		}))
		showSuccess(t('Added the EPUB file to "{title}"', { title: book.title }))
	} catch (error) {
		showError(api.errorMessage(error, t('Could not add {name}', { name: file.name })))
	} finally {
		state.uploads.splice(state.uploads.indexOf(upload), 1)
	}
}

/**
 * Set the cover image of a book
 *
 * @param {object} book the book
 * @param {File} file JPEG, PNG or WebP image
 * @return {Promise<object>} the changed book
 */
export async function setCover(book, file) {
	try {
		const changed = await api.setCover(book.id, file)
		replaceBook(changed)
		return changed
	} catch (error) {
		showError(api.errorMessage(error, t('Could not change the cover')))
		throw error
	}
}

/**
 * Change the details, shelf or tags of a book
 *
 * @param {number} id the book id
 * @param {object} changes the changed fields
 */
export async function updateBook(id, changes) {
	try {
		const book = await api.updateBook(id, changes)
		replaceBook(book)
		if ('shelf' in changes || 'tags' in changes || 'authors' in changes) {
			await loadLibrary()
		}
		return book
	} catch (error) {
		showError(api.errorMessage(error, t('Could not update the book')))
		throw error
	}
}

/**
 * Update the reading status, the "Up next" flag or the rating. The change is
 * shown right away and reverted if saving fails. Marking a book as read asks
 * for a rating.
 *
 * @param {object} book the book
 * @param {object} changes status, finishedAt, upNext and/or rating
 */
export async function updateReading(book, changes) {
	const previous = { status: book.status, finishedAt: book.finishedAt, upNext: book.upNext, rating: book.rating }
	const optimistic = { ...book }
	const justFinished = changes.status === STATUS_READ && book.status !== STATUS_READ
	if ('rating' in changes) {
		optimistic.rating = changes.rating
	}
	if ('status' in changes) {
		optimistic.status = changes.status
		optimistic.finishedAt = changes.status === STATUS_READ ? Math.floor(Date.now() / 1000) : null
		if (changes.status !== STATUS_UNREAD) {
			optimistic.upNext = null
		}
	}
	if ('finishedAt' in changes) {
		optimistic.finishedAt = changes.finishedAt
	}
	if ('upNext' in changes) {
		const max = Math.max(-1, ...upNextBooks.value.map((b) => b.upNext))
		optimistic.upNext = changes.upNext ? (book.upNext ?? max + 1) : null
	}
	replaceBook(optimistic)
	if (justFinished) {
		state.ratingBookId = book.id
	}
	try {
		replaceBook(await api.updateBook(book.id, changes))
	} catch (error) {
		replaceBook({ ...optimistic, ...previous })
		if (justFinished && state.ratingBookId === book.id) {
			state.ratingBookId = null
		}
		const fallback = 'rating' in changes ? t('Could not save the rating') : t('Could not save the reading status')
		showError(api.errorMessage(error, fallback))
	}
}

/** saving formats and links, by book: the changes made while a request is running */
const formatSaves = new Map()

/**
 * Combine two changes of formats and links into one
 *
 * @param {object|null} first the earlier changes
 * @param {object} second the later changes
 */
function mergeFormatChanges(first, second) {
	if (!first) {
		return second
	}
	const merged = { ...first, ...second }
	if (first.links || second.links) {
		// links of formats the later change removes would add them again
		const kept = Object.entries(first.links ?? {})
			.filter(([format, url]) => !url || !second.formats || second.formats.includes(format))
		merged.links = { ...Object.fromEntries(kept), ...second.links }
	}
	return merged
}

/**
 * Change the formats or links of a book. The change is shown right away and
 * saved in the background, as writing metadata.opf can take a moment. One
 * request per book runs at a time; the changes made meanwhile are sent
 * together afterwards. If saving fails, the book is loaded again as the
 * server has it.
 *
 * @param {object} book the book
 * @param {object} changes formats (list) and/or links (URL or null by format)
 */
export function updateFormats(book, changes) {
	replaceBook({ ...book, ...withFormatChanges(book, changes) })
	const running = formatSaves.get(book.id)
	if (running) {
		running.next = mergeFormatChanges(running.next, changes)
		return running.done
	}
	const save = { next: changes }
	formatSaves.set(book.id, save)
	save.done = (async () => {
		try {
			while (save.next) {
				const sending = save.next
				save.next = null
				const saved = await api.updateBook(book.id, sending)
				// with changes waiting, the answer would undo them on the screen
				if (!save.next) {
					replaceBook(saved)
				}
			}
		} catch (error) {
			showError(api.errorMessage(error, t('Could not update the book')))
			try {
				replaceBook(await api.getBook(book.id))
			} catch (reloadError) {
				logger.error('Could not load the book again', { error: reloadError })
			}
		} finally {
			formatSaves.delete(book.id)
		}
	})()
	return save.done
}

/**
 * Save a new order of the "Up next" list
 *
 * @param {number[]} ids book ids in the new order
 */
export async function reorderUpNext(ids) {
	ids.forEach((id, index) => {
		const book = booksById.value.get(id)
		if (book) {
			book.upNext = index
		}
	})
	try {
		await api.reorderUpNext(ids)
	} catch (error) {
		showError(api.errorMessage(error, t('Could not save the order')))
		await loadLibrary()
	}
}

/**
 * Move a book with its folder to the trash bin
 *
 * @param {object} book the book
 */
export async function deleteBook(book) {
	try {
		await api.deleteBook(book.id)
		state.books = state.books.filter((b) => b.id !== book.id)
		showSuccess(t('"{title}" was moved to the trash bin', { title: book.title }))
		await loadLibrary()
	} catch (error) {
		showError(api.errorMessage(error, t('Could not delete the book')))
	}
}

/**
 * @param {string} name name of the new shelf
 * @return {Promise<boolean>} whether the shelf was created
 */
export async function createShelf(name) {
	try {
		await api.createShelf(name)
		await loadLibrary()
		return true
	} catch (error) {
		showError(api.errorMessage(error, t('Could not create the shelf')))
		return false
	}
}

/**
 * @param {string} name current name of the shelf
 * @param {string} newName new name of the shelf
 * @return {Promise<boolean>} whether the shelf was renamed
 */
export async function renameShelf(name, newName) {
	try {
		await api.renameShelf(name, newName)
		await loadLibrary()
		return true
	} catch (error) {
		showError(api.errorMessage(error, t('Could not rename the shelf')))
		return false
	}
}

/**
 * @param {string} name name of the empty shelf to delete
 * @return {Promise<boolean>} whether the shelf was deleted
 */
export async function deleteShelf(name) {
	try {
		await api.deleteShelf(name)
		await loadLibrary()
		return true
	} catch (error) {
		showError(api.errorMessage(error, t('Could not delete the shelf')))
		return false
	}
}

/**
 * @param {string} path the new library folder, relative to the user's home
 */
export async function setLibraryPath(path) {
	try {
		await api.saveSettings(path)
		await loadLibrary()
		showSuccess(t('Library folder changed'))
	} catch (error) {
		showError(api.errorMessage(error, t('Could not change the library folder')))
	}
}
