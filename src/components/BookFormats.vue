<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="book-formats" :aria-labelledby="`book-formats-${book.id}`">
		<h3 :id="`book-formats-${book.id}`" class="book-formats__heading">
			{{ t('Formats') }}
		</h3>
		<div class="book-formats__buttons">
			<NcButton
				v-for="format in options"
				:key="format.value"
				variant="tertiary"
				:pressed="format.owned"
				:disabled="format.locked"
				:title="format.title"
				@click="toggle(format.value)">
				<template #icon>
					<component :is="format.icon" :size="20" />
				</template>
				{{ format.label }}
			</NcButton>
		</div>

		<NcButton
			v-if="missingEpub"
			class="book-formats__upload"
			variant="tertiary"
			alignment="start"
			@click="$emit('addEpub')">
			<template #icon>
				<BookArrowUpOutlineIcon :size="20" />
			</template>
			{{ t('Add EPUB file') }}
		</NcButton>

		<ul v-if="linkable.length" class="book-formats__links">
			<li v-for="format in linkable" :key="format.value" class="book-formats__link">
				<form v-if="editing === format.value" class="book-formats__form" @submit.prevent="saveLink">
					<NcTextField
						ref="linkField"
						v-model="pendingLink"
						type="url"
						:label="t('Link to the audiobook')"
						placeholder="https://"
						:error="pendingLink.trim() !== '' && !validLink"
						:helperText="pendingLink.trim() !== '' && !validLink ? t('Please enter a link starting with https://') : ''"
						@keydown.esc.stop="editing = null" />
					<NcButton
						type="submit"
						variant="tertiary"
						:disabled="!validLink"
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
						@click="editing = null">
						<template #icon>
							<CloseIcon :size="20" />
						</template>
					</NcButton>
				</form>
				<template v-else-if="format.link">
					<a
						class="book-formats__open"
						:href="format.link.url"
						target="_blank"
						rel="noopener noreferrer"
						:title="format.link.url">
						<component :is="format.icon" :size="20" />
						<span>{{ format.linkLabel }}</span>
						<OpenInNewIcon :size="16" />
					</a>
					<NcActions :aria-label="t('Change the link')">
						<NcActionButton closeAfterClick @click="editLink(format.value)">
							<template #icon>
								<PencilOutlineIcon :size="20" />
							</template>
							{{ t('Change link') }}
						</NcActionButton>
						<NcActionButton closeAfterClick @click="removeLink(format.value)">
							<template #icon>
								<LinkVariantOffIcon :size="20" />
							</template>
							{{ t('Remove link') }}
						</NcActionButton>
					</NcActions>
				</template>
				<NcButton
					v-else
					variant="tertiary"
					alignment="start"
					@click="editLink(format.value)">
					<template #icon>
						<LinkVariantPlusIcon :size="20" />
					</template>
					{{ t('Add a link to the audiobook') }}
				</NcButton>
			</li>
		</ul>
	</section>
</template>

<script>
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import BookArrowUpOutlineIcon from 'vue-material-design-icons/BookArrowUpOutline.vue'
import CheckIcon from 'vue-material-design-icons/Check.vue'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import LinkVariantOffIcon from 'vue-material-design-icons/LinkVariantOff.vue'
import LinkVariantPlusIcon from 'vue-material-design-icons/LinkVariantPlus.vue'
import OpenInNewIcon from 'vue-material-design-icons/OpenInNew.vue'
import PencilOutlineIcon from 'vue-material-design-icons/PencilOutline.vue'
import { FORMAT_EBOOK, FORMATS, isWebLink, linkLabel } from '../formats.js'
import { t } from '../l10n.js'
import { updateFormats } from '../store.js'

/**
 * The formats the user has a book in, and the links to read or listen to it
 */
export default {
	name: 'BookFormats',

	components: {
		BookArrowUpOutlineIcon,
		CheckIcon,
		CloseIcon,
		LinkVariantOffIcon,
		LinkVariantPlusIcon,
		NcActionButton,
		NcActions,
		NcButton,
		NcTextField,
		OpenInNewIcon,
		PencilOutlineIcon,
	},

	props: {
		book: {
			type: Object,
			required: true,
		},
	},

	emits: ['addEpub'],

	data() {
		return {
			/** the format whose link is being edited */
			editing: null,
			pendingLink: '',
		}
	},

	computed: {
		options() {
			return FORMATS.map((format) => {
				const link = this.book.links.find((l) => l.format === format.value) ?? null
				const owned = this.book.formats.includes(format.value)
				// the EPUB file in the book folder makes it an ebook
				const hasFile = format.value === FORMAT_EBOOK && Boolean(this.book.fileId)
				const last = owned && this.book.formats.length === 1
				return {
					...format,
					owned,
					locked: hasFile || last,
					title: hasFile
						? t('The EPUB file is in the book folder')
						: (last ? t('A book needs at least one format') : ''),
					link,
					linkLabel: link ? linkLabel(link) : '',
				}
			})
		},

		/** an ebook the user has, but not its file in the library */
		missingEpub() {
			return this.book.formats.includes(FORMAT_EBOOK) && !this.book.fileId
		},

		linkable() {
			return this.options.filter((format) => format.owned && format.linkable)
		},

		validLink() {
			return isWebLink(this.pendingLink)
		},
	},

	watch: {
		'book.id': function() {
			this.editing = null
		},
	},

	methods: {
		toggle(value) {
			const formats = this.book.formats.includes(value)
				? this.book.formats.filter((format) => format !== value)
				: [...this.book.formats, value]
			updateFormats(this.book, { formats })
		},

		editLink(value) {
			this.pendingLink = this.book.links.find((link) => link.format === value)?.url ?? ''
			this.editing = value
			this.$nextTick(() => this.$refs.linkField?.[0]?.focus())
		},

		saveLink() {
			if (!this.validLink) {
				return
			}
			updateFormats(this.book, { links: { [this.editing]: this.pendingLink.trim() } })
			this.editing = null
		},

		removeLink(value) {
			updateFormats(this.book, { links: { [value]: null } })
		},
	},
}
</script>

<style scoped>
.book-formats__heading {
	margin: 0;
	font-size: inherit;
	font-weight: bold;
}

.book-formats__buttons {
	display: flex;
	flex-wrap: wrap;
	gap: var(--default-grid-baseline);
	margin-top: var(--default-grid-baseline);
}

.book-formats__links,
.book-formats__upload {
	margin-top: var(--default-grid-baseline);
}

.book-formats__link {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline);
	min-height: var(--default-clickable-area);
}

.book-formats__open {
	display: flex;
	align-items: center;
	gap: calc(2 * var(--default-grid-baseline));
	min-width: 0;
	padding: 0 calc(3 * var(--default-grid-baseline));
	border-radius: var(--border-radius-element, var(--border-radius-large));
	line-height: var(--default-clickable-area);
}

.book-formats__open span {
	overflow: hidden;
	white-space: nowrap;
	text-overflow: ellipsis;
}

.book-formats__open:hover,
.book-formats__open:focus-visible {
	background-color: var(--color-background-hover);
}

.book-formats__form {
	display: flex;
	flex: 1;
	align-items: flex-start;
	gap: var(--default-grid-baseline);
}
</style>
