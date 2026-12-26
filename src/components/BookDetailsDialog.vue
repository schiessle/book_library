<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcDialog
		:name="isNew ? t('Add paper book') : t('Edit details')"
		size="normal"
		isForm
		:closeOnClickOutside="false"
		@submit="submit"
		@update:open="open => !open && $emit('close')">
		<div class="book-details-form">
			<div class="book-details-form__cover">
				<BookCover :book="previewBook" :src="coverPreview" />
				<NcButton variant="secondary" wide @click="$refs.coverInput.click()">
					<template #icon>
						<ImageEditOutlineIcon :size="20" />
					</template>
					{{ hasCover ? t('Change cover') : t('Choose cover') }}
				</NcButton>
				<input
					ref="coverInput"
					type="file"
					class="hidden-visually"
					accept="image/jpeg,image/png,image/webp"
					@change="onCoverPicked">
			</div>

			<div class="book-details-form__fields">
				<NcTextField
					ref="titleField"
					v-model="fields.title"
					:label="t('Title')"
					:required="isPaper"
					:placeholder="isPaper ? '' : t('Title from the EPUB file')" />

				<NcSelect
					v-model="fields.authors"
					:options="authorOptions"
					:inputLabel="t('Authors')"
					:placeholder="t('Add authors')"
					:multiple="true"
					:taggable="true"
					:pushTags="true"
					keepOpen />

				<NcTextField
					v-model="fields.isbn"
					:label="t('ISBN')"
					inputmode="numeric"
					:error="isbnInvalid"
					:helperText="isbnInvalid ? t('This is not a valid ISBN') : ''" />

				<div class="book-details-form__row">
					<NcTextField
						v-model="fields.publisher"
						:label="t('Publisher')" />
					<NcTextField
						v-model="fields.published"
						:label="t('Published')"
						:placeholder="t('e.g. {year}', { year: new Date().getFullYear() })" />
				</div>

				<NcSelect
					v-model="fields.language"
					:options="languageOptions"
					:inputLabel="t('Language')"
					:placeholder="t('Choose a language')" />

				<NcSelect
					v-if="isNew"
					v-model="fields.shelf"
					:options="shelfOptions"
					:inputLabel="t('Shelf')"
					:clearable="false"
					:taggable="true"
					:createOption="label => ({ value: label, label })" />

				<NcTextArea
					v-model="fields.description"
					:label="t('Description')"
					resize="vertical"
					rows="4" />

				<p v-if="!isNew && !isPaper" class="book-details-form__hint">
					{{ t('Your changes are saved in the file metadata.opf in the book folder and take precedence over the EPUB file. Empty fields show the details from the EPUB file.') }}
				</p>
			</div>
		</div>

		<template #actions>
			<NcButton @click="$emit('close')">
				{{ t('Cancel') }}
			</NcButton>
			<NcButton type="submit" variant="primary" :disabled="!canSave">
				<template v-if="saving" #icon>
					<NcLoadingIcon :size="20" />
				</template>
				{{ isNew ? t('Add book') : t('Save') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import ImageEditOutlineIcon from 'vue-material-design-icons/ImageEditOutline.vue'
import BookCover from './BookCover.vue'
import { normalizeIsbn } from '../isbn.js'
import { t } from '../l10n.js'
import { languageName, languageOptions } from '../languages.js'
import { authors, createPaperBook, setCover, state, updateBook } from '../store.js'

const NO_SHELF = ''

export default {
	name: 'BookDetailsDialog',

	components: {
		BookCover,
		ImageEditOutlineIcon,
		NcButton,
		NcDialog,
		NcLoadingIcon,
		NcSelect,
		NcTextArea,
		NcTextField,
	},

	props: {
		/** the book to edit, null to add a paper book */
		book: {
			type: Object,
			default: null,
		},

		/** shelf of a new book */
		shelf: {
			type: String,
			default: null,
		},
	},

	emits: ['close', 'created'],

	data() {
		const book = this.book
		const language = book?.language ?? null
		return {
			fields: {
				title: book?.title ?? '',
				authors: book?.authors.map((author) => author.name) ?? [],
				isbn: book?.isbn ?? '',
				publisher: book?.publisher ?? '',
				published: book?.published ?? '',
				language: language === null ? null : { value: language, label: languageName(language) },
				description: book?.description ?? '',
				shelf: this.shelf ? { value: this.shelf, label: this.shelf } : { value: NO_SHELF, label: t('Not on a shelf') },
			},

			coverFile: null,
			coverPreview: null,
			saving: false,
		}
	},

	computed: {
		isNew() {
			return this.book === null
		},

		isPaper() {
			return this.isNew || this.book.format === 'paper'
		},

		hasCover() {
			return this.coverFile !== null || Boolean(this.book?.hasCover)
		},

		/** what the cover placeholder shows */
		previewBook() {
			return {
				...(this.book ?? { id: 0, coverVersion: 0 }),
				title: this.fields.title || this.book?.title || t('New book'),
				author: this.fields.authors.join(', '),
				hasCover: this.hasCover,
			}
		},

		authorOptions() {
			return authors.value.map((author) => author.name)
		},

		languageOptions() {
			const options = languageOptions()
			const current = this.fields.language
			if (current && !options.some((option) => option.value === current.value)) {
				options.unshift(current)
			}
			return options
		},

		shelfOptions() {
			return [
				{ value: NO_SHELF, label: t('Not on a shelf') },
				...state.shelves.map((shelf) => ({ value: shelf.name, label: shelf.name })),
			]
		},

		isbnInvalid() {
			const isbn = this.fields.isbn.trim()
			return isbn !== '' && normalizeIsbn(isbn) === null
		},

		/** the changed metadata, for a new book all of it */
		changes() {
			const fields = this.fields
			const values = {
				title: fields.title.trim(),
				authors: fields.authors.map((name) => name.trim()).filter(Boolean),
				isbn: normalizeIsbn(fields.isbn.trim()) ?? fields.isbn.trim(),
				publisher: fields.publisher.trim(),
				published: fields.published.trim(),
				language: fields.language?.value ?? '',
				description: fields.description.trim(),
			}
			if (this.isNew) {
				return values
			}
			const book = this.book
			const changes = {}
			for (const [field, value] of Object.entries(values)) {
				const current = field === 'authors' ? book.authors.map((author) => author.name) : (book[field] ?? '')
				if (JSON.stringify(value) !== JSON.stringify(current)) {
					changes[field] = value
				}
			}
			return changes
		},

		canSave() {
			const hasTitle = !this.isPaper || this.fields.title.trim() !== ''
			const changed = this.isNew || Object.keys(this.changes).length > 0 || this.coverFile !== null
			return hasTitle && changed && !this.isbnInvalid && !this.saving
		},
	},

	mounted() {
		this.$nextTick(() => this.$refs.titleField?.focus())
	},

	beforeUnmount() {
		if (this.coverPreview) {
			URL.revokeObjectURL(this.coverPreview)
		}
	},

	methods: {
		onCoverPicked(event) {
			const file = event.target.files[0]
			event.target.value = ''
			if (!file) {
				return
			}
			if (this.coverPreview) {
				URL.revokeObjectURL(this.coverPreview)
			}
			this.coverFile = file
			this.coverPreview = URL.createObjectURL(file)
		},

		async submit() {
			if (!this.canSave) {
				return
			}
			this.saving = true
			try {
				if (this.isNew) {
					const book = await createPaperBook({ ...this.changes, shelf: this.fields.shelf?.value || null }, this.coverFile)
					this.$emit('created', book)
				} else {
					if (Object.keys(this.changes).length > 0) {
						await updateBook(this.book.id, this.changes)
					}
					if (this.coverFile) {
						await setCover(this.book, this.coverFile)
					}
				}
				this.$emit('close')
			} catch {
				// the error is shown by the store, the dialog stays open
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped lang="scss">
.book-details-form {
	display: flex;
	gap: calc(4 * var(--default-grid-baseline));
	padding-block: calc(2 * var(--default-grid-baseline));

	&__cover {
		display: flex;
		flex: 0 0 160px;
		flex-direction: column;
		gap: calc(2 * var(--default-grid-baseline));
	}

	&__fields {
		display: flex;
		flex: 1 1 auto;
		flex-direction: column;
		gap: calc(2 * var(--default-grid-baseline));
		min-width: 0;
	}

	&__row {
		display: grid;
		grid-template-columns: 2fr 1fr;
		gap: calc(2 * var(--default-grid-baseline));
	}

	&__hint {
		color: var(--color-text-maxcontrast);
	}

	@media (width <= 600px) {
		flex-direction: column;

		&__cover {
			flex-basis: auto;
			width: 140px;
			align-self: center;
		}
	}
}
</style>
