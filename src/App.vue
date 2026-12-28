<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcContent appName="book_library">
		<LibraryNavigation @upload="openUploadPicker" @addPaperBook="openAddPaperBook" @addAudiobook="openAddAudiobook" />

		<NcAppContent :pageHeading="t('Books')">
			<div
				class="library-content"
				@dragover.prevent="onDragOver"
				@dragleave="onDragLeave"
				@drop.prevent="onDrop">
				<NcNoteCard
					v-if="looseFiles.length"
					class="library-content__loose"
					type="info"
					:heading="n('%n EPUB file is not in a book folder yet', '%n EPUB files are not in a book folder yet', looseFiles.length)">
					<p>{{ t('Every book has its own folder in your library, so notes and other files can be kept next to it. Files which are not in a book folder are not shown yet:') }}</p>
					<ul class="library-content__loose-list">
						<li v-for="file in shownLooseFiles" :key="file.path" :title="file.path">
							{{ file.name }}
						</li>
						<li v-if="looseFiles.length > shownLooseFiles.length">
							{{ n('and %n more', 'and %n more', looseFiles.length - shownLooseFiles.length) }}
						</li>
					</ul>
					<NcButton :disabled="organizing" @click="organize">
						<template #icon>
							<NcLoadingIcon v-if="organizing" :size="20" />
							<FolderMoveOutlineIcon v-else :size="20" />
						</template>
						{{ n('Move it into a book folder', 'Move them into book folders', looseFiles.length) }}
					</NcButton>
				</NcNoteCard>

				<router-view />

				<div v-if="dragging" class="library-content__drop">
					<TrayArrowDownIcon :size="48" />
					<span>{{ uploadShelf ? t('Drop EPUB files to add them to "{shelf}"', { shelf: uploadShelf }) : t('Drop EPUB files to add them to your library') }}</span>
				</div>
			</div>
		</NcAppContent>

		<BookSidebar
			v-if="selectedBook"
			:book="selectedBook"
			@close="closeSidebar" />

		<BookDetailsDialog
			v-if="addingFormats"
			:shelf="uploadShelf"
			:formats="addingFormats"
			@created="openBook"
			@close="addingFormats = null" />

		<DuplicateUploadDialog
			v-if="duplicateUpload"
			:key="duplicateUpload.name"
			:book="duplicateUpload.book"
			:name="duplicateUpload.name"
			@choose="duplicateUpload.resolve" />

		<RateBookDialog
			v-if="ratingBook"
			:key="ratingBook.id"
			:book="ratingBook"
			@close="closeRating" />

		<input
			ref="fileInput"
			type="file"
			class="hidden-visually"
			accept=".epub,application/epub+zip"
			multiple
			@change="onFilesPicked">
	</NcContent>
</template>

<script>
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import FolderMoveOutlineIcon from 'vue-material-design-icons/FolderMoveOutline.vue'
import TrayArrowDownIcon from 'vue-material-design-icons/TrayArrowDown.vue'
import BookDetailsDialog from './components/BookDetailsDialog.vue'
import BookSidebar from './components/BookSidebar.vue'
import DuplicateUploadDialog from './components/DuplicateUploadDialog.vue'
import LibraryNavigation from './components/LibraryNavigation.vue'
import RateBookDialog from './components/RateBookDialog.vue'
import { FORMAT_AUDIO, FORMAT_PAPER } from './formats.js'
import { booksById, loadLibrary, organizeLibrary, state, uploadBooks } from './store.js'

const MAX_LOOSE_FILES_SHOWN = 5

export default {
	name: 'App',

	components: {
		BookDetailsDialog,
		BookSidebar,
		DuplicateUploadDialog,
		LibraryNavigation,
		FolderMoveOutlineIcon,
		NcAppContent,
		NcButton,
		NcContent,
		NcLoadingIcon,
		NcNoteCard,
		RateBookDialog,
		TrayArrowDownIcon,
	},

	provide() {
		return {
			openUploadPicker: this.openUploadPicker,
			openAddPaperBook: this.openAddPaperBook,
		}
	},

	data() {
		return {
			dragging: false,
			organizing: false,
			/** the formats of a book without EPUB file being added */
			addingFormats: null,
		}
	},

	computed: {
		looseFiles() {
			return state.looseFiles
		},

		shownLooseFiles() {
			return this.looseFiles.slice(0, MAX_LOOSE_FILES_SHOWN)
		},

		duplicateUpload() {
			return state.duplicateUpload
		},

		ratingBook() {
			return state.ratingBookId === null ? null : booksById.value.get(state.ratingBookId) ?? null
		},

		selectedBook() {
			const id = Number(this.$route.query.book)
			return id ? booksById.value.get(id) ?? null : null
		},

		/** new books are put on the shelf which is currently shown */
		uploadShelf() {
			return this.$route.name === 'shelf' ? this.$route.params.shelf : null
		},
	},

	mounted() {
		loadLibrary()
	},

	methods: {
		async organize() {
			this.organizing = true
			try {
				await organizeLibrary()
			} finally {
				this.organizing = false
			}
		},

		openUploadPicker() {
			this.$refs.fileInput.click()
		},

		openAddPaperBook() {
			this.addingFormats = [FORMAT_PAPER]
		},

		openAddAudiobook() {
			this.addingFormats = [FORMAT_AUDIO]
		},

		openBook(book) {
			this.$router.push({ query: { ...this.$route.query, book: book.id } })
		},

		onFilesPicked(event) {
			const files = [...event.target.files]
			event.target.value = ''
			if (files.length) {
				uploadBooks(files, this.uploadShelf)
			}
		},

		closeRating() {
			state.ratingBookId = null
		},

		closeSidebar() {
			const query = { ...this.$route.query }
			delete query.book
			this.$router.push({ query })
		},

		onDragOver(event) {
			if (event.dataTransfer?.types?.includes('Files')) {
				this.dragging = true
			}
		},

		onDragLeave(event) {
			if (!event.currentTarget.contains(event.relatedTarget)) {
				this.dragging = false
			}
		},

		onDrop(event) {
			this.dragging = false
			const files = [...(event.dataTransfer?.files ?? [])]
			if (files.length) {
				uploadBooks(files, this.uploadShelf)
			}
		},
	},
}
</script>

<style scoped lang="scss">
.library-content {
	position: relative;
	min-height: 100%;

	&__loose {
		margin: calc(2 * var(--default-grid-baseline)) calc(4 * var(--default-grid-baseline));
		max-width: 800px;
		// leave room for the navigation toggle
		margin-inline-start: calc(var(--default-clickable-area) + 4 * var(--default-grid-baseline));
	}

	&__loose-list {
		margin-block: var(--default-grid-baseline) calc(2 * var(--default-grid-baseline));
		padding-inline-start: calc(4 * var(--default-grid-baseline));
		list-style: disc;
	}

	&__drop {
		position: absolute;
		inset: 0;
		display: flex;
		flex-direction: column;
		align-items: center;
		justify-content: center;
		gap: calc(2 * var(--default-grid-baseline));
		border: 2px dashed var(--color-primary-element);
		border-radius: var(--border-radius-large);
		background-color: color-mix(in srgb, var(--color-main-background) 85%, transparent);
		color: var(--color-primary-element);
		font-weight: bold;
		pointer-events: none;
		z-index: 10;
	}
}
</style>
