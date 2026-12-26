<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="book-notes">
		<NcLoadingIcon v-if="loading" />
		<template v-else-if="showRendered">
			<div class="book-notes__toolbar">
				<NcButton variant="secondary" @click="startEditing">
					<template #icon>
						<PencilOutlineIcon :size="20" />
					</template>
					{{ t('Edit') }}
				</NcButton>
			</div>
			<NcRichText
				class="book-notes__rendered"
				:text="content"
				useMarkdown
				useExtendedMarkdown />
		</template>
		<template v-else>
			<div v-if="texts.rendered" class="book-notes__toolbar">
				<NcButton variant="secondary" :disabled="content.trim() === ''" @click="stopEditing">
					<template #icon>
						<CheckIcon :size="20" />
					</template>
					{{ t('Done') }}
				</NcButton>
			</div>
			<NcTextArea
				ref="editor"
				v-model="content"
				:label="texts.label"
				:placeholder="texts.placeholder"
				:helperText="status"
				resize="vertical"
				class="book-notes__editor"
				@update:modelValue="scheduleSave" />
		</template>
	</div>
</template>

<script>
import { showError } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcRichText from '@nextcloud/vue/components/NcRichText'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import CheckIcon from 'vue-material-design-icons/Check.vue'
import PencilOutlineIcon from 'vue-material-design-icons/PencilOutline.vue'
import { t } from '../l10n.js'
import { errorMessage, fetchHighlights, fetchNotes, saveHighlights, saveNotes } from '../services/api.js'

const SAVE_DELAY = 1000

const KINDS = {
	notes: {
		label: t('Notes'),
		placeholder: t('Write down your thoughts, quotes or a summary …'),
		saved: t('Saved as README.md in the book folder'),
		loadError: t('Could not load the notes'),
		saveError: t('Could not save the notes'),
		fetch: fetchNotes,
		save: saveNotes,
		rendered: false,
	},
	highlights: {
		label: t('Highlights'),
		placeholder: t('Paste the highlights exported from your reading app, in Markdown …'),
		saved: t('Saved as highlights.md in the book folder'),
		loadError: t('Could not load the highlights'),
		saveError: t('Could not save the highlights'),
		fetch: fetchHighlights,
		save: saveHighlights,
		// mostly read, so they are shown formatted
		rendered: true,
	},
}

/**
 * A Markdown file in the book folder, edited in a tab of the sidebar: the
 * notes (README.md) or the highlights (highlights.md). The files can also
 * be opened and edited with the Text app.
 */
export default {
	name: 'BookNotes',

	components: {
		CheckIcon,
		NcButton,
		NcLoadingIcon,
		NcRichText,
		NcTextArea,
		PencilOutlineIcon,
	},

	props: {
		book: {
			type: Object,
			required: true,
		},

		/** notes or highlights */
		kind: {
			type: String,
			default: 'notes',
			validator: (kind) => kind in KINDS,
		},
	},

	emits: ['created'],

	data() {
		return {
			loading: true,
			content: '',
			saved: '',
			saving: false,
			editing: false,
			timer: null,
		}
	},

	computed: {
		texts() {
			return KINDS[this.kind]
		},

		showRendered() {
			return this.texts.rendered && !this.editing
		},

		status() {
			if (this.saving) {
				return t('Saving …')
			}
			if (this.content !== this.saved) {
				return t('Unsaved changes')
			}
			return this.texts.saved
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
				const content = await this.texts.fetch(id)
				if (id === this.book.id) {
					this.content = this.saved = content
					// nothing to show yet, so start writing
					this.editing = content.trim() === ''
				}
			} catch (error) {
				showError(errorMessage(error, this.texts.loadError))
			} finally {
				this.loading = false
			}
		},

		startEditing() {
			this.editing = true
			this.$nextTick(() => this.$refs.editor?.focus())
		},

		async stopEditing() {
			await this.saveNow(this.book.id)
			this.editing = false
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
			const created = this.saved === '' && content !== ''
			this.saving = true
			try {
				await this.texts.save(id, content)
				this.saved = content
				if (created) {
					this.$emit('created', id)
				}
			} catch (error) {
				showError(errorMessage(error, this.texts.saveError))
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

.book-notes__toolbar {
	display: flex;
	justify-content: flex-end;
	margin-bottom: calc(2 * var(--default-grid-baseline));
}

.book-notes__editor :deep(textarea) {
	min-height: 50vh;
}

/* quotes are the main content of highlights, so they get some room */
.book-notes__rendered :deep(blockquote) {
	margin: calc(2 * var(--default-grid-baseline)) 0;
	padding-inline-start: calc(3 * var(--default-grid-baseline));
	border-inline-start: 4px solid var(--color-primary-element-light);
	color: var(--color-main-text);
}

.book-notes__rendered :deep(h1),
.book-notes__rendered :deep(h2),
.book-notes__rendered :deep(h3) {
	margin: calc(4 * var(--default-grid-baseline)) 0 calc(2 * var(--default-grid-baseline));
	font-weight: bold;
}

.book-notes__rendered :deep(h1) {
	font-size: 1.3em;
}

.book-notes__rendered :deep(h2) {
	font-size: 1.15em;
}
</style>
