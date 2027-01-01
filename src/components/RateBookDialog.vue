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
				{{ question }}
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
			<p v-if="audience" class="rate-book__audience">
				{{ t('{users} can see your rating', { users: audience }) }}
			</p>
		</div>
	</NcDialog>
</template>

<script>
import NcDialog from '@nextcloud/vue/components/NcDialog'
import BookCover from './BookCover.vue'
import StarRating from './StarRating.vue'
import { t } from '../l10n.js'
import { ratingAudience, STATUS_READ } from '../status.js'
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
			readEarlier: false,
		}
	},

	computed: {
		/** who sees the rating, empty if nobody */
		audience() {
			return ratingAudience(this.book)
		},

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

		question() {
			return this.readEarlier
				? t('You read "{title}" earlier. How did you like it?', { title: this.book.title })
				: t('You finished "{title}". How did you like it?', { title: this.book.title })
		},

		buttons() {
			const skip = { label: t('Skip'), callback: () => this.$emit('close') }
			if (this.readEarlier) {
				return [skip]
			}
			return [{
				label: t('I read it earlier'),
				// the dialog stays open for the rating
				callback: () => {
					this.markReadEarlier()
					return false
				},
			}, skip]
		},
	},

	beforeUnmount() {
		clearTimeout(this.closing)
	},

	methods: {
		/**
		 * A book read before, e.g. added when starting with the app: it
		 * keeps no finish date, so it doesn't count for the current year.
		 * The status is sent again, in case saving it is still in progress.
		 */
		markReadEarlier() {
			this.readEarlier = true
			updateReading(this.book, { status: STATUS_READ, finishedAt: null })
		},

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

.rate-book__audience {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-small, 13px);
}
</style>
