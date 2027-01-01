/*!
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import BookCancelOutlineIcon from 'vue-material-design-icons/BookCancelOutline.vue'
import BookCheckOutlineIcon from 'vue-material-design-icons/BookCheckOutline.vue'
import BookOpenPageVariantOutlineIcon from 'vue-material-design-icons/BookOpenPageVariantOutline.vue'
import BookOutlineIcon from 'vue-material-design-icons/BookOutline.vue'
import { t } from './l10n.js'

export const STATUS_UNREAD = 'unread'
export const STATUS_READING = 'reading'
export const STATUS_READ = 'read'
export const STATUS_DNF = 'dnf'

/**
 * Reading states in the order they are shown in the UI
 */
export const STATUSES = [
	{ value: STATUS_UNREAD, label: t('Unread'), icon: BookOutlineIcon },
	{ value: STATUS_READING, label: t('Reading'), icon: BookOpenPageVariantOutlineIcon },
	{ value: STATUS_READ, label: t('Read'), icon: BookCheckOutlineIcon },
	{ value: STATUS_DNF, label: t('Didn\'t finish'), icon: BookCancelOutlineIcon },
]

export const statusInfo = (value) => STATUSES.find((status) => status.value === value) ?? STATUSES[0]

/**
 * The rating that is shown: only read books show their stars, a book read
 * again keeps its rating but doesn't show it until it is finished again
 *
 * @param {object} book the book
 * @return {number|null} 1-5 or null
 */
export const visibleRating = (book) => book.status === STATUS_READ && book.rating ? book.rating : null

/**
 * Who sees the user's rating of a book: the users they shared it with,
 * or the owner of a book shared with them, also after the share ended
 *
 * @param {object} book the book
 * @return {string} their names, empty if nobody
 */
export const ratingAudience = (book) => (book.sharedRatings ?? []).map((other) => other.displayName).join(', ')
