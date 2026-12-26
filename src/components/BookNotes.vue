<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="book-notes">
		<NcLoadingIcon v-if="loading" />
		<template v-else>
			<NcTextArea
				v-model="content"
				:label="t('Notes')"
				:placeholder="t('Write down your thoughts, quotes or a summary …')"
				:helperText="status"
				resize="vertical"
				class="book-notes__editor"
				@update:modelValue="scheduleSave" />
		</template>
	</div>
</template>

<script>
import { showError } from '@nextcloud/dialogs'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import { t } from '../l10n.js'
import { errorMessage, fetchNotes, saveNotes } from '../services/api.js'

const SAVE_DELAY = 1000

/**
 * Notes are stored as README.md in the book folder, so they can also be
 * opened and edited with the Text app.
 */
export default {
	name: 'BookNotes',

	components: {
		NcLoadingIcon,
		NcTextArea,
	},

	props: {
		book: {
			type: Object,
			required: true,
		},
	},

	data() {
		return {
			loading: true,
			content: '',
			saved: '',
			saving: false,
			timer: null,
		}
	},

	computed: {
		status() {
			if (this.saving) {
				return t('Saving …')
			}
			if (this.content !== this.saved) {
				return t('Unsaved changes')
			}
			return t('Saved as README.md in the book folder')
		},
	},

	watch: {
		'book.id': {
			immediate: true,
			async handler(id, oldId) {
				if (oldId !== undefined) {
					await this.saveNow(oldId)
				}
				this.load(id)
			},
		},
	},

	beforeUnmount() {
		this.saveNow(this.book.id)
	},

	methods: {
		async load(id) {
			this.loading = true
			try {
				const content = await fetchNotes(id)
				if (id === this.book.id) {
					this.content = this.saved = content
				}
			} catch (error) {
				showError(errorMessage(error, t('Could not load the notes')))
			} finally {
				this.loading = false
			}
		},

		scheduleSave() {
			clearTimeout(this.timer)
			this.timer = setTimeout(() => this.saveNow(this.book.id), SAVE_DELAY)
		},

		async saveNow(id) {
			clearTimeout(this.timer)
			if (this.loading || this.content === this.saved) {
				return
			}
			const content = this.content
			this.saving = true
			try {
				await saveNotes(id, content)
				this.saved = content
			} catch (error) {
				showError(errorMessage(error, t('Could not save the notes')))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.book-notes {
	padding: var(--default-grid-baseline) 0;
}

.book-notes__editor :deep(textarea) {
	min-height: 50vh;
}
</style>
