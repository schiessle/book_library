<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcAppSidebar
		v-model:active="activeTab"
		:name="book.title"
		:subname="book.author || t('Unknown author')"
		class="book-sidebar"
		@close="$emit('close')">
		<template v-if="book.hasCover" #header>
			<BookCover :book="book" class="book-sidebar__cover" />
		</template>
		<template #subname>
			<AuthorLinks :authors="book.authors" :placeholder="t('Unknown author')" />
		</template>
		<template #secondary-actions>
			<NcActionButton closeAfterClick @click="startEditing">
				<template #icon>
					<PencilOutlineIcon :size="20" />
				</template>
				{{ t('Edit details') }}
			</NcActionButton>
			<NcActionLink :href="filesUrl">
				<template #icon>
					<FolderOutlineIcon :size="20" />
				</template>
				{{ t('Show in Files') }}
			</NcActionLink>
			<NcActionLink :href="download" :download="book.fileName">
				<template #icon>
					<DownloadIcon :size="20" />
				</template>
				{{ t('Download') }}
			</NcActionLink>
			<NcActionButton closeAfterClick @click="confirmDelete = true">
				<template #icon>
					<DeleteIcon :size="20" />
				</template>
				{{ t('Delete') }}
			</NcActionButton>
		</template>

		<NcAppSidebarTab id="details" :name="t('Details')" :order="1">
			<template #icon>
				<InformationOutlineIcon :size="20" />
			</template>

			<div class="book-details">
				<section v-if="editing" class="book-details__edit" :aria-label="t('Edit details')">
					<NcTextField
						ref="titleField"
						v-model="title"
						:label="t('Title')"
						:showTrailingButton="title !== book.title"
						trailingButtonIcon="arrowEnd"
						:trailingButtonLabel="t('Save title')"
						@trailingButtonClick="saveField('title')"
						@keydown.enter="saveField('title')" />

					<NcSelect
						:modelValue="authorNames"
						:options="authorOptions"
						:inputLabel="t('Authors')"
						:placeholder="t('Add authors')"
						:multiple="true"
						:taggable="true"
						:pushTags="true"
						keepOpen
						:loading="saving === 'authors'"
						@update:modelValue="onAuthorsChange" />

					<NcButton class="book-details__edit-done" variant="primary" @click="stopEditing">
						<template #icon>
							<CheckIcon :size="20" />
						</template>
						{{ t('Done') }}
					</NcButton>
				</section>

				<NcRadioGroup
					:modelValue="book.status"
					:label="t('Reading status: {status}', { status: currentStatus.label })"
					class="book-details__status"
					@update:modelValue="onStatusChange">
					<NcRadioGroupButton
						v-for="status in statuses"
						:key="status.value"
						:value="status.value"
						:aria-label="status.label"
						:title="status.label">
						<template #icon>
							<component :is="status.icon" :size="20" />
						</template>
					</NcRadioGroupButton>
				</NcRadioGroup>

				<NcDateTimePickerNative
					v-if="isRead"
					:modelValue="finishedDate"
					type="date"
					:label="t('Finished on')"
					:max="today"
					@update:modelValue="onFinishedChange" />

				<div v-if="isRead" class="book-details__rating">
					<span class="book-details__rating-label">{{ t('Your rating') }}</span>
					<StarRating
						:modelValue="book.rating"
						:size="24"
						:label="t('Your rating')"
						@update:modelValue="rating => onRatingChange(rating)" />
					<NcButton
						v-if="book.rating"
						variant="tertiary"
						:aria-label="t('Remove rating')"
						:title="t('Remove rating')"
						@click="onRatingChange(null)">
						<template #icon>
							<CloseIcon :size="20" />
						</template>
					</NcButton>
				</div>

				<NcButton
					v-if="isUnread || inUpNext"
					:variant="inUpNext ? 'secondary' : 'primary'"
					wide
					@click="toggleUpNext">
					<template #icon>
						<BookmarkIcon v-if="inUpNext" :size="20" />
						<BookmarkOutlineIcon v-else :size="20" />
					</template>
					{{ inUpNext ? t('Remove from Up next') : t('Add to Up next') }}
				</NcButton>
				<p v-if="inUpNext" class="book-details__hint">
					{{ t('Position {position} in Up next', { position: upNextPosition }) }}
				</p>

				<NcSelect
					:modelValue="shelfOption"
					:options="shelfOptions"
					:inputLabel="t('Shelf')"
					:clearable="false"
					:loading="saving === 'shelf'"
					:taggable="true"
					:createOption="label => ({ value: label, label })"
					@update:modelValue="onShelfChange" />

				<NcSelect
					:modelValue="tagNames"
					:options="tagOptions"
					:inputLabel="t('Tags')"
					:placeholder="t('Add tags')"
					:multiple="true"
					:taggable="true"
					:pushTags="true"
					keepOpen
					:loading="saving === 'tags'"
					@update:modelValue="onTagsChange" />

				<template v-if="book.description">
					<h3>{{ t('Description') }}</h3>
					<p class="book-details__description">
						{{ book.description }}
					</p>
				</template>

				<p v-if="publication.length" class="book-details__publication">
					<template v-for="(item, index) in publication" :key="item.label">
						<span v-if="index > 0" aria-hidden="true"> · </span>
						<span :title="item.title">
							<span class="hidden-visually">{{ item.label }}: </span>{{ item.value }}
						</span>
					</template>
				</p>

				<section v-for="other in moreByAuthors" :key="other.key" class="book-details__more">
					<div class="book-details__more-header">
						<h3>{{ t('More by {author}', { author: other.name }) }}</h3>
						<NcButton variant="tertiary" :to="{ name: 'author', params: { author: other.name } }">
							{{ t('Show all') }}
						</NcButton>
					</div>
					<BookGrid :books="other.books" row class="book-details__more-books" />
				</section>

				<section class="book-details__file">
					<NcButton
						variant="tertiary"
						alignment="start"
						wide
						:aria-expanded="showFileDetails ? 'true' : 'false'"
						aria-controls="book-details-file-info"
						@click="toggleFileDetails">
						<template #icon>
							<ChevronDownIcon v-if="showFileDetails" :size="20" />
							<ChevronRightIcon v-else :size="20" />
						</template>
						{{ t('File details') }}
					</NcButton>
					<dl v-show="showFileDetails" id="book-details-file-info" class="book-details__info">
						<template v-for="item in fileInfo" :key="item.label">
							<dt>{{ item.label }}</dt>
							<dd>{{ item.value }}</dd>
						</template>
					</dl>
				</section>
			</div>
		</NcAppSidebarTab>

		<NcAppSidebarTab id="notes" :name="t('Notes')" :order="2">
			<template #icon>
				<NoteTextOutlineIcon :size="20" />
			</template>
			<BookNotes :book="book" />
		</NcAppSidebarTab>

		<NcDialog
			v-model:open="confirmDelete"
			:name="t('Delete book')"
			:message="t('The folder &quot;{folder}&quot; including the book, its notes and all other files in it will be moved to the trash bin.', { folder: book.folderName })"
			:buttons="deleteButtons" />
	</NcAppSidebar>
</template>

<script>
import { formatFileSize } from '@nextcloud/files'
import { getLanguage } from '@nextcloud/l10n'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActionLink from '@nextcloud/vue/components/NcActionLink'
import NcAppSidebar from '@nextcloud/vue/components/NcAppSidebar'
import NcAppSidebarTab from '@nextcloud/vue/components/NcAppSidebarTab'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcRadioGroup from '@nextcloud/vue/components/NcRadioGroup'
import NcRadioGroupButton from '@nextcloud/vue/components/NcRadioGroupButton'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import BookmarkIcon from 'vue-material-design-icons/Bookmark.vue'
import BookmarkOutlineIcon from 'vue-material-design-icons/BookmarkOutline.vue'
import CheckIcon from 'vue-material-design-icons/Check.vue'
import ChevronDownIcon from 'vue-material-design-icons/ChevronDown.vue'
import ChevronRightIcon from 'vue-material-design-icons/ChevronRight.vue'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import DownloadIcon from 'vue-material-design-icons/Download.vue'
import FolderOutlineIcon from 'vue-material-design-icons/FolderOutline.vue'
import InformationOutlineIcon from 'vue-material-design-icons/InformationOutline.vue'
import NoteTextOutlineIcon from 'vue-material-design-icons/NoteTextOutline.vue'
import PencilOutlineIcon from 'vue-material-design-icons/PencilOutline.vue'
import AuthorLinks from './AuthorLinks.vue'
import BookCover from './BookCover.vue'
import BookGrid from './BookGrid.vue'
import BookNotes from './BookNotes.vue'
import StarRating from './StarRating.vue'
import { authorKey } from '../authors.js'
import { t } from '../l10n.js'
import { downloadUrl, filesAppUrl } from '../services/api.js'
import { STATUS_READ, STATUS_UNREAD, STATUSES, statusInfo } from '../status.js'
import { authors, authorsByKey, deleteBook, state, updateBook, updateReading, upNextBooks } from '../store.js'

const NO_SHELF = ''
const MORE_LIMIT = 10
const FILE_DETAILS_KEY = 'ebook_library.sidebar.fileDetails'

/**
 *
 */
function loadFileDetailsOpen() {
	try {
		return localStorage.getItem(FILE_DETAILS_KEY) === 'open'
	} catch {
		return false
	}
}

/**
 * Language name in the user's language without the region, e.g. "de-DE" → "German"; the code if unknown
 *
 * @param {string} code language code, e.g. "de-DE"
 */
function languageName(code) {
	try {
		return new Intl.DisplayNames([getLanguage()], { type: 'language' }).of(code.split(/[-_]/)[0]) ?? code
	} catch {
		return code
	}
}

export default {
	name: 'BookSidebar',

	components: {
		BookCover,
		AuthorLinks,
		BookGrid,
		BookNotes,
		BookmarkIcon,
		BookmarkOutlineIcon,
		CheckIcon,
		CloseIcon,
		ChevronDownIcon,
		ChevronRightIcon,
		NcButton,
		NcDateTimePickerNative,
		NcRadioGroup,
		NcRadioGroupButton,
		DeleteIcon,
		DownloadIcon,
		FolderOutlineIcon,
		InformationOutlineIcon,
		NcActionButton,
		NcActionLink,
		NcAppSidebar,
		NcAppSidebarTab,
		NcDialog,
		NcSelect,
		NcTextField,
		NoteTextOutlineIcon,
		PencilOutlineIcon,
		StarRating,
	},

	props: {
		book: {
			type: Object,
			required: true,
		},
	},

	emits: ['close'],

	data() {
		return {
			activeTab: 'details',
			title: this.book.title,
			saving: null,
			confirmDelete: false,
			editing: false,
			showFileDetails: loadFileDetailsOpen(),
			statuses: STATUSES,
			today: new Date(),
		}
	},

	computed: {
		isRead() {
			return this.book.status === STATUS_READ
		},

		isUnread() {
			return this.book.status === STATUS_UNREAD
		},

		download() {
			return downloadUrl(this.book)
		},

		filesUrl() {
			return filesAppUrl(this.book)
		},

		shelfOptions() {
			return [
				{ value: NO_SHELF, label: t('Not on a shelf') },
				...state.shelves.map((shelf) => ({ value: shelf.name, label: shelf.name })),
			]
		},

		shelfOption() {
			const value = this.book.shelf ?? NO_SHELF
			return this.shelfOptions.find((option) => option.value === value) ?? { value, label: value }
		},

		currentStatus() {
			return statusInfo(this.book.status)
		},

		inUpNext() {
			return this.book.upNext !== null && this.book.upNext !== undefined
		},

		finishedDate() {
			return this.book.finishedAt ? new Date(this.book.finishedAt * 1000) : null
		},

		authorNames() {
			return this.book.authors.map((author) => author.name)
		},

		authorOptions() {
			return authors.value.map((author) => author.name)
		},

		upNextPosition() {
			return upNextBooks.value.findIndex((book) => book.id === this.book.id) + 1
		},

		/** other books of each author of this book */
		moreByAuthors() {
			return this.book.authors
				.map((author) => authorsByKey.value.get(authorKey(author.name)))
				.filter(Boolean)
				.map((entry) => ({
					key: entry.key,
					name: entry.name,
					books: entry.books.filter((book) => book.id !== this.book.id).slice(0, MORE_LIMIT),
				}))
				.filter((entry) => entry.books.length > 0)
		},

		tagNames() {
			return this.book.tags.map((tag) => tag.name)
		},

		tagOptions() {
			return state.availableTags.map((tag) => tag.name)
		},

		/** publisher, year and language as one compact line */
		publication() {
			const published = this.book.published?.substring(0, 10)
			return [
				{ label: t('Publisher'), value: this.book.publisher, title: t('Publisher') },
				{ label: t('Published'), value: published?.substring(0, 4), title: t('Published: {date}', { date: published }) },
				{ label: t('Language'), value: this.book.language && languageName(this.book.language), title: t('Language') },
			].filter((item) => item.value)
		},

		fileInfo() {
			return [
				{ label: t('Added'), value: new Date(this.book.addedAt * 1000).toLocaleDateString() },
				{ label: t('File'), value: this.book.fileName },
				{ label: t('Size'), value: formatFileSize(this.book.size) },
				{ label: t('Folder'), value: this.book.path },
			].filter((item) => item.value)
		},

		deleteButtons() {
			return [
				{ label: t('Cancel'), callback: () => {} },
				{ label: t('Delete'), variant: 'error', callback: () => deleteBook(this.book) },
			]
		},
	},

	watch: {
		'book.id': function() {
			this.confirmDelete = false
			this.editing = false
		},

		'book.title': function(title) {
			this.title = title
		},
	},

	methods: {
		startEditing() {
			this.activeTab = 'details'
			this.title = this.book.title
			this.editing = true
			this.$nextTick(() => this.$refs.titleField?.focus())
		},

		stopEditing() {
			this.saveField('title')
			this.editing = false
		},

		toggleFileDetails() {
			this.showFileDetails = !this.showFileDetails
			try {
				localStorage.setItem(FILE_DETAILS_KEY, this.showFileDetails ? 'open' : 'closed')
			} catch {
				// storage unavailable: the choice just isn't remembered
			}
		},

		async save(field, changes) {
			this.saving = field
			try {
				await updateBook(this.book.id, changes)
			} catch {
				// error is shown by the store
			} finally {
				this.saving = null
			}
		},

		onShelfChange(option) {
			if (!option || option.value === (this.book.shelf ?? NO_SHELF)) {
				return
			}
			this.save('shelf', { shelf: option.value || null })
		},

		onStatusChange(status) {
			if (status && status !== this.book.status) {
				updateReading(this.book, { status })
			}
		},

		onFinishedChange(date) {
			if (date instanceof Date && !isNaN(date)) {
				// noon, so the day doesn't shift in other time zones
				const noon = new Date(date.getFullYear(), date.getMonth(), date.getDate(), 12)
				updateReading(this.book, { finishedAt: Math.floor(noon.getTime() / 1000) })
			}
		},

		onRatingChange(rating) {
			if (rating !== this.book.rating) {
				updateReading(this.book, { rating })
			}
		},

		toggleUpNext() {
			updateReading(this.book, { upNext: !this.inUpNext })
		},

		onAuthorsChange(names) {
			this.save('authors', { authors: names.map((name) => name.trim()).filter(Boolean) })
		},

		onTagsChange(names) {
			this.save('tags', { tags: names.map((name) => name.trim()).filter(Boolean) })
		},

		saveField(field) {
			const value = this[field].trim()
			const current = this.book[field] ?? ''
			if (value === current) {
				return
			}
			if (field === 'title' && value === '') {
				this.title = this.book.title
				return
			}
			this.save(field, { [field]: value })
		},
	},
}
</script>

<style scoped>
.book-details {
	display: flex;
	flex-direction: column;
	gap: calc(2 * var(--default-grid-baseline));
	padding: var(--default-grid-baseline) 0;
}

.book-details__edit {
	display: flex;
	flex-direction: column;
	gap: calc(2 * var(--default-grid-baseline));
	padding: calc(2 * var(--default-grid-baseline));
	border-radius: var(--border-radius-large);
	background-color: var(--color-background-hover);
}

.book-details__edit-done {
	align-self: flex-end;
}

.book-details__rating {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 0 var(--default-grid-baseline);
}

.book-details__rating-label {
	margin-inline-end: auto;
	font-weight: bold;
}

.book-details__hint {
	margin-top: calc(-1 * var(--default-grid-baseline));
	color: var(--color-text-maxcontrast);
	text-align: center;
}

.book-details__publication {
	color: var(--color-text-maxcontrast);
}

.book-details__file {
	margin-top: var(--default-grid-baseline);
}

.book-details__info {
	display: grid;
	grid-template-columns: max-content 1fr;
	gap: var(--default-grid-baseline) calc(3 * var(--default-grid-baseline));
	margin-top: var(--default-grid-baseline);
	padding-inline-start: calc(2 * var(--default-grid-baseline));
}

.book-details__info dt {
	color: var(--color-text-maxcontrast);
}

.book-details__info dd {
	overflow-wrap: anywhere;
}

.book-details h3 {
	margin: var(--default-grid-baseline) 0 0;
	font-size: 1em;
	font-weight: bold;
}

.book-details__description {
	white-space: pre-line;
	color: var(--color-main-text);
}

h3 + .book-details__description {
	margin-top: 0;
}

.book-details__more-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: var(--default-grid-baseline);
}

.book-details__more-header h3 {
	margin: 0;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.book-details .book-details__more-books {
	--book-width: 124px; /* wide enough for the status badge and the star rating side by side */
}

/* the cover is shown as a book like in the lists: centered, with space around it */
.book-sidebar :deep(.app-sidebar-header__figure) {
	display: flex;
	justify-content: center;
	box-sizing: border-box;
	/* taller than the default 250px so the cover is large enough to recognize */
	height: 320px;
	max-height: 320px;
	padding: calc(4 * var(--default-grid-baseline)) 0 calc(2 * var(--default-grid-baseline));
	background-image: none !important;
}

.book-sidebar__cover {
	width: auto;
	height: 100%;
}
</style>
