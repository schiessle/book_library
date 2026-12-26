<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcDialog
		:open="true"
		:name="t('Rate the book')"
		size="small"
		:buttons="buttons"
		@update:open="onOpenChange">
		<div class="rate-book">
			<BookCover :book="book" class="rate-book__cover" />
			<p class="rate-book__question">
				{{ t('You finished "{title}". How did you like it?', { title: book.title }) }}
			</p>
			<StarRating
				:modelValue="rating"
				:size="48"
				:label="t('Rating')"
				@preview="preview = $event"
				@update:modelValue="rate" />
			<p class="rate-book__caption" aria-live="polite">
				{{ caption }}
			</p>
		</div>
	</NcDialog>
</template>

<script>
import NcDialog from '@nextcloud/vue/components/NcDialog'
import BookCover from './BookCover.vue'
import StarRating from './StarRating.vue'
import { t } from '../l10n.js'
import { updateReading } from '../store.js'

/** time to show the chosen stars before the dialog closes */
const CLOSE_DELAY = 600

export default {
	name: 'RateBookDialog',

	components: {
		BookCover,
		NcDialog,
		StarRating,
	},

	props: {
		book: {
			type: Object,
			required: true,
		},
	},

	emits: ['close'],

	data() {
		return {
			rating: this.book.rating ?? null,
			preview: 0,
			closing: null,
		}
	},

	computed: {
		caption() {
			const captions = [
				'',
				t('Did not like it'),
				t('It was OK'),
				t('Liked it'),
				t('Really liked it'),
				t('It was amazing'),
			]
			return captions[this.preview || this.rating || 0]
		},

		buttons() {
			return [{ label: t('Skip'), callback: () => this.$emit('close') }]
		},
	},

	beforeUnmount() {
		clearTimeout(this.closing)
	},

	methods: {
		rate(rating) {
			this.rating = rating
			updateReading(this.book, { rating })
			clearTimeout(this.closing)
			this.closing = setTimeout(() => this.$emit('close'), CLOSE_DELAY)
		},

		onOpenChange(open) {
			if (!open) {
				this.$emit('close')
			}
		},
	},
}
</script>

<style scoped>
.rate-book {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: calc(2 * var(--default-grid-baseline));
	padding-bottom: var(--default-grid-baseline);
	text-align: center;
}

.rate-book__cover {
	width: 96px;
}

.rate-book__question {
	margin: 0;
}

.rate-book__caption {
	min-height: 1.5em;
	margin: 0;
	color: var(--color-text-maxcontrast);
}
</style>
