<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="book-cover" :class="{ 'book-cover--placeholder': !showImage }" :style="placeholderStyle">
		<img
			v-if="showImage"
			:src="url"
			alt=""
			loading="lazy"
			@error="failed = true">
		<div v-else class="book-cover__text">
			<span class="book-cover__title">{{ book.title }}</span>
			<span v-if="book.author" class="book-cover__author">{{ book.author }}</span>
		</div>
	</div>
</template>

<script>
import { coverUrl } from '../services/api.js'

/**
 * Stable color for books without a cover, derived from the title
 *
 * @param {string} text the title
 */
function hue(text) {
	let hash = 0
	for (const char of text) {
		hash = (hash * 31 + char.codePointAt(0)) | 0
	}
	return Math.abs(hash) % 360
}

export default {
	name: 'BookCover',

	props: {
		book: {
			type: Object,
			required: true,
		},

		/** image to show instead of the stored cover, e.g. a preview of a new one */
		src: {
			type: String,
			default: null,
		},
	},

	data() {
		return {
			failed: false,
		}
	},

	computed: {
		showImage() {
			return this.src !== null || (this.book.hasCover && !this.failed)
		},

		url() {
			return this.src ?? coverUrl(this.book)
		},

		placeholderStyle() {
			if (this.showImage) {
				return {}
			}
			const h = hue(this.book.title ?? '')
			return {
				background: `linear-gradient(160deg, hsl(${h} 45% 42%), hsl(${(h + 40) % 360} 50% 28%))`,
			}
		},
	},

	watch: {
		'book.coverVersion': function() {
			this.failed = false
		},
	},
}
</script>

<style scoped>
.book-cover {
	position: relative;
	aspect-ratio: 2 / 3;
	width: 100%;
	overflow: hidden;
	border-radius: var(--border-radius-large);
	background-color: var(--color-background-dark);
	box-shadow: 0 2px 8px var(--color-box-shadow);
}

.book-cover img {
	width: 100%;
	height: 100%;
	object-fit: cover;
	display: block;
}

.book-cover__text {
	display: flex;
	flex-direction: column;
	justify-content: space-between;
	height: 100%;
	padding: calc(3 * var(--default-grid-baseline));
	box-sizing: border-box;
	color: #fff;
	text-align: center;
	/* the spine */
	border-inline-start: 6px solid rgba(0, 0, 0, .2);
}

.book-cover__title {
	font-weight: bold;
	font-size: 1.1em;
	line-height: 1.3;
	/* break long words only if they don't fit, with a hyphen where the language allows it */
	overflow-wrap: break-word;
	hyphens: auto;
	display: -webkit-box;
	-webkit-line-clamp: 6;
	-webkit-box-orient: vertical;
	overflow: hidden;
}

.book-cover__author {
	font-size: .9em;
	opacity: .85;
}
</style>
