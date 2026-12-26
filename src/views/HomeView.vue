<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="library-view">
		<NcEmptyContent v-if="!state.loaded && state.loading" :name="t('Loading your library …')">
			<template #icon>
				<NcLoadingIcon />
			</template>
		</NcEmptyContent>

		<NcEmptyContent
			v-else-if="state.loaded && state.books.length === 0 && state.uploads.length === 0"
			:name="t('Your library is empty')"
			:description="t('Upload EPUB files, drop them here or add the paper books you own or borrowed. Everything is stored in the folder {path} of your files.', { path: state.libraryPath })">
			<template #icon>
				<BookOpenVariantOutlineIcon />
			</template>
			<template #action>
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

		<template v-else>
			<UploadProgress />

			<section v-if="reading.length" class="library-section">
				<LibrarySectionHeader :name="t('Continue reading')" :to="{ name: 'reading' }" />
				<BookGrid :books="reading" row />
			</section>

			<section v-if="upNext.length" class="library-section">
				<LibrarySectionHeader :name="t('Up next')" :to="{ name: 'upnext' }" />
				<BookGrid :books="upNext" row />
			</section>

			<section class="library-section">
				<LibrarySectionHeader :name="t('Recently added')" :to="{ name: 'recent' }" />
				<BookGrid :books="recent" row />
			</section>

			<section v-for="shelf in shelves" :key="shelf.name" class="library-section">
				<LibrarySectionHeader :name="shelf.name" :to="{ name: 'shelf', params: { shelf: shelf.name } }" />
				<BookGrid :books="shelf.books" row />
			</section>

			<section v-if="unshelved.length" class="library-section">
				<LibrarySectionHeader :name="t('Not on a shelf')" :to="{ name: 'unshelved' }" />
				<BookGrid :books="unshelved" row />
			</section>
		</template>
	</div>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import BookOpenVariantOutlineIcon from 'vue-material-design-icons/BookOpenVariantOutline.vue'
import BookPlusOutlineIcon from 'vue-material-design-icons/BookPlusOutline.vue'
import UploadIcon from 'vue-material-design-icons/Upload.vue'
import BookGrid from '../components/BookGrid.vue'
import LibrarySectionHeader from '../components/LibrarySectionHeader.vue'
import UploadProgress from '../components/UploadProgress.vue'
import { readingBooks, recentBooks, state, upNextBooks } from '../store.js'

const ROW_LIMIT = 20

// Rows on the start page show the newest books first, "Show all" opens the full list
const byAdded = (a, b) => b.addedAt - a.addedAt

export default {
	name: 'HomeView',

	components: {
		BookGrid,
		BookOpenVariantOutlineIcon,
		LibrarySectionHeader,
		NcButton,
		NcEmptyContent,
		NcLoadingIcon,
		BookPlusOutlineIcon,
		UploadIcon,
		UploadProgress,
	},

	inject: ['openUploadPicker', 'openAddPaperBook'],

	setup() {
		return { state }
	},

	computed: {
		reading() {
			return readingBooks.value.slice(0, ROW_LIMIT)
		},

		upNext() {
			return upNextBooks.value.slice(0, ROW_LIMIT)
		},

		recent() {
			return recentBooks.value.slice(0, ROW_LIMIT)
		},

		shelves() {
			return state.shelves
				.map((shelf) => ({
					name: shelf.name,
					books: state.books.filter((book) => book.shelf === shelf.name).sort(byAdded).slice(0, ROW_LIMIT),
				}))
				.filter((shelf) => shelf.books.length > 0)
		},

		unshelved() {
			return state.books.filter((book) => book.shelf === null).sort(byAdded).slice(0, ROW_LIMIT)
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
	/* leave room for the navigation toggle */
	padding-inline-start: calc(var(--default-clickable-area) + 4 * var(--default-grid-baseline));
}

.library-section + .library-section {
	margin-top: calc(4 * var(--default-grid-baseline));
}
</style>
