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
		:class="{ 'book-sidebar--small-cover': smallCover }"
		@figureClick="toggleCover"
		@close="$emit('close')">
		<template v-if="book.hasCover" #header>
			<BookCover :book="book" class="book-sidebar__cover" />
		</template>
		<template #subname>
			<AuthorLinks :authors="book.authors" :placeholder="t('Unknown author')" />
		</template>
		<template #secondary-actions>
			<NcActionButton closeAfterClick @click="editing = true">
				<template #icon>
					<PencilOutlineIcon :size="20" />
				</template>
				{{ t('Edit details') }}
			</NcActionButton>
			<NcActionButton v-if="!book.hasHighlights && !addingHighlights" closeAfterClick @click="addHighlights">
				<template #icon>
					<FormatQuoteCloseOutlineIcon :size="20" />
				</template>
				{{ t('Add highlights') }}
			</NcActionButton>
			<NcActionButton
				v-for="provider in syncProviders"
				:key="provider.id"
				:disabled="syncing !== null"
				closeAfterClick
				@click="sync(provider)">
				<template #icon>
					<SyncIcon :size="20" />
				</template>
				{{ t('Sync highlights from {service}', { service: provider.name }) }}
			</NcActionButton>
			<NcActionLink :href="filesUrl">
				<template #icon>
					<FolderOutlineIcon :size="20" />
				</template>
				{{ t('Show in Files') }}
			</NcActionLink>
			<NcActionButton
				v-for="ereader in ereaders"
				:key="ereader.id"
				closeAfterClick
				@click="sendToEreader(book, ereader)">
				<template #icon>
					<SendOutlineIcon :size="20" />
				</template>
				{{ t('Send to {ereader}', { ereader: ereader.name }) }}
			</NcActionButton>
			<NcActionButton v-if="canShare" closeAfterClick @click="sharing = true">
				<template #icon>
					<ShareVariantOutlineIcon :size="20" />
				</template>
				{{ t('Share') }}
			</NcActionButton>
			<NcActionLink v-if="book.fileId" :href="download" :download="book.fileName">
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

				<div v-if="isRead" class="book-details__finished">
					<span class="book-details__finished-label">{{ t('Finished') }}</span>
					<form v-if="editingFinishDate" class="book-details__finished-form" @submit.prevent="saveFinishDate">
						<NcDateTimePickerNative
							v-model="pendingFinishDate"
							type="date"
							:label="t('Finished on')"
							hideLabel
							:max="today" />
						<NcButton
							type="submit"
							variant="tertiary"
							:disabled="!validPendingDate"
							:aria-label="t('Save')"
							:title="t('Save')">
							<template #icon>
								<CheckIcon :size="20" />
							</template>
						</NcButton>
						<NcButton
							variant="tertiary"
							:aria-label="t('Cancel')"
							:title="t('Cancel')"
							@click="editingFinishDate = false">
							<template #icon>
								<CloseIcon :size="20" />
							</template>
						</NcButton>
					</form>
					<template v-else>
						<span>{{ finishedLabel }}</span>
						<NcActions :aria-label="t('Change the finish date')">
							<template #icon>
								<CalendarEditOutlineIcon :size="20" />
							</template>
							<NcActionButton v-if="!finishedToday" closeAfterClick @click="setFinishedAt(nowSeconds())">
								<template #icon>
									<CalendarTodayOutlineIcon :size="20" />
								</template>
								{{ t('Finished today') }}
							</NcActionButton>
							<NcActionButton closeAfterClick @click="editFinishDate">
								<template #icon>
									<CalendarEditOutlineIcon :size="20" />
								</template>
								{{ t('Choose a date …') }}
							</NcActionButton>
							<NcActionButton v-if="book.finishedAt" closeAfterClick @click="setFinishedAt(null)">
								<template #icon>
									<HistoryIcon :size="20" />
								</template>
								{{ t('Read earlier') }}
							</NcActionButton>
						</NcActions>
					</template>
				</div>

				<div v-if="isRead || ratingAudience" class="book-details__rating">
					<NcButton
						v-if="ratingAudience"
						class="book-details__rating-toggle"
						variant="tertiary"
						:aria-expanded="showSharedRatings ? 'true' : 'false'"
						aria-controls="book-details-shared-ratings"
						:title="showSharedRatings ? t('Hide the ratings of others') : t('Show the ratings of others')"
						@click="showSharedRatings = !showSharedRatings">
						<template #icon>
							<ChevronDownIcon v-if="showSharedRatings" :size="20" />
							<ChevronRightIcon v-else :size="20" />
						</template>
						{{ isRead ? t('Your rating') : t('Ratings') }}
					</NcButton>
					<span v-else class="book-details__rating-label">{{ t('Your rating') }}</span>
					<StarRating
						v-if="isRead"
						:modelValue="book.rating"
						:size="24"
						:label="t('Your rating')"
						@update:modelValue="rating => onRatingChange(rating)" />
					<NcButton
						v-if="isRead && book.rating"
						variant="tertiary"
						:aria-label="t('Remove rating')"
						:title="t('Remove rating')"
						@click="onRatingChange(null)">
						<template #icon>
							<CloseIcon :size="20" />
						</template>
					</NcButton>
				</div>
				<div v-if="ratingAudience" v-show="showSharedRatings" id="book-details-shared-ratings">
					<SharedRatingList :ratings="book.sharedRatings" />
					<p v-if="isRead" class="book-details__hint book-details__rating-audience">
						{{ t('{users} can see your rating', { users: ratingAudience }) }}
					</p>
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

				<BookFormats :book="book" @addEpub="$refs.epubInput.click()" />

				<p v-if="book.sharedBy" class="book-details__shared-by">
					<NcAvatar :user="book.sharedBy.userId" :displayName="book.sharedBy.displayName" :size="24" />
					{{ t('Shared by {user}', { user: book.sharedBy.displayName }) }}
				</p>
				<NcButton
					v-else-if="book.sharedWith?.length"
					class="book-details__shared-with"
					variant="tertiary"
					alignment="start"
					wide
					:title="t('Who the book is shared with')"
					@click="sharing = true">
					<template #icon>
						<span class="book-details__avatars">
							<NcAvatar
								v-for="share in book.sharedWith.slice(0, 3)"
								:key="share.id"
								:user="share.userId"
								:displayName="share.displayName"
								:size="24"
								disableMenu
								disableTooltip />
						</span>
					</template>
					{{ t('Shared with {users}', { users: book.sharedWith.map((share) => share.displayName).join(', ') }) }}
				</NcButton>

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

		<NcAppSidebarTab
			v-if="book.hasHighlights || addingHighlights"
			id="highlights"
			:name="t('Highlights')"
			:order="3">
			<template #icon>
				<FormatQuoteCloseOutlineIcon :size="20" />
			</template>
			<BookNotes
				ref="highlights"
				:book="book"
				kind="highlights"
				:syncProviders="syncProviders"
				:syncing="syncing"
				@created="markHighlights"
				@sync="sync" />
		</NcAppSidebarTab>

		<RemoteBookDialog
			v-if="remoteChoice"
			:book="book"
			:provider="remoteChoice.provider"
			:candidates="remoteChoice.candidates"
			@close="remoteChoice = null"
			@choose="remoteId => sync(remoteChoice.provider, remoteId)" />

		<NcDialog
			v-model:open="confirmDelete"
			:name="t('Delete book')"
			:message="deleteMessage"
			:buttons="deleteButtons" />

		<BookDetailsDialog v-if="editing" :book="book" @close="editing = false" />
		<ShareBookDialog
			v-if="sharing"
			:book="book"
			@changed="reloadBook(book.id)"
			@close="sharing = false" />
		<input
			ref="epubInput"
			type="file"
			class="hidden-visually"
			accept=".epub,application/epub+zip"
			@change="onEpubPicked">
	</NcAppSidebar>
</template>

<script>
import { formatFileSize } from '@nextcloud/files'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActionLink from '@nextcloud/vue/components/NcActionLink'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcAppSidebar from '@nextcloud/vue/components/NcAppSidebar'
import NcAppSidebarTab from '@nextcloud/vue/components/NcAppSidebarTab'
import NcAvatar from '@nextcloud/vue/components/NcAvatar'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcRadioGroup from '@nextcloud/vue/components/NcRadioGroup'
import NcRadioGroupButton from '@nextcloud/vue/components/NcRadioGroupButton'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import BookmarkIcon from 'vue-material-design-icons/Bookmark.vue'
import BookmarkOutlineIcon from 'vue-material-design-icons/BookmarkOutline.vue'
import CalendarEditOutlineIcon from 'vue-material-design-icons/CalendarEditOutline.vue'
import CalendarTodayOutlineIcon from 'vue-material-design-icons/CalendarTodayOutline.vue'
import CheckIcon from 'vue-material-design-icons/Check.vue'
import ChevronDownIcon from 'vue-material-design-icons/ChevronDown.vue'
import ChevronRightIcon from 'vue-material-design-icons/ChevronRight.vue'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import DownloadIcon from 'vue-material-design-icons/Download.vue'
import FolderOutlineIcon from 'vue-material-design-icons/FolderOutline.vue'
import FormatQuoteCloseOutlineIcon from 'vue-material-design-icons/FormatQuoteCloseOutline.vue'
import HistoryIcon from 'vue-material-design-icons/History.vue'
import InformationOutlineIcon from 'vue-material-design-icons/InformationOutline.vue'
import NoteTextOutlineIcon from 'vue-material-design-icons/NoteTextOutline.vue'
import PencilOutlineIcon from 'vue-material-design-icons/PencilOutline.vue'
import SendOutlineIcon from 'vue-material-design-icons/SendOutline.vue'
import ShareVariantOutlineIcon from 'vue-material-design-icons/ShareVariantOutline.vue'
import SyncIcon from 'vue-material-design-icons/Sync.vue'
import AuthorLinks from './AuthorLinks.vue'
import BookCover from './BookCover.vue'
import BookDetailsDialog from './BookDetailsDialog.vue'
import BookFormats from './BookFormats.vue'
import BookGrid from './BookGrid.vue'
import BookNotes from './BookNotes.vue'
import RemoteBookDialog from './RemoteBookDialog.vue'
import ShareBookDialog from './ShareBookDialog.vue'
import SharedRatingList from './SharedRatingList.vue'
import StarRating from './StarRating.vue'
import { authorKey } from '../authors.js'
import { t } from '../l10n.js'
import { languageName } from '../languages.js'
import { downloadUrl, filesAppUrl } from '../services/api.js'
import { ratingAudience, STATUS_READ, STATUS_UNREAD, STATUSES, statusInfo } from '../status.js'
import { addEpub, authorsByKey, connectedHighlightProviders, deleteBook, markHighlights, reloadBook, sendToEreader, state, syncHighlights, updateBook, updateReading, upNextBooks } from '../store.js'

const NO_SHELF = ''
const MORE_LIMIT = 10
const FILE_DETAILS_KEY = 'book_library.sidebar.fileDetails'

/** below this window height the cover starts small, next to the title, so there is room for the tabs */
const SHORT_WINDOW = '(max-height: 900px)'

/**
 * Whether the user made the cover small (true) or large (false) by clicking
 * it, null until then. Kept while the app is open, also when the sidebar is
 * closed and opened again for the next book.
 */
let coverChoice = null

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

export default {
	name: 'BookSidebar',

	components: {
		BookCover,
		BookDetailsDialog,
		BookFormats,
		AuthorLinks,
		BookGrid,
		BookNotes,
		BookmarkIcon,
		BookmarkOutlineIcon,
		CalendarEditOutlineIcon,
		CalendarTodayOutlineIcon,
		CloseIcon,
		CheckIcon,
		ChevronDownIcon,
		ChevronRightIcon,
		NcButton,
		NcDateTimePickerNative,
		NcRadioGroup,
		NcRadioGroupButton,
		DeleteIcon,
		DownloadIcon,
		FolderOutlineIcon,
		FormatQuoteCloseOutlineIcon,
		HistoryIcon,
		InformationOutlineIcon,
		NcActionButton,
		NcActionLink,
		NcActions,
		NcAppSidebar,
		NcAppSidebarTab,
		NcAvatar,
		NcDialog,
		NcSelect,
		NoteTextOutlineIcon,
		PencilOutlineIcon,
		RemoteBookDialog,
		SendOutlineIcon,
		ShareBookDialog,
		ShareVariantOutlineIcon,
		SharedRatingList,
		StarRating,
		SyncIcon,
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
			saving: null,
			confirmDelete: false,
			editing: false,
			sharing: false,
			/** the highlights tab is shown before highlights.md exists */
			addingHighlights: false,
			/** id of the highlight service the highlights are imported from */
			syncing: null,
			/** the user has to choose the book in a highlight service: provider and candidates */
			remoteChoice: null,
			showFileDetails: loadFileDetailsOpen(),
			/** the ratings of the users the book is shared with, collapsed at first */
			showSharedRatings: false,
			editingFinishDate: false,
			/** the date being entered, only saved when confirmed: typing passes through other valid dates */
			pendingFinishDate: null,
			statuses: STATUSES,
			today: new Date(),
			shortWindow: window.matchMedia(SHORT_WINDOW).matches,
			coverChoice,
		}
	},

	computed: {
		/** the cover is shown small next to the title instead of large above it */
		smallCover() {
			return this.coverChoice ?? this.shortWindow
		},

		syncProviders() {
			return connectedHighlightProviders.value
		},

		/** the e-readers the book can be sent to: only books with an EPUB file */
		ereaders() {
			return this.book.fileId ? state.ereaders.ereaders : []
		},

		/** only the user's own books with an EPUB file can be shared, not books shared with them */
		canShare() {
			return Boolean(this.book.fileId) && !this.book.sharedBy
		},

		deleteMessage() {
			if (this.book.sharedBy) {
				return t('The folder "{folder}" with your notes and all other files in it will be moved to the trash bin. The EPUB file {user} shared with you is removed from your files, {user} keeps it.', { folder: this.book.folderName, user: this.book.sharedBy.displayName })
			}
			return t('The folder "{folder}" including the book, its notes and all other files in it will be moved to the trash bin.', { folder: this.book.folderName })
		},

		/** who sees the user's rating, empty if nobody */
		ratingAudience() {
			return ratingAudience(this.book)
		},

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

		finishedLabel() {
			return this.finishedDate
				? this.finishedDate.toLocaleDateString(undefined, { dateStyle: 'long' })
				: t('Read earlier')
		},

		validPendingDate() {
			return this.pendingFinishDate instanceof Date && !isNaN(this.pendingFinishDate)
		},

		finishedToday() {
			return this.finishedDate?.toDateString() === new Date().toDateString()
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

		/** publisher, year, language and ISBN as one compact line */
		publication() {
			const published = this.book.published?.substring(0, 10)
			return [
				{ label: t('Publisher'), value: this.book.publisher, title: t('Publisher') },
				{ label: t('Published'), value: published?.substring(0, 4), title: t('Published: {date}', { date: published }) },
				{ label: t('Language'), value: this.book.language && languageName(this.book.language), title: t('Language') },
				{ label: t('ISBN'), value: this.book.isbn && `ISBN ${this.book.isbn}`, title: t('ISBN') },
			].filter((item) => item.value)
		},

		fileInfo() {
			return [
				{ label: t('Added'), value: new Date(this.book.addedAt * 1000).toLocaleDateString() },
				{ label: t('File'), value: this.book.fileName },
				{ label: t('Size'), value: this.book.size === null ? null : formatFileSize(this.book.size) },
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
			this.editingFinishDate = false
			this.addingHighlights = false
			this.remoteChoice = null
			this.showSharedRatings = false
			if (this.activeTab === 'highlights' && !this.book.hasHighlights) {
				this.activeTab = 'details'
			}
		},

	},

	mounted() {
		this.windowQuery = window.matchMedia(SHORT_WINDOW)
		this.windowQuery.addEventListener('change', this.onWindowHeightChange)
		this.labelCover()
	},

	beforeUnmount() {
		this.windowQuery.removeEventListener('change', this.onWindowHeightChange)
	},

	updated() {
		this.labelCover()
	},

	methods: {
		reloadBook,

		toggleCover() {
			this.coverChoice = coverChoice = !this.smallCover
		},

		/**
		 * When the window gets much taller or smaller, the size fitting it wins over the click
		 *
		 * @param {MediaQueryListEvent} event the change of the window height query
		 */
		onWindowHeightChange(event) {
			this.shortWindow = event.matches
			this.coverChoice = coverChoice = null
		},

		/**
		 * The cover is a button. NcAppSidebar renders it, so it gets its role
		 * and label here.
		 */
		labelCover() {
			this.$nextTick(() => {
				const figure = document.querySelector('.book-sidebar .app-sidebar-header__figure')
				if (!figure) {
					return
				}
				const label = this.smallCover ? t('Show larger cover') : t('Show smaller cover')
				figure.setAttribute('role', 'button')
				figure.setAttribute('aria-expanded', String(!this.smallCover))
				figure.setAttribute('aria-label', label)
				figure.setAttribute('title', label)
			})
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

		editFinishDate() {
			this.pendingFinishDate = this.finishedDate ?? new Date()
			this.editingFinishDate = true
		},

		saveFinishDate() {
			if (this.validPendingDate) {
				const date = this.pendingFinishDate
				// noon, so the day doesn't shift in other time zones
				const noon = new Date(date.getFullYear(), date.getMonth(), date.getDate(), 12)
				this.setFinishedAt(Math.floor(noon.getTime() / 1000))
			}
		},

		/**
		 * @param {number|null} finishedAt unix timestamp, null for a book read earlier
		 */
		setFinishedAt(finishedAt) {
			this.editingFinishDate = false
			if (finishedAt !== this.book.finishedAt) {
				updateReading(this.book, { finishedAt })
			}
		},

		nowSeconds() {
			return Math.floor(Date.now() / 1000)
		},

		onRatingChange(rating) {
			if (rating !== this.book.rating) {
				updateReading(this.book, { rating })
			}
		},

		toggleUpNext() {
			updateReading(this.book, { upNext: !this.inUpNext })
		},

		onTagsChange(names) {
			this.save('tags', { tags: names.map((name) => name.trim()).filter(Boolean) })
		},

		markHighlights,
		sendToEreader,

		addHighlights() {
			this.addingHighlights = true
			// the tab has to exist before it can be activated
			this.$nextTick(() => {
				this.activeTab = 'highlights'
			})
		},

		/**
		 * Import the new highlights from a highlight service and show them
		 *
		 * @param {object} provider the service
		 * @param {string|null} remoteId the book in the service the user chose, null to find it
		 */
		async sync(provider, remoteId = null) {
			if (this.syncing !== null) {
				return
			}
			const book = this.book
			this.syncing = provider.id
			this.remoteChoice = null
			let result
			try {
				// unsaved changes would be overwritten
				await this.$refs.highlights?.saveNow(book.id)
				result = await syncHighlights(book, provider, remoteId)
			} finally {
				this.syncing = null
			}
			if (!result || book.id !== this.book.id) {
				return
			}
			if (result.status === 'choose') {
				this.remoteChoice = { provider, candidates: result.candidates }
				return
			}
			if (result.added > 0) {
				// reload the tab if it is shown, otherwise it loads when it appears
				this.$refs.highlights?.load(book.id)
			}
			if (this.book.hasHighlights) {
				this.$nextTick(() => {
					this.activeTab = 'highlights'
				})
			}
		},

		onEpubPicked(event) {
			const file = event.target.files[0]
			event.target.value = ''
			if (file) {
				addEpub(this.book, file)
			}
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

.book-details__finished {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline);
	min-height: var(--default-clickable-area);
}

.book-details__finished-form {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline);
}

.book-details__finished-label {
	margin-inline-end: auto;
	font-weight: bold;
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

.book-details__shared-by {
	display: flex;
	align-items: center;
	gap: calc(2 * var(--default-grid-baseline));
}

/* the avatars overlap a little, like stacked cards */
.book-details__avatars {
	display: flex;
}

.book-details__avatars > * + * {
	margin-inline-start: -8px;
}

.book-details__hint {
	margin-top: calc(-1 * var(--default-grid-baseline));
	color: var(--color-text-maxcontrast);
	text-align: center;
}

/* under the ratings of others, aligned with them */
.book-details__rating-audience {
	margin-top: 0;
	text-align: start;
}

/* opens the ratings of others, like "File details" */
.book-details__rating-toggle {
	margin-inline: calc(-1 * var(--default-grid-baseline)) auto;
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

/*
 * Like the avatar in Talk, the cover is either large above the title or small
 * next to it, and a click switches between both. Cover and title share a row
 * which wraps: while the cover grows to the full width, the title moves below
 * it.
 */
.book-sidebar :deep(.app-sidebar-header--with-figure .app-sidebar-header__info) {
	flex-direction: row;
	flex-wrap: wrap;
	align-items: center;
}

.book-sidebar :deep(.app-sidebar-header--with-figure .app-sidebar-header__desc) {
	/* fits next to the small cover, but not next to the large one */
	flex: 1 1 200px;
	min-width: 0;
}

/* the cover is shown as a book like in the lists: centered, with space around it */
.book-sidebar :deep(.app-sidebar-header--with-figure .app-sidebar-header__figure) {
	display: flex;
	justify-content: center;
	box-sizing: border-box;
	width: 100%;
	/* taller than the default 250px so the cover is large enough to recognize */
	height: 320px;
	max-height: 320px;
	padding: calc(4 * var(--default-grid-baseline)) 0 calc(2 * var(--default-grid-baseline));
	background-image: none !important;
	transition-property: width, height, padding;
	transition-duration: var(--animation-slow);
	transition-timing-function: ease-in-out;
}

.book-sidebar--small-cover :deep(.app-sidebar-header--with-figure .app-sidebar-header__figure) {
	width: calc(18 * var(--default-grid-baseline));
	height: calc(26 * var(--default-grid-baseline));
	padding: calc(2 * var(--default-grid-baseline)) 0 calc(2 * var(--default-grid-baseline)) calc(2 * var(--default-grid-baseline));
}

/*
 * Like in Talk, the menu goes to the left of the close button, on the same line.
 * The title is centered next to the cover, so the menu is not positioned in
 * the title (position: static), but in the same box as the close button.
 */
.book-sidebar--small-cover :deep(.app-sidebar-header--with-figure .app-sidebar-header__desc) {
	position: static;
	padding-inline-end: calc(var(--default-clickable-area) + var(--app-sidebar-close-button-offset));
}

.book-sidebar--small-cover :deep(.app-sidebar-header--with-figure .app-sidebar-header__desc .app-sidebar-header__menu) {
	position: absolute;
	top: var(--app-sidebar-padding);
	inset-inline-end: var(--app-sidebar-close-button-offset);
}

@media (prefers-reduced-motion: reduce) {
	.book-sidebar :deep(.app-sidebar-header--with-figure .app-sidebar-header__figure) {
		transition: none;
	}
}

.book-sidebar__cover {
	width: auto;
	height: 100%;
}
</style>
