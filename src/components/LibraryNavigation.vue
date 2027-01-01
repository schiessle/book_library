<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcAppNavigation :aria-label="t('Book library')">
		<template #list>
			<div class="library-navigation__add">
				<NcActions
					variant="primary"
					:menuName="t('Add books')"
					class="library-navigation__add-menu">
					<template #icon>
						<PlusIcon :size="20" />
					</template>
					<NcActionButton closeAfterClick @click="$emit('upload')">
						<template #icon>
							<UploadIcon :size="20" />
						</template>
						{{ t('Upload EPUB files') }}
					</NcActionButton>
					<NcActionButton closeAfterClick @click="$emit('addPaperBook')">
						<template #icon>
							<BookPlusOutlineIcon :size="20" />
						</template>
						{{ t('Add paper book') }}
					</NcActionButton>
					<NcActionButton closeAfterClick @click="$emit('addAudiobook')">
						<template #icon>
							<HeadphonesIcon :size="20" />
						</template>
						{{ t('Add audiobook') }}
					</NcActionButton>
				</NcActions>
			</div>

			<NcAppNavigationItem :name="t('Library')" :to="{ name: 'home' }">
				<template #icon>
					<BookOpenVariantOutlineIcon :size="20" />
				</template>
			</NcAppNavigationItem>
			<NcAppNavigationItem :name="t('Recently added')" :to="{ name: 'recent' }">
				<template #icon>
					<ClockOutlineIcon :size="20" />
				</template>
			</NcAppNavigationItem>
			<NcAppNavigationItem :name="t('All books')" :to="{ name: 'all' }">
				<template #icon>
					<BookMultipleOutlineIcon :size="20" />
				</template>
				<template #counter>
					<NcCounterBubble v-if="state.books.length" :count="state.books.length" />
				</template>
			</NcAppNavigationItem>

			<NcAppNavigationItem :name="t('Reading')" :to="{ name: 'reading' }">
				<template #icon>
					<BookOpenPageVariantOutlineIcon :size="20" />
				</template>
				<template #counter>
					<NcCounterBubble v-if="readingCount" :count="readingCount" />
				</template>
			</NcAppNavigationItem>
			<NcAppNavigationItem :name="t('Up next')" :to="{ name: 'upnext' }">
				<template #icon>
					<BookmarkOutlineIcon :size="20" />
				</template>
				<template #counter>
					<NcCounterBubble v-if="upNextCount" :count="upNextCount" />
				</template>
			</NcAppNavigationItem>
			<NcAppNavigationItem :name="t('Read')" :to="{ name: 'read' }">
				<template #icon>
					<BookCheckOutlineIcon :size="20" />
				</template>
				<template #counter>
					<NcCounterBubble v-if="readCount" :count="readCount" />
				</template>
			</NcAppNavigationItem>
			<NcAppNavigationItem v-if="dnfCount" :name="t('Didn\'t finish')" :to="{ name: 'dnf' }">
				<template #icon>
					<BookCancelOutlineIcon :size="20" />
				</template>
				<template #counter>
					<NcCounterBubble :count="dnfCount" />
				</template>
			</NcAppNavigationItem>

			<NcAppNavigationItem :name="t('Authors')" :to="{ name: 'authors' }" :active="isAuthorRoute">
				<template #icon>
					<AccountMultipleOutlineIcon :size="20" />
				</template>
				<template #counter>
					<NcCounterBubble v-if="authorCount" :count="authorCount" />
				</template>
			</NcAppNavigationItem>

			<template v-if="formats.length > 1">
				<NcAppNavigationCaption :name="t('Formats')" />
				<NcAppNavigationItem
					v-for="format in formats"
					:key="format.value"
					:name="format.name"
					:to="{ name: 'format', params: { format: format.value } }">
					<template #icon>
						<component :is="format.icon" :size="20" />
					</template>
					<template #counter>
						<NcCounterBubble :count="format.count" />
					</template>
				</NcAppNavigationItem>
			</template>

			<template v-if="sharedWithYouCount || sharedByYouCount">
				<NcAppNavigationCaption :name="t('Sharing')" />
				<NcAppNavigationItem v-if="sharedWithYouCount" :name="t('Shared with you')" :to="{ name: 'sharedWithYou' }">
					<template #icon>
						<AccountArrowLeftOutlineIcon :size="20" />
					</template>
					<template #counter>
						<NcCounterBubble :count="sharedWithYouCount" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem v-if="sharedByYouCount" :name="t('Shared by you')" :to="{ name: 'sharedByYou' }">
					<template #icon>
						<ShareVariantOutlineIcon :size="20" />
					</template>
					<template #counter>
						<NcCounterBubble :count="sharedByYouCount" />
					</template>
				</NcAppNavigationItem>
			</template>

			<NcAppNavigationCaption :name="t('Shelves')" />
			<NcAppNavigationItem
				v-for="shelf in state.shelves"
				:key="shelf.name"
				:name="shelf.name"
				:to="{ name: 'shelf', params: { shelf: shelf.name } }"
				:editable="true"
				:editLabel="t('Rename shelf')"
				@update:name="newName => onRenameShelf(shelf.name, newName)">
				<template #icon>
					<BookshelfIcon :size="20" />
				</template>
				<template #counter>
					<NcCounterBubble v-if="shelf.count" :count="shelf.count" />
				</template>
				<template #actions>
					<NcActionButton
						:disabled="shelf.count > 0"
						:title="shelf.count > 0 ? t('Move the books to another shelf first') : undefined"
						closeAfterClick
						@click="onDeleteShelf(shelf.name)">
						<template #icon>
							<DeleteIcon :size="20" />
						</template>
						{{ t('Delete shelf') }}
					</NcActionButton>
				</template>
			</NcAppNavigationItem>
			<NcAppNavigationItem
				v-if="unshelvedCount > 0"
				:name="t('Not on a shelf')"
				:to="{ name: 'unshelved' }">
				<template #icon>
					<BookOutlineIcon :size="20" />
				</template>
				<template #counter>
					<NcCounterBubble :count="unshelvedCount" />
				</template>
			</NcAppNavigationItem>
			<NcAppNavigationNewItem
				:name="t('New shelf')"
				:editPlaceholder="t('Shelf name')"
				@newItem="onCreateShelf">
				<template #icon>
					<PlusIcon :size="20" />
				</template>
			</NcAppNavigationNewItem>

			<template v-if="state.tags.length">
				<NcAppNavigationCaption :name="t('Tags')" />
				<NcAppNavigationItem
					v-for="tag in state.tags"
					:key="tag.id"
					:name="tag.name"
					:to="{ name: 'tag', params: { tagId: tag.id } }">
					<template #icon>
						<TagOutlineIcon :size="20" />
					</template>
					<template #counter>
						<NcCounterBubble :count="tag.count" />
					</template>
				</NcAppNavigationItem>
			</template>
		</template>

		<template #footer>
			<ul class="app-navigation-entry__settings">
				<NcAppNavigationItem :name="t('Library settings')" @click="settingsOpen = true">
					<template #icon>
						<CogIcon :size="20" />
					</template>
				</NcAppNavigationItem>
			</ul>
			<SettingsDialog v-model:open="settingsOpen" />
		</template>
	</NcAppNavigation>
</template>

<script>
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationCaption from '@nextcloud/vue/components/NcAppNavigationCaption'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcAppNavigationNewItem from '@nextcloud/vue/components/NcAppNavigationNewItem'
import NcCounterBubble from '@nextcloud/vue/components/NcCounterBubble'
import AccountArrowLeftOutlineIcon from 'vue-material-design-icons/AccountArrowLeftOutline.vue'
import AccountMultipleOutlineIcon from 'vue-material-design-icons/AccountMultipleOutline.vue'
import BookCancelOutlineIcon from 'vue-material-design-icons/BookCancelOutline.vue'
import BookCheckOutlineIcon from 'vue-material-design-icons/BookCheckOutline.vue'
import BookmarkOutlineIcon from 'vue-material-design-icons/BookmarkOutline.vue'
import BookMultipleOutlineIcon from 'vue-material-design-icons/BookMultipleOutline.vue'
import BookOpenPageVariantOutlineIcon from 'vue-material-design-icons/BookOpenPageVariantOutline.vue'
import BookOpenVariantOutlineIcon from 'vue-material-design-icons/BookOpenVariantOutline.vue'
import BookOutlineIcon from 'vue-material-design-icons/BookOutline.vue'
import BookPlusOutlineIcon from 'vue-material-design-icons/BookPlusOutline.vue'
import BookshelfIcon from 'vue-material-design-icons/Bookshelf.vue'
import ClockOutlineIcon from 'vue-material-design-icons/ClockOutline.vue'
import CogIcon from 'vue-material-design-icons/Cog.vue'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import HeadphonesIcon from 'vue-material-design-icons/Headphones.vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import ShareVariantOutlineIcon from 'vue-material-design-icons/ShareVariantOutline.vue'
import TagOutlineIcon from 'vue-material-design-icons/TagOutline.vue'
import UploadIcon from 'vue-material-design-icons/Upload.vue'
import SettingsDialog from './SettingsDialog.vue'
import { FORMATS } from '../formats.js'
import { authors, createShelf, deleteShelf, dnfBooks, readBooks, readingBooks, renameShelf, state, upNextBooks } from '../store.js'

export default {
	name: 'LibraryNavigation',

	components: {
		AccountArrowLeftOutlineIcon,
		AccountMultipleOutlineIcon,
		BookCancelOutlineIcon,
		BookCheckOutlineIcon,
		BookmarkOutlineIcon,
		BookOpenPageVariantOutlineIcon,
		BookMultipleOutlineIcon,
		BookOpenVariantOutlineIcon,
		BookOutlineIcon,
		BookPlusOutlineIcon,
		BookshelfIcon,
		ClockOutlineIcon,
		CogIcon,
		DeleteIcon,
		HeadphonesIcon,
		NcActionButton,
		NcAppNavigation,
		NcAppNavigationCaption,
		NcAppNavigationItem,
		NcActions,
		NcAppNavigationNewItem,
		NcCounterBubble,
		PlusIcon,
		SettingsDialog,
		ShareVariantOutlineIcon,
		TagOutlineIcon,
		UploadIcon,
	},

	emits: ['upload', 'addPaperBook', 'addAudiobook'],

	setup() {
		return { state }
	},

	data() {
		return {
			settingsOpen: false,
		}
	},

	computed: {
		/** the formats of the books, only interesting with more than one */
		formats() {
			return FORMATS
				.map((format) => ({ ...format, count: state.books.filter((book) => book.formats.includes(format.value)).length }))
				.filter((format) => format.count > 0)
		},

		readingCount() {
			return readingBooks.value.length
		},

		upNextCount() {
			return upNextBooks.value.length
		},

		readCount() {
			return readBooks.value.length
		},

		dnfCount() {
			return dnfBooks.value.length
		},

		authorCount() {
			return authors.value.length
		},

		/** keep "Authors" highlighted on the page of a single author */
		isAuthorRoute() {
			return this.$route.name === 'authors' || this.$route.name === 'author'
		},

		sharedWithYouCount() {
			return state.books.filter((book) => book.sharedBy).length
		},

		sharedByYouCount() {
			return state.books.filter((book) => book.sharedWith?.length).length
		},

		unshelvedCount() {
			return state.books.filter((book) => book.shelf === null).length
		},
	},

	methods: {
		async onCreateShelf(name) {
			if (await createShelf(name)) {
				this.$router.push({ name: 'shelf', params: { shelf: name.trim() } })
			}
		},

		async onRenameShelf(name, newName) {
			if (!newName.trim() || newName === name) {
				return
			}
			const isCurrent = this.$route.name === 'shelf' && this.$route.params.shelf === name
			if (await renameShelf(name, newName) && isCurrent) {
				this.$router.replace({ name: 'shelf', params: { shelf: newName.trim() } })
			}
		},

		async onDeleteShelf(name) {
			const isCurrent = this.$route.name === 'shelf' && this.$route.params.shelf === name
			if (await deleteShelf(name) && isCurrent) {
				this.$router.push({ name: 'home' })
			}
		},
	},
}
</script>

<style scoped>
/* the add menu looks like the "New" button of other apps */
.library-navigation__add {
	padding: calc(2 * var(--default-grid-baseline));
	padding-bottom: var(--default-grid-baseline);
}

.library-navigation__add-menu,
.library-navigation__add-menu :deep(.action-item__menutoggle) {
	width: 100%;
}
</style>
