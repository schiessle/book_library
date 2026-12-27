<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="book-notes" :class="{ 'book-notes--editing': editing && !loading }">
		<NcLoadingIcon v-if="loading" />

		<template v-else-if="!editing">
			<div class="book-notes__toolbar">
				<NcButton
					v-for="provider in syncProviders"
					:key="provider.id"
					variant="tertiary"
					:disabled="syncing !== null"
					@click="$emit('sync', provider)">
					<template #icon>
						<NcLoadingIcon v-if="syncing === provider.id" :size="20" />
						<SyncIcon v-else :size="20" />
					</template>
					{{ t('Sync from {service}', { service: provider.name }) }}
				</NcButton>
				<NcButton
					v-if="content.trim()"
					variant="tertiary"
					:aria-label="t('Open in a larger view')"
					:title="t('Open in a larger view')"
					@click="openExpanded(true)">
					<template #icon>
						<ArrowExpandIcon :size="20" />
					</template>
				</NcButton>
				<NcButton variant="secondary" @click="editing = true">
					<template #icon>
						<PencilOutlineIcon :size="20" />
					</template>
					{{ t('Edit') }}
				</NcButton>
			</div>
			<NcRichText
				v-if="content.trim()"
				class="book-notes__rendered"
				:text="content"
				useMarkdown
				useExtendedMarkdown />
			<p v-else class="book-notes__empty">
				{{ texts.empty }}
			</p>
		</template>

		<template v-else>
			<div v-if="hasTextEditor" ref="editorElement" class="book-notes__wysiwyg" />
			<NcTextArea
				v-else
				ref="textarea"
				v-model="content"
				:label="texts.label"
				:placeholder="texts.placeholder"
				resize="vertical"
				class="book-notes__editor"
				@update:modelValue="scheduleSave" />
			<div class="book-notes__footer">
				<span class="book-notes__status">{{ status }}</span>
				<NcButton
					v-if="hasTextEditor"
					variant="tertiary"
					:aria-label="t('Open in a larger editor')"
					:title="t('Open in a larger editor')"
					@click="openExpanded(false)">
					<template #icon>
						<ArrowExpandIcon :size="20" />
					</template>
				</NcButton>
				<NcButton variant="secondary" @click="stopEditing">
					<template #icon>
						<CheckIcon :size="20" />
					</template>
					{{ t('Done') }}
				</NcButton>
			</div>
		</template>

		<NcModal
			v-if="expanded"
			size="large"
			:labelId="headingId"
			@close="closeExpanded">
			<div class="book-notes__expanded">
				<h2 :id="headingId" class="book-notes__expanded-heading">
					{{ texts.label }} · {{ book.title }}
				</h2>
				<div
					v-if="hasTextEditor"
					ref="expandedElement"
					class="book-notes__wysiwyg book-notes__wysiwyg--expanded"
					:class="{ 'book-notes__wysiwyg--read-only': expandedReadOnly }" />
				<NcRichText
					v-else
					class="book-notes__rendered book-notes__expanded-text"
					:text="content"
					useMarkdown
					useExtendedMarkdown />
				<div class="book-notes__footer">
					<span class="book-notes__status">{{ expandedReadOnly ? '' : status }}</span>
					<NcButton v-if="expandedReadOnly" variant="secondary" @click="editExpanded">
						<template #icon>
							<PencilOutlineIcon :size="20" />
						</template>
						{{ t('Edit') }}
					</NcButton>
					<NcButton variant="primary" @click="closeExpanded">
						<template #icon>
							<ArrowCollapseIcon :size="20" />
						</template>
						{{ editing ? t('Back to the sidebar') : t('Close') }}
					</NcButton>
				</div>
			</div>
		</NcModal>
	</div>
</template>

<script>
import { showError } from '@nextcloud/dialogs'
import { loadState } from '@nextcloud/initial-state'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcModal from '@nextcloud/vue/components/NcModal'
import NcRichText from '@nextcloud/vue/components/NcRichText'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import ArrowCollapseIcon from 'vue-material-design-icons/ArrowCollapse.vue'
import ArrowExpandIcon from 'vue-material-design-icons/ArrowExpand.vue'
import CheckIcon from 'vue-material-design-icons/Check.vue'
import PencilOutlineIcon from 'vue-material-design-icons/PencilOutline.vue'
import SyncIcon from 'vue-material-design-icons/Sync.vue'
import { t } from '../l10n.js'
import logger from '../logger.js'
import { errorMessage, fetchHighlights, fetchNotes, saveHighlights, saveNotes } from '../services/api.js'

const SAVE_DELAY = 1000

const KINDS = {
	notes: {
		label: t('Notes'),
		placeholder: t('Write down your thoughts, quotes or a summary …'),
		empty: t('No notes yet.'),
		saved: t('Saved as README.md in the book folder'),
		loadError: t('Could not load the notes'),
		saveError: t('Could not save the notes'),
		fetch: fetchNotes,
		save: saveNotes,
	},
	highlights: {
		label: t('Highlights'),
		placeholder: t('Paste the highlights exported from your reading app, in Markdown …'),
		empty: t('No highlights yet.'),
		saved: t('Saved as highlights.md in the book folder'),
		loadError: t('Could not load the highlights'),
		saveError: t('Could not save the highlights'),
		fetch: fetchHighlights,
		save: saveHighlights,
	},
}

/** whether the Text app is enabled and its editor is loaded into the page (see PageController) */
const TEXT_EDITOR_EXPECTED = loadState('book_library', 'textEditor', false)
/** how long to wait for the script of the Text app */
const TEXT_EDITOR_TIMEOUT = 10000

/**
 * The editor of the Text app. Its script can run after this app's: when
 * the page is opened with a book in the sidebar, the editor is needed
 * before it is there, so wait for it.
 *
 * @return {Promise<((options: object) => Promise<object>)|null>} OCA.Text.createMarkdownContentEditor, null if the Text app is not available
 */
async function textEditorFactory() {
	const started = Date.now()
	for (;;) {
		const factory = window.OCA?.Text?.createMarkdownContentEditor
		if (typeof factory === 'function') {
			return factory
		}
		if (!TEXT_EDITOR_EXPECTED || Date.now() - started > TEXT_EDITOR_TIMEOUT) {
			return null
		}
		await new Promise((resolve) => setTimeout(resolve, 100))
	}
}

/**
 * A Markdown file in the book folder, shown formatted in a tab of the
 * sidebar: the notes (README.md) or the highlights (highlights.md). It is
 * edited with the editor of the Text app, in the sidebar or a large dialog,
 * or in a plain text field if the Text app is not enabled. The files can
 * also be opened and edited with the Text app.
 */
export default {
	name: 'BookNotes',

	components: {
		ArrowCollapseIcon,
		ArrowExpandIcon,
		CheckIcon,
		NcButton,
		NcLoadingIcon,
		NcModal,
		NcRichText,
		NcTextArea,
		PencilOutlineIcon,
		SyncIcon,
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

		/** highlight services to offer a sync button for */
		syncProviders: {
			type: Array,
			default: () => [],
		},

		/** id of the service a sync is running for */
		syncing: {
			type: String,
			default: null,
		},
	},

	emits: ['created', 'sync'],

	data() {
		return {
			loading: true,
			content: '',
			saved: '',
			saving: false,
			editing: false,
			expanded: false,
			/** the large view shows the text without editing it */
			expandedReadOnly: false,
			timer: null,
			hasTextEditor: TEXT_EDITOR_EXPECTED,
			headingId: `book-notes-heading-${Math.random().toString(36).slice(2)}`,
		}
	},

	computed: {
		texts() {
			return KINDS[this.kind]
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
					this.expanded = false
					await this.saveNow(oldId)
				}
				this.load(id)
			},
		},

		editing(editing) {
			if (editing) {
				this.$nextTick(() => this.hasTextEditor
					? this.mountEditor('sidebar', 'editorElement')
					: this.$refs.textarea?.focus())
			} else {
				this.destroyEditor('sidebar')
			}
		},

		expanded(expanded) {
			if (expanded) {
				this.$nextTick(() => this.mountEditor('expanded', 'expandedElement', this.expandedReadOnly))
			} else {
				this.destroyEditor('expanded')
			}
		},
	},

	created() {
		// editor instances are not reactive: Vue's proxies break their private fields
		this.editors = {}
	},

	beforeUnmount() {
		this.saveNow(this.book.id)
		this.destroyEditor('sidebar')
		this.destroyEditor('expanded')
	},

	methods: {
		async load(id) {
			this.loading = true
			this.editing = false
			try {
				const content = await this.texts.fetch(id)
				if (id === this.book.id) {
					this.content = this.saved = content
				}
			} catch (error) {
				showError(errorMessage(error, this.texts.loadError))
			} finally {
				this.loading = false
				// nothing to show yet, so start writing
				this.editing = this.content.trim() === ''
			}
		},

		/**
		 * @param {string} name sidebar or expanded
		 * @param {string} ref the element to mount the editor in
		 * @param {boolean} readOnly show the text without editing it
		 */
		async mountEditor(name, ref, readOnly = false) {
			const element = this.$refs[ref]
			if (!element || this.editors[name]) {
				return
			}
			const factory = await textEditorFactory()
			if (!factory) {
				logger.error('The editor of the Text app did not load')
				this.hasTextEditor = false
				return
			}
			// closed, or mounted by another call, while waiting
			if (this.$refs[ref] !== element || this.editors[name]) {
				return
			}
			try {
				const editor = await factory({
					el: element,
					content: this.content,
					readOnly,
					autofocus: !readOnly,
					onUpdate: ({ markdown }) => this.onEditorUpdate(markdown),
				})
				// closed while it was loading
				if (this.$refs[ref] !== element) {
					editor.destroy()
					return
				}
				this.editors[name] = editor
			} catch (error) {
				logger.error('Could not load the editor of the Text app', { error })
				this.hasTextEditor = false
			}
		},

		destroyEditor(name) {
			this.editors[name]?.destroy()
			delete this.editors[name]
		},

		onEditorUpdate(markdown) {
			if (markdown !== this.content) {
				this.content = markdown
				this.scheduleSave()
			}
		},

		async stopEditing() {
			await this.saveNow(this.book.id)
			this.editing = false
		},

		/**
		 * @param {boolean} readOnly show the text without editing it, with a button to edit it
		 */
		openExpanded(readOnly) {
			this.expandedReadOnly = readOnly
			this.expanded = true
		},

		/**
		 * Edit the text shown in the large view, without the Text app in the sidebar
		 */
		editExpanded() {
			if (!this.hasTextEditor) {
				this.expanded = false
				this.editing = true
				return
			}
			// the editor can't switch to editing once it is created; keep the
			// position, the user wants to edit what they were reading
			const element = this.$refs.expandedElement
			const scrollTop = element.scrollTop
			this.destroyEditor('expanded')
			this.expandedReadOnly = false
			this.$nextTick(async () => {
				await this.mountEditor('expanded', 'expandedElement')
				this.$nextTick(() => {
					element.scrollTop = scrollTop
				})
			})
		},

		closeExpanded() {
			this.saveNow(this.book.id)
			this.expanded = false
			// the sidebar editor still has the content from before
			this.editors.sidebar?.setContent(this.content)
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
	flex-wrap: wrap;
	justify-content: flex-end;
	gap: var(--default-grid-baseline);
	margin-bottom: calc(2 * var(--default-grid-baseline));
}

.book-notes__empty {
	color: var(--color-text-maxcontrast);
}

.book-notes__editor :deep(textarea) {
	min-height: 50vh;
}

.book-notes__wysiwyg {
	min-height: 50vh;
	overflow: hidden;
	border: 1px solid var(--color-border-maxcontrast);
	border-radius: var(--border-radius-large);
}

/*
 * While editing, the editor fills the height of the tab and the text
 * scrolls inside it: the menu bar of the Text editor and the footer with
 * "Done" stay visible, also for long texts. The editor has to scroll
 * itself, as the sticky menu bar only sticks inside its scrolling parent.
 */
.book-notes--editing {
	display: flex;
	flex-direction: column;
	height: 100%;
	box-sizing: border-box;
}

.book-notes--editing .book-notes__wysiwyg:not(.book-notes__wysiwyg--expanded),
.book-notes--editing .book-notes__editor {
	flex: 1 1 auto;
	min-height: 200px;
}

.book-notes--editing .book-notes__wysiwyg:not(.book-notes__wysiwyg--expanded) {
	overflow: auto;
}

.book-notes--editing .book-notes__editor :deep(textarea) {
	min-height: 200px;
	height: 100%;
}

/*
 * The menu bar of the Text editor has a backdrop filter, so the rounded
 * corners of the border don't clip it and its background covers them.
 */
.book-notes__wysiwyg :deep(.text-menubar) {
	border-start-start-radius: calc(var(--border-radius-large) - 1px);
	border-start-end-radius: calc(var(--border-radius-large) - 1px);
}

/*
 * The Text editor always shows an outline of the headings at its right
 * edge, there is no option to turn it off. The sidebar is too narrow for
 * it, it would cover the text; the large editor keeps it.
 */
.book-notes__wysiwyg:not(.book-notes__wysiwyg--expanded) :deep(.editor__toc-container) {
	display: none;
}

.book-notes__wysiwyg--expanded {
	flex: 1 1 auto;
	min-height: 0;
	overflow: auto;
}

.book-notes__footer {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline);
	margin-top: var(--default-grid-baseline);
}

.book-notes__status {
	margin-inline-end: auto;
	color: var(--color-text-maxcontrast);
}

/* the status wraps in the narrow sidebar, the buttons keep their labels */
.book-notes__footer :deep(.button-vue) {
	flex-shrink: 0;
}

.book-notes__expanded {
	display: flex;
	flex-direction: column;
	gap: calc(2 * var(--default-grid-baseline));
	height: 80vh;
	padding: calc(4 * var(--default-grid-baseline));
	box-sizing: border-box;
}

/* without the Text app */
.book-notes__expanded-text {
	flex: 1 1 auto;
	min-height: 0;
	overflow: auto;
}

.book-notes__expanded-heading {
	margin: 0;
	font-size: 1.2em;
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
