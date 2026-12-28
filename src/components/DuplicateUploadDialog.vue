<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcDialog
		:name="t('Already in your library')"
		:buttons="buttons"
		size="normal"
		@update:open="open => !open && $emit('choose', 'skip')">
		<div class="duplicate-upload">
			<BookCover :book="book" class="duplicate-upload__cover" />
			<div class="duplicate-upload__text">
				<p>
					<strong>{{ book.title }}</strong>
					<template v-if="book.author">
						<br>{{ book.author }}
					</template>
				</p>
				<p v-if="book.fileId">
					{{ t('This book is already in your library, with an EPUB file. Do you want to add "{name}" as another book?', { name }) }}
				</p>
				<p v-else>
					{{ t('This book is already in your library, without EPUB file. Do you want to add "{name}" to it?', { name }) }}
				</p>
			</div>
		</div>
	</NcDialog>
</template>

<script>
import NcDialog from '@nextcloud/vue/components/NcDialog'
import BookCover from './BookCover.vue'
import { t } from '../l10n.js'

/**
 * Asks what to do with an uploaded EPUB file whose book is in the library
 * already: add the file to the book, add it as another book or skip it
 */
export default {
	name: 'DuplicateUploadDialog',

	components: {
		BookCover,
		NcDialog,
	},

	props: {
		/** the book in the library */
		book: {
			type: Object,
			required: true,
		},

		/** name of the uploaded file */
		name: {
			type: String,
			required: true,
		},
	},

	emits: ['choose'],

	computed: {
		buttons() {
			const choose = (choice) => () => this.$emit('choose', choice)
			if (this.book.fileId) {
				return [
					{ label: t('Add as another book'), callback: choose('new') },
					{ label: t('Skip'), variant: 'primary', callback: choose('skip') },
				]
			}
			return [
				{ label: t('Skip'), callback: choose('skip') },
				{ label: t('Add as another book'), callback: choose('new') },
				{ label: t('Add to this book'), variant: 'primary', callback: choose('add') },
			]
		},
	},
}
</script>

<style scoped>
.duplicate-upload {
	display: flex;
	gap: calc(4 * var(--default-grid-baseline));
	padding-block: calc(2 * var(--default-grid-baseline));
}

.duplicate-upload__cover {
	flex: 0 0 80px;
}

.duplicate-upload__text {
	display: flex;
	flex-direction: column;
	gap: calc(2 * var(--default-grid-baseline));
}
</style>
