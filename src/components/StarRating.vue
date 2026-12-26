<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div
		class="star-rating"
		:class="{ 'star-rating--large': size >= 40 }"
		role="radiogroup"
		:aria-label="label"
		@mouseleave="hovered = 0">
		<button
			v-for="star in stars"
			:key="star"
			ref="stars"
			type="button"
			role="radio"
			class="star-rating__star"
			:class="{ 'star-rating__star--filled': star <= shown, 'star-rating__star--preview': hovered > 0 && star <= hovered }"
			:aria-checked="star === modelValue ? 'true' : 'false'"
			:aria-label="starLabel(star)"
			:title="starLabel(star)"
			:tabindex="star === (modelValue || 1) ? 0 : -1"
			@mouseenter="hovered = star"
			@click="select(star)"
			@keydown="onKeydown($event, star)">
			<StarIcon v-if="star <= shown" :size="size" />
			<StarOutlineIcon v-else :size="size" />
		</button>
	</div>
</template>

<script>
import StarIcon from 'vue-material-design-icons/Star.vue'
import StarOutlineIcon from 'vue-material-design-icons/StarOutline.vue'
import { n } from '../l10n.js'

export const MAX_RATING = 5

/**
 * Clickable 1-5 star rating. Hovering a star previews the rating up to that star,
 * the arrow keys change it like in any radio group.
 */
export default {
	name: 'StarRating',

	components: {
		StarIcon,
		StarOutlineIcon,
	},

	props: {
		/** current rating, null or 0 if not rated */
		modelValue: {
			type: Number,
			default: null,
		},

		/** icon size in px */
		size: {
			type: Number,
			default: 24,
		},

		/** accessible name of the whole rating */
		label: {
			type: String,
			required: true,
		},
	},

	emits: ['update:modelValue', 'preview'],

	data() {
		return {
			hovered: 0,
			stars: Array.from({ length: MAX_RATING }, (_, index) => index + 1),
		}
	},

	computed: {
		/** stars shown as filled: the hovered one wins over the saved rating */
		shown() {
			return this.hovered || this.modelValue || 0
		},
	},

	watch: {
		hovered(star) {
			this.$emit('preview', star)
		},
	},

	methods: {
		starLabel(star) {
			return n('%n star', '%n stars', star)
		},

		select(star) {
			this.$emit('update:modelValue', star)
		},

		/**
		 * arrow keys move between the stars like in any radio group
		 *
		 * @param {KeyboardEvent} event the key event
		 * @param {number} star the star which has the focus
		 */
		onKeydown(event, star) {
			const step = { ArrowRight: 1, ArrowUp: 1, ArrowLeft: -1, ArrowDown: -1 }[event.key]
			if (!step) {
				return
			}
			event.preventDefault()
			const next = Math.min(MAX_RATING, Math.max(1, star + step))
			this.$refs.stars[next - 1]?.focus()
			this.select(next)
		},
	},
}
</script>

<style scoped>
.star-rating {
	display: inline-flex;
	align-items: center;
}

.star-rating__star {
	display: flex;
	align-items: center;
	justify-content: center;
	min-width: var(--default-clickable-area);
	min-height: var(--default-clickable-area);
	margin: 0;
	padding: 2px;
	border: none;
	border-radius: var(--border-radius-element, var(--border-radius-large));
	background: none;
	color: var(--color-text-maxcontrast);
	cursor: pointer;
	transition: transform var(--animation-quick) ease, color var(--animation-quick) ease;
}

.star-rating__star--filled {
	color: var(--color-favorite, #ffcc00);
}

.star-rating__star:hover,
.star-rating__star:focus,
.star-rating__star:active {
	background: none !important;
}

.star-rating__star:focus-visible {
	outline: 2px solid var(--color-main-text);
	outline-offset: -2px;
}

/* the large stars of the rating dialog grow a little while previewing */
.star-rating--large .star-rating__star {
	padding: 4px;
}

.star-rating--large .star-rating__star--preview {
	transform: scale(1.12);
}
</style>
