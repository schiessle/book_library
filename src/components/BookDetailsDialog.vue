<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcDialog
		:name="dialogName"
		size="normal"
		isForm
		:closeOnClickOutside="false"
		@submit="submit"
		@update:open="open => !open && $emit('close')">
		<section v-if="lookupEnabled" class="book-search" :aria-label="t('Search online')">
			<div class="book-search__bar">
				<NcTextField
					v-model="query"
					:label="t('Search online')"
					:placeholder="t('Title and author, or ISBN')"
					@keydown.enter.prevent="search" />
				<NcButton :disabled="searching" @click="search">
					<template #icon>
						<NcLoadingIcon v-if="searching" :size="20" />
						<MagnifyIcon v-else :size="20" />
					</template>
					{{ t('Search') }}
				</NcButton>
			</div>
			<p class="book-search__hint">
				{{ appliedSource ? t('Details from {source}. Check them before saving.', { source: sourceName(appliedSource) }) : t('Searches {sources}', { sources: lookupSources }) }}
			</p>
			<p v-if="results !== null && results.length === 0" class="book-search__hint">
				{{ t('No books found. Try fewer words or the ISBN.') }}
			</p>
			<ul v-else-if="results" class="book-search__results">
				<li v-for="(result, index) in results" :key="index">
					<button type="button" class="book-search__result" @click="apply(result)">
						<span class="book-search__thumbnail">
							<img
								v-if="result.cover && !brokenCovers.includes(result.cover)"
								:src="lookupCoverUrl(result.cover)"
								alt=""
								loading="lazy"
								@error="brokenCovers.push(result.cover)">
							<BookOutlineIcon v-else :size="24" />
						</span>
						<span class="book-search__text">
							<strong>{{ result.title }}</strong>
							<span v-if="result.authors.length">{{ result.authors.join(', ') }}</span>
							<span class="book-search__meta">{{ resultDetails(result) }}</span>
						</span>
					</button>
				</li>
			</ul>
		</section>

		<NcNoteCard v-if="duplicate" type="warning" class="book-details-duplicate">
			<p>{{ t('"{title}" is already in your library.', { title: duplicate.title }) }}</p>
			<NcButton class="book-details-duplicate__action" @click="useDuplicate">
				{{ addsToDuplicate ? t('Add to this book') : t('Show book') }}
			</NcButton>
		</NcNoteCard>

		<div class="book-details-form">
			<div class="book-details-form__cover">
				<div class="book-details-form__cover-image">
					<BookCover :book="previewBook" :src="coverPreview" />
					<NcLoadingIcon v-if="loadingCover" class="book-details-form__cover-loading" :size="32" />
				</div>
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
					:required="withoutEpub"
					:placeholder="withoutEpub ? '' : t('Title from the EPUB file')" />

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

				<fieldset v-if="isNew" class="book-details-form__formats">
					<legend>{{ t('Formats') }}</legend>
					<div class="book-details-form__format-buttons">
						<NcButton
							v-for="format in formatOptions"
							:key="format.value"
							variant="tertiary"
							:pressed="fields.formats.includes(format.value)"
							:disabled="isLastFormat(format.value)"
							:title="isLastFormat(format.value) ? t('A book needs at least one format') : ''"
							@click="toggleFormat(format.value)">
							<template #icon>
								<component :is="format.icon" :size="20" />
							</template>
							{{ format.label }}
						</NcButton>
					</div>
					<NcTextField
						v-for="format in linkableFormats"
						:key="format.value"
						v-model="fields.links[format.value]"
						type="url"
						:label="t('Link to the audiobook')"
						placeholder="https://"
						:error="linkInvalid(format.value)"
						:helperText="linkInvalid(format.value) ? t('Please enter a link starting with https://') : t('Optional, e.g. to Spotify or Audible')" />
				</fieldset>

				<NcTextArea
					v-model="fields.description"
					:label="t('Description')"
					resize="vertical"
					rows="4" />

				<p v-if="!isNew && !withoutEpub" class="book-details-form__hint">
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
				{{ isNew ? (duplicate ? t('Add anyway') : t('Add book')) : t('Save') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script>
import { showError } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import BookOutlineIcon from 'vue-material-design-icons/BookOutline.vue'
import ImageEditOutlineIcon from 'vue-material-design-icons/ImageEditOutline.vue'
import MagnifyIcon from 'vue-material-design-icons/Magnify.vue'
import BookCover from './BookCover.vue'
import { findDuplicate } from '../duplicates.js'
import { FORMAT_AUDIO, FORMAT_PAPER, FORMATS, isWebLink } from '../formats.js'
import { normalizeIsbn } from '../isbn.js'
import { t } from '../l10n.js'
import { languageName, languageOptions } from '../languages.js'
import { errorMessage, fetchLookupCover, lookupCoverUrl, searchOnline } from '../services/api.js'
import { authors, createPaperBook, setCover, state, updateBook, updateFormats } from '../store.js'

const NO_SHELF = ''
const SOURCE_NAMES = { openlibrary: 'Open Library', dnb: 'Deutsche Nationalbibliothek', googlebooks: 'Google Books' }

export default {
	name: 'BookDetailsDialog',

	components: {
		BookCover,
		BookOutlineIcon,
		ImageEditOutlineIcon,
		MagnifyIcon,
		NcButton,
		NcDialog,
		NcLoadingIcon,
		NcNoteCard,
		NcSelect,
		NcTextArea,
		NcTextField,
	},

	props: {
		/** the book to edit, null to add a book without EPUB file */
		book: {
			type: Object,
			default: null,
		},

		/** formats of a new book */
		formats: {
			type: Array,
			default: () => [FORMAT_PAPER],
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
				formats: [...this.formats],
				links: { audio: '' },
			},

			formatOptions: FORMATS,

			coverFile: null,
			coverPreview: null,
			saving: false,
			query: book ? (book.isbn ?? [book.title, book.authors[0]?.name].filter(Boolean).join(' ')) : '',
			searching: false,
			results: null,
			brokenCovers: [],
			appliedSource: null,
			loadingCover: false,
		}
	},

	computed: {
		isNew() {
			return this.book === null
		},

		lookupEnabled() {
			return state.lookup.enabled
		},

		lookupSources() {
			return state.lookup.sources.join(', ')
		},

		/** the book in the library the new book is, if it is there already */
		duplicate() {
			if (!this.isNew) {
				return null
			}
			const fields = this.fields
			return findDuplicate({
				title: fields.title,
				authors: fields.authors,
				isbn: normalizeIsbn(fields.isbn.trim()),
			}, state.books)
		},

		/** whether the new book adds formats or a link to the one in the library */
		addsToDuplicate() {
			const duplicate = this.duplicate
			return Boolean(duplicate) && (this.fields.formats.some((format) => !duplicate.formats.includes(format))
				|| Object.keys(this.newLinks).length > 0)
		},

		withoutEpub() {
			return this.isNew || !this.book.fileId
		},

		dialogName() {
			if (!this.isNew) {
				return t('Edit details')
			}
			return this.formats.includes(FORMAT_AUDIO) ? t('Add audiobook') : t('Add paper book')
		},

		linkableFormats() {
			return FORMATS.filter((format) => format.linkable && this.fields.formats.includes(format.value))
		},

		/** the links of a new book, of the chosen formats only */
		newLinks() {
			return Object.fromEntries(this.linkableFormats
				.map((format) => [format.value, this.fields.links[format.value].trim()])
				.filter(([, url]) => url !== ''))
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
			const hasTitle = !this.withoutEpub || this.fields.title.trim() !== ''
			const changed = this.isNew || Object.keys(this.changes).length > 0 || this.coverFile !== null
			const linksValid = !this.isNew || this.linkableFormats.every((format) => !this.linkInvalid(format.value))
			return hasTitle && changed && linksValid && !this.isbnInvalid && !this.saving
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
		lookupCoverUrl,

		/**
		 * Open the book which is in the library already, with the chosen
		 * formats and link added to it
		 */
		useDuplicate() {
			const duplicate = this.duplicate
			if (this.addsToDuplicate) {
				updateFormats(duplicate, {
					formats: [...new Set([...duplicate.formats, ...this.fields.formats])],
					links: this.newLinks,
				})
			}
			this.$emit('created', duplicate)
			this.$emit('close')
		},

		isLastFormat(value) {
			return this.fields.formats.length === 1 && this.fields.formats[0] === value
		},

		toggleFormat(value) {
			if (this.isLastFormat(value)) {
				return
			}
			const formats = this.fields.formats
			this.fields.formats = formats.includes(value)
				? formats.filter((format) => format !== value)
				: FORMATS.map((format) => format.value).filter((format) => format === value || formats.includes(format))
		},

		linkInvalid(format) {
			const url = this.fields.links[format].trim()
			return url !== '' && !isWebLink(url)
		},

		sourceName(source) {
			return SOURCE_NAMES[source] ?? source
		},

		/**
		 * Year, publisher, language, ISBN and catalog of a search result
		 *
		 * @param {object} result the search result
		 */
		resultDetails(result) {
			return [
				result.published?.substring(0, 4),
				result.publisher,
				result.language && languageName(result.language),
				result.isbn && `ISBN ${result.isbn}`,
				this.sourceName(result.source),
			].filter(Boolean).join(' · ')
		},

		async search() {
			const query = this.query.trim() || [this.fields.title, ...this.fields.authors].join(' ').trim()
			if (!query || this.searching) {
				return
			}
			this.query = query
			this.appliedSource = null
			this.searching = true
			try {
				this.results = await searchOnline(query)
			} catch (error) {
				showError(errorMessage(error, t('The online search failed')))
			} finally {
				this.searching = false
			}
		},

		/**
		 * Fill in the details of a search result. Fields the result doesn't know keep their value.
		 *
		 * @param {object} result the search result
		 */
		async apply(result) {
			const fields = this.fields
			fields.title = result.title
			if (result.authors.length) {
				fields.authors = [...result.authors]
			}
			for (const field of ['isbn', 'publisher', 'published', 'description']) {
				if (result[field]) {
					fields[field] = result[field]
				}
			}
			if (result.language) {
				fields.language = { value: result.language, label: languageName(result.language) }
			}
			this.results = null
			this.appliedSource = result.source
			if (result.cover && !this.brokenCovers.includes(result.cover)) {
				this.loadingCover = true
				try {
					this.useCover(await fetchLookupCover(result.cover))
				} catch {
					// no cover then, the user can still choose one
				} finally {
					this.loadingCover = false
				}
			}
		},

		useCover(file) {
			if (this.coverPreview) {
				URL.revokeObjectURL(this.coverPreview)
			}
			this.coverFile = file
			this.coverPreview = URL.createObjectURL(file)
		},

		onCoverPicked(event) {
			const file = event.target.files[0]
			event.target.value = ''
			if (file) {
				this.useCover(file)
			}
		},

		async submit() {
			if (!this.canSave) {
				return
			}
			this.saving = true
			try {
				if (this.isNew) {
					const book = await createPaperBook({
						...this.changes,
						shelf: this.fields.shelf?.value || null,
						formats: this.fields.formats,
						links: this.newLinks,
					}, this.coverFile)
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
.book-details-duplicate {
	p {
		margin: 0;
	}

	&__action {
		margin-top: calc(2 * var(--default-grid-baseline));
	}
}

.book-search {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline);
	padding-top: calc(2 * var(--default-grid-baseline));

	&__bar {
		display: flex;
		align-items: flex-end;
		gap: calc(2 * var(--default-grid-baseline));

		> button {
			flex-shrink: 0;
		}
	}

	&__hint {
		color: var(--color-text-maxcontrast);
	}

	&__results {
		max-height: 300px;
		overflow-y: auto;
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);
	}

	&__result {
		display: flex;
		align-items: center;
		gap: calc(3 * var(--default-grid-baseline));
		width: 100%;
		margin: 0;
		padding: var(--default-grid-baseline) calc(2 * var(--default-grid-baseline));
		border: none;
		border-radius: 0;
		background: none;
		text-align: start;
		font-weight: normal;

		&:hover,
		&:focus-visible {
			background-color: var(--color-background-hover);
		}
	}

	&__thumbnail {
		display: flex;
		flex: 0 0 40px;
		align-items: center;
		justify-content: center;
		height: 60px;
		overflow: hidden;
		border-radius: var(--border-radius);
		background-color: var(--color-background-dark);
		color: var(--color-text-maxcontrast);

		img {
			width: 100%;
			height: 100%;
			object-fit: cover;
		}
	}

	&__text {
		display: flex;
		flex-direction: column;
		min-width: 0;

		> * {
			overflow: hidden;
			text-overflow: ellipsis;
			white-space: nowrap;
		}
	}

	&__meta {
		color: var(--color-text-maxcontrast);
	}
}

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

	&__cover-image {
		position: relative;
	}

	&__cover-loading {
		position: absolute;
		inset: 0;
		background-color: color-mix(in srgb, var(--color-main-background) 60%, transparent);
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

	&__formats {
		display: flex;
		flex-direction: column;
		gap: calc(2 * var(--default-grid-baseline));

		legend {
			margin-bottom: var(--default-grid-baseline);
			font-weight: bold;
		}
	}

	&__format-buttons {
		display: flex;
		flex-wrap: wrap;
		gap: var(--default-grid-baseline);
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
