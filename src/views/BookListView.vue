<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="library-view">
		<div class="library-view__header">
			<h2>{{ heading }}</h2>
			<div class="library-view__tools">
				<NcTextField
					v-model="filter"
					:label="t('Filter by title or author')"
					:showTrailingButton="filter !== ''"
					:trailingButtonLabel="t('Clear filter')"
					@trailingButtonClick="filter = ''">
					<template #icon>
						<MagnifyIcon :size="20" />
					</template>
				</NcTextField>
				<NcActions :aria-label="sortLabel" :title="sortLabel">
					<template #icon>
						<span class="sort-icon">
							<SortVariantIcon :size="20" />
							<span class="sort-icon__badge">
								<component :is="activeSortOption.icon" :size="18" />
							</span>
						</span>
					</template>
					<NcActionRadio
						v-for="option in sortOptions"
						:key="option.value"
						v-model="sort"
						name="book-library-sort"
						:value="option.value">
						{{ option.label }}
					</NcActionRadio>
				</NcActions>
			</div>
		</div>

		<NcRadioGroup
			v-if="showStatusFilter"
			v-model="statusFilter"
			class="library-view__status"
			:label="t('Reading status')"
			hideLabel>
			<NcRadioGroupButton value="" :label="t('All')" />
			<NcRadioGroupButton
				v-for="status in statuses"
				:key="status.value"
				:value="status.value"
				:label="status.label" />
		</NcRadioGroup>

		<UploadProgress />

		<NcEmptyContent v-if="!state.loaded && state.loading" :name="t('Loading your library …')">
			<template #icon>
				<NcLoadingIcon />
			</template>
		</NcEmptyContent>
		<NcEmptyContent
			v-else-if="books.length === 0"
			:name="filter || statusFilter ? t('No books match your filter') : t('No books here yet')"
			:description="emptyDescription">
			<template #icon>
				<BookshelfIcon />
			</template>
			<template v-if="!filter && $route.name === 'shelf'" #action>
				<div class="empty-actions">
					<NcButton variant="primary" @click="openUploadPicker">
						<template #icon>
							<UploadIcon :size="20" />
						</template>
						{{ t('Upload EPUB files') }}
					</NcButton>
					<NcButton @click="openAddPaperBook">
						<template #icon>
							<BookPlusOutlineIcon :size="20" />
						</template>
						{{ t('Add paper book') }}
					</NcButton>
				</div>
			</template>
		</NcEmptyContent>
		<BookGrid v-else :books="books" />
	</div>
</template>

<script>
import NcActionRadio from '@nextcloud/vue/components/NcActionRadio'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcRadioGroup from '@nextcloud/vue/components/NcRadioGroup'
import NcRadioGroupButton from '@nextcloud/vue/components/NcRadioGroupButton'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import AccountOutlineIcon from 'vue-material-design-icons/AccountOutline.vue'
import BookPlusOutlineIcon from 'vue-material-design-icons/BookPlusOutline.vue'
import BookshelfIcon from 'vue-material-design-icons/Bookshelf.vue'
import CalendarCheckOutlineIcon from 'vue-material-design-icons/CalendarCheckOutline.vue'
import CalendarPlusOutlineIcon from 'vue-material-design-icons/CalendarPlusOutline.vue'
import FormatLetterCaseIcon from 'vue-material-design-icons/FormatLetterCase.vue'
import MagnifyIcon from 'vue-material-design-icons/Magnify.vue'
import SortVariantIcon from 'vue-material-design-icons/SortVariant.vue'
import StarOutlineIcon from 'vue-material-design-icons/StarOutline.vue'
import UploadIcon from 'vue-material-design-icons/Upload.vue'
import BookGrid from '../components/BookGrid.vue'
import UploadProgress from '../components/UploadProgress.vue'
import { authorKey, authorSortName } from '../authors.js'
import { FORMATS } from '../formats.js'
import { t } from '../l10n.js'
import { STATUS_DNF, STATUS_READ, STATUS_READING, STATUSES, visibleRating } from '../status.js'
import { authorsByKey, state } from '../store.js'

/** views which show the books of a single reading status */
const STATUS_ROUTES = {
	reading: STATUS_READING,
	read: STATUS_READ,
	dnf: STATUS_DNF,
}

const defaultSort = (route) => ({ recent: 'added', read: 'finished' })[route] ?? 'title'

// The last chosen sort is remembered per kind of view (all shelves share one setting)
const sortStorageKey = (route) => `book_library.sort.${route}`

/**
 * The sort order last chosen for this list
 *
 * @param {object} route the current route
 */
function loadSort(route) {
	try {
		return localStorage.getItem(sortStorageKey(route)) ?? defaultSort(route)
	} catch {
		return defaultSort(route)
	}
}

/**
 * Remember the sort order of this list, the default isn't stored
 *
 * @param {object} route the current route
 * @param {string} sort the chosen sort order
 */
function saveSort(route, sort) {
	try {
		if (sort === defaultSort(route)) {
			localStorage.removeItem(sortStorageKey(route))
		} else {
			localStorage.setItem(sortStorageKey(route), sort)
		}
	} catch {
		// storage unavailable (private mode): the choice just isn't remembered
	}
}

const compare = (a, b) => (a ?? '').localeCompare(b ?? '', undefined, { numeric: true, sensitivity: 'base' })

const firstAuthorSortName = (book) => book.authors?.length ? authorSortName(book.authors[0]) : null

const sorters = {
	title: (a, b) => compare(a.title, b.title),
	author: (a, b) => compare(firstAuthorSortName(a), firstAuthorSortName(b)) || compare(a.title, b.title),
	added: (a, b) => b.addedAt - a.addedAt,
	finished: (a, b) => (b.finishedAt ?? 0) - (a.finishedAt ?? 0) || compare(a.title, b.title),
	// best first, books without a (visible) rating at the end
	rating: (a, b) => (visibleRating(b) ?? 0) - (visibleRating(a) ?? 0) || compare(a.title, b.title),
}

/** lists in which no book can show a rating */
const NO_RATING_ROUTES = ['reading', 'dnf']

export default {
	name: 'BookListView',

	components: {
		BookGrid,
		BookshelfIcon,
		MagnifyIcon,
		NcActionRadio,
		NcActions,
		NcButton,
		NcEmptyContent,
		NcLoadingIcon,
		NcRadioGroup,
		NcRadioGroupButton,
		NcTextField,
		SortVariantIcon,
		BookPlusOutlineIcon,
		UploadIcon,
		UploadProgress,
	},

	inject: ['openUploadPicker', 'openAddPaperBook'],

	props: {
		shelf: {
			type: String,
			default: null,
		},

		tagId: {
			type: String,
			default: null,
		},

		author: {
			type: String,
			default: null,
		},

		format: {
			type: String,
			default: null,
		},
	},

	setup() {
		return { state }
	},

	data() {
		return {
			filter: '',
			statusFilter: '',
			statuses: STATUSES,
			sort: loadSort(this.$route.name),
		}
	},

	computed: {
		authorEntry() {
			return this.author ? authorsByKey.value.get(authorKey(this.author)) ?? null : null
		},

		tag() {
			return state.tags.find((tag) => tag.id === this.tagId) ?? null
		},

		formatEntry() {
			return FORMATS.find((format) => format.value === this.format) ?? null
		},

		sortOptions() {
			const options = [
				{ value: 'title', label: t('Sort by title'), name: t('Title'), icon: FormatLetterCaseIcon },
				{ value: 'author', label: t('Sort by author'), name: t('Author'), icon: AccountOutlineIcon },
				{ value: 'added', label: t('Recently added first'), name: t('Recently added'), icon: CalendarPlusOutlineIcon },
			]
			if (this.$route.name === 'read') {
				options.push({ value: 'finished', label: t('Recently finished first'), name: t('Recently finished'), icon: CalendarCheckOutlineIcon })
			}
			if (!NO_RATING_ROUTES.includes(this.$route.name)) {
				options.push({ value: 'rating', label: t('Best rated first'), name: t('Rating'), icon: StarOutlineIcon })
			}
			return options
		},

		// The sort in use: a remembered value that doesn't apply to this view falls back to the default
		activeSortOption() {
			return this.sortOptions.find((option) => option.value === this.sort)
				?? this.sortOptions.find((option) => option.value === defaultSort(this.$route.name))
		},

		sortLabel() {
			return t('Sort books (current: {sort})', { sort: this.activeSortOption.name })
		},

		showStatusFilter() {
			return !(this.$route.name in STATUS_ROUTES)
		},

		heading() {
			switch (this.$route.name) {
				case 'reading':
					return t('Reading')
				case 'read':
					return t('Read')
				case 'dnf':
					return t('Didn\'t finish')
				case 'recent':
					return t('Recently added')
				case 'unshelved':
					return t('Not on a shelf')
				case 'shelf':
					return this.shelf
				case 'tag':
					return this.tag?.name ?? t('Tag')
				case 'format':
					return this.formatEntry?.name ?? this.format
				case 'author':
					return this.authorEntry?.name ?? this.author
				default:
					return t('All books')
			}
		},

		emptyDescription() {
			if (this.filter) {
				return ''
			}
			switch (this.$route.name) {
				case 'shelf':
					return t('Add books or move existing books to this shelf from their details.')
				case 'reading':
					return t('Set a book to "Reading" in its details to see it here.')
				case 'read':
					return t('Books you mark as read show up here, newest first.')
			}
			if (this.statusFilter) {
				return t('No books with this reading status here.')
			}
			return ''
		},

		books() {
			let books = state.books
			switch (this.$route.name) {
				case 'unshelved':
					books = books.filter((book) => book.shelf === null)
					break
				case 'shelf':
					books = books.filter((book) => book.shelf === this.shelf)
					break
				case 'tag':
					books = books.filter((book) => book.tags.some((tag) => tag.id === this.tagId))
					break
				case 'format':
					books = books.filter((book) => book.formats.includes(this.format))
					break
				case 'author':
					books = this.authorEntry?.books ?? []
					break
			}

			const status = STATUS_ROUTES[this.$route.name] ?? this.statusFilter
			if (status) {
				books = books.filter((book) => book.status === status)
			}

			const filter = this.filter.trim().toLocaleLowerCase()
			if (filter) {
				books = books.filter((book) => `${book.title} ${book.author ?? ''}`.toLocaleLowerCase().includes(filter))
			}
			return [...books].sort(sorters[this.activeSortOption.value])
		},
	},

	watch: {
		sort(sort) {
			saveSort(this.$route.name, sort)
		},

		'$route.name': function(name) {
			this.sort = loadSort(name)
			this.statusFilter = ''
		},

		'$route.params': function() {
			this.filter = ''
		},
	},
}
</script>

<style scoped>
.empty-actions {
	display: flex;
	flex-wrap: wrap;
	justify-content: center;
	gap: calc(2 * var(--default-grid-baseline));
}

.library-view {
	padding: calc(2 * var(--default-grid-baseline)) calc(4 * var(--default-grid-baseline));
	padding-inline-start: calc(var(--default-clickable-area) + 4 * var(--default-grid-baseline));
}

.library-view__header {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: calc(2 * var(--default-grid-baseline));
	min-height: var(--default-clickable-area);
	margin-bottom: calc(4 * var(--default-grid-baseline));
}

.library-view__header h2 {
	margin: 0;
	font-size: 1.25em;
}

.library-view__status {
	margin-bottom: calc(3 * var(--default-grid-baseline));
	max-width: 600px;
}

.sort-icon {
	position: relative;
	display: flex;
	/* shift the sort lines up and to the start so the badge doesn't overlap them */
	transform: translate(-2px, -2px);
}

/* small marker in the corner of the sort icon showing the active sort */
.sort-icon__badge {
	position: absolute;
	inset-inline-end: -9px;
	bottom: -8px;
	display: flex;
	color: var(--color-main-text);
}

.library-view__tools {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline);
	width: min(100%, 360px);
}
</style>
