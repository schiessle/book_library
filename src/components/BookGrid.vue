<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<ul class="book-grid" :class="{ 'book-grid--row': row }">
		<li v-for="book in books" :key="book.id">
			<BookCard :book="book" />
		</li>
	</ul>
</template>

<script>
import BookCard from './BookCard.vue'

export default {
	name: 'BookGrid',

	components: {
		BookCard,
	},

	props: {
		books: {
			type: Array,
			required: true,
		},

		/** show the books in a single, horizontally scrolling row */
		row: {
			type: Boolean,
			default: false,
		},
	},

	watch: {
		/**
		 * A row which shows its first books keeps showing them when a book
		 * is added in front, e.g. under "Recently added". Without this the
		 * browser snaps back to the book which was first before.
		 */
		books: {
			flush: 'pre',
			handler() {
				const element = this.$el
				if (!this.row || !element || Math.abs(element.scrollLeft) > 1) {
					return
				}
				this.$nextTick(() => {
					element.scrollLeft = 0
				})
			},
		},
	},
}
</script>

<style scoped>
.book-grid {
	--book-width: 160px;
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(var(--book-width), 1fr));
	gap: calc(2 * var(--default-grid-baseline));
}

.book-grid--row {
	grid-template-columns: none;
	grid-auto-flow: column;
	grid-auto-columns: var(--book-width);
	overflow-x: auto;
	padding-bottom: calc(2 * var(--default-grid-baseline));
	scroll-snap-type: x proximity;
}

.book-grid--row > li {
	scroll-snap-align: start;
}

@media (max-width: 512px) {
	.book-grid {
		--book-width: 120px;
	}
}
</style>
