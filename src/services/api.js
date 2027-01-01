/*!
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { getCurrentUser } from '@nextcloud/auth'
import axios from '@nextcloud/axios'
import { generateOcsUrl, generateRemoteUrl, generateUrl } from '@nextcloud/router'

const url = (path) => generateOcsUrl('/apps/book_library/api/v1' + path)
const config = { headers: { 'OCS-APIRequest': 'true' } }
const data = (response) => response.data.ocs.data

/**
 * Extract the (translated) error message of a failed request
 *
 * @param {Error} error the axios error
 * @param {string} fallback message if the server didn't send one
 */
export function errorMessage(error, fallback) {
	return error?.response?.data?.ocs?.data?.message || fallback
}

export const fetchLibrary = async () => data(await axios.get(url('/library'), config))
export const indexLibrary = async () => data(await axios.post(url('/library/index'), {}, config))
export const organizeLibrary = async () => data(await axios.post(url('/library/organize'), {}, config))

/**
 * Upload an epub file into the library
 *
 * @param {File} file the epub file
 * @param {string|null} shelf shelf to put the book on, null for none
 * @param {(event: import("axios").AxiosProgressEvent) => void} onProgress called with the upload progress
 * @param {boolean} allowDuplicate add it even if the book is in the library already
 */
export async function uploadBook(file, shelf, onProgress, allowDuplicate = false) {
	const form = new FormData()
	form.append('book', file)
	if (shelf) {
		form.append('shelf', shelf)
	}
	if (allowDuplicate) {
		form.append('allowDuplicate', '1')
	}
	return data(await axios.post(url('/books'), form, { ...config, onUploadProgress: onProgress }))
}

/**
 * Add a paper book
 *
 * @param {object} fields title, authors, isbn, language, publisher, published, description and shelf
 */
export const createPaperBook = async (fields) => data(await axios.post(url('/books/paper'), fields, config))

/**
 * Add the EPUB file to a paper book
 *
 * @param {number} id the book id
 * @param {File} file the epub file
 * @param {(event: import("axios").AxiosProgressEvent) => void} onProgress called with the upload progress
 */
export async function addEpub(id, file, onProgress) {
	const form = new FormData()
	form.append('book', file)
	return data(await axios.post(url(`/books/${id}/epub`), form, { ...config, onUploadProgress: onProgress }))
}

/**
 * Set the cover image of a book
 *
 * @param {number} id the book id
 * @param {File} file JPEG, PNG or WebP image
 */
export async function setCover(id, file) {
	const form = new FormData()
	form.append('cover', file)
	return data(await axios.post(url(`/books/${id}/cover`), form, config))
}

export const getBook = async (id) => data(await axios.get(url(`/books/${id}`), config))

export const updateBook = async (id, changes) => data(await axios.put(url(`/books/${id}`), changes, config))
export const reorderUpNext = async (ids) => axios.put(url('/upnext'), { ids }, config)
export const deleteBook = async (id) => axios.delete(url(`/books/${id}`), config)

export const fetchNotes = async (id) => data(await axios.get(url(`/books/${id}/notes`), config)).content
export const saveNotes = async (id, content) => axios.put(url(`/books/${id}/notes`), { content }, config)

export const fetchHighlights = async (id) => data(await axios.get(url(`/books/${id}/highlights`), config)).content
export const saveHighlights = async (id, content) => axios.put(url(`/books/${id}/highlights`), { content }, config)

/**
 * The highlight services, e.g. the PocketBook cloud, and the connected accounts
 *
 * @return {Promise<object[]>} the services
 */
export const fetchHighlightProviders = async () => data(await axios.get(url('/highlight-sync'), config)).providers

/**
 * Connect an account of a highlight service
 *
 * @param {string} provider id of the service
 * @param {object} values values of the service's fields, e.g. email and password
 * @return {Promise<object>} the service with the connected account
 */
export const connectHighlightProvider = async (provider, values) => data(await axios.post(url(`/highlight-sync/${encodeURIComponent(provider)}`), { values }, config))

/**
 * Disconnect the account of a highlight service
 *
 * @param {string} provider id of the service
 * @return {Promise<object>} the service without account
 */
export const disconnectHighlightProvider = async (provider) => data(await axios.delete(url(`/highlight-sync/${encodeURIComponent(provider)}`), config))

/**
 * Import the new highlights of a book from a highlight service
 *
 * @param {number} id the book id
 * @param {string} provider id of the service
 * @param {string|null} remoteId the book in the service the user chose, null to find it
 * @return {Promise<object>} status "synced" with the number added, or "choose" with the candidates
 */
export const syncHighlights = async (id, provider, remoteId = null) => data(await axios.post(url(`/books/${id}/highlights/sync`), { provider, remoteId }, config))

/**
 * The user's e-readers and the address books are sent from
 *
 * @return {Promise<{ereaders: object[], sender: string}>}
 */
export const fetchEreaders = async () => data(await axios.get(url('/ereaders'), config))

/**
 * Replace the user's e-readers
 *
 * @param {object[]} ereaders all e-readers: id (for existing ones), name and email
 * @return {Promise<{ereaders: object[], sender: string}>}
 */
export const saveEreaders = async (ereaders) => data(await axios.put(url('/ereaders'), { ereaders }, config))

/**
 * Send the EPUB file of a book to an e-reader by email
 *
 * @param {number} id the book id
 * @param {string} ereader id of the e-reader
 */
export const sendToEreader = async (id, ereader) => data(await axios.post(url(`/books/${id}/send`), { ereader }, config))

/**
 * The users a book is shared with
 *
 * @param {number} id the book
 * @return {Promise<Array<{id: string, userId: string, displayName: string, accepted: boolean}>>}
 */
export const fetchShares = async (id) => data(await axios.get(url(`/books/${id}/shares`), config)).shares

/**
 * Share a book with a user
 *
 * @param {number} id the book
 * @param {string} userId the user
 */
export const shareBook = async (id, userId) => data(await axios.post(url(`/books/${id}/shares`), { userId }, config)).share

export const unshareBook = async (id, shareId) => axios.delete(url(`/books/${id}/shares/${shareId}`), config)

/**
 * Search the users a file can be shared with, with the search of the
 * Files app, so the sharing settings of the admin apply
 *
 * @param {string} search the search term
 * @return {Promise<Array<{userId: string, displayName: string, subname: string}>>}
 */
export async function searchShareRecipients(search) {
	const response = await axios.get(generateOcsUrl('/apps/files_sharing/api/v1/sharees'), {
		...config,
		params: { search, itemType: 'file', shareType: [0], perPage: 20, lookup: false },
	})
	const result = response.data.ocs.data
	return [...(result.exact?.users ?? []), ...(result.users ?? [])].map((user) => ({
		userId: user.value.shareWith,
		displayName: user.label,
		subname: user.shareWithDisplayNameUnique ?? '',
	}))
}

export const createShelf = async (name) => axios.post(url('/shelves'), { name }, config)
export const renameShelf = async (name, newName) => axios.put(url('/shelves'), { name, newName }, config)
export const deleteShelf = async (name) => axios.delete(url('/shelves'), { ...config, params: { name } })

export const saveSettings = async (libraryPath) => data(await axios.put(url('/settings'), { libraryPath }, config))

/**
 * Search the online catalogs for books
 *
 * @param {string} query title and author, or an ISBN
 * @return {Promise<object[]>} the books found
 */
export const searchOnline = async (query) => data(await axios.get(url('/lookup'), { ...config, params: { query } })).results

/**
 * URL of a cover found by the online search, downloaded by the server
 *
 * @param {string} reference the candidate's cover reference
 */
export const lookupCoverUrl = (reference) => generateUrl('/apps/book_library/lookup/cover/{reference}', { reference })

/**
 * Download a cover found by the online search
 *
 * @param {string} reference the candidate's cover reference
 * @return {Promise<File>} the image
 */
export async function fetchLookupCover(reference) {
	const response = await axios.get(lookupCoverUrl(reference), { responseType: 'blob' })
	const type = response.data.type
	const extension = { 'image/png': 'png', 'image/webp': 'webp' }[type] ?? 'jpg'
	return new File([response.data], `cover.${extension}`, { type })
}

/**
 * Change the settings of the online search (admins only)
 *
 * @param {boolean} enabled whether users can search online
 * @param {string|null} googleBooksKey the API key, empty to remove it, null to keep it
 */
export const saveLookupSettings = async (enabled, googleBooksKey = null) => data(await axios.put(url('/settings/lookup'), { enabled, googleBooksKey }, config))

export const coverUrl = (book) => generateUrl('/apps/book_library/cover/{id}?v={v}', { id: book.id, v: book.coverVersion })

const encodePath = (path) => path.split('/').map(encodeURIComponent).join('/')

export const downloadUrl = (book) => generateRemoteUrl('dav') + '/files/' + encodeURIComponent(getCurrentUser().uid) + encodePath(`${book.path}/${book.fileName}`)

export const filesAppUrl = (book) => generateUrl('/apps/files/files/{id}?dir={dir}', { id: book.id, dir: book.path })
