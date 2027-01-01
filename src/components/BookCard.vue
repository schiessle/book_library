<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="book-card" :class="{ 'book-card--active': active }">
		<router-link
			class="book-card__link"
			:to="{ query: { ...$route.query, book: book.id } }"
			:title="book.author ? `${book.title} – ${book.author}` : book.title">
			<span class="book-card__cover">
				<BookCover :book="book" />
				<span v-if="formats.length || sharingLabel" class="book-card__format" :title="pillLabel">
					<component
						:is="format.icon"
						v-for="format in formats"
						:key="format.value"
						:size="16" />
					<ShareVariantIcon v-if="sharingLabel" :size="16" />
					<span class="hidden-visually">{{ pillLabel }}</span>
				</span>
				<span
					v-if="!isUnread"
					class="book-card__status"
					:class="`book-card__status--${book.status}`"
					:title="status.label">
					<component :is="status.icon" :size="16" />
					<span class="hidden-visually">{{ status.label }}</span>
				</span>
				<span
					v-if="rating"
					class="book-card__rating"
					:title="ratingLabel">
					<template v-for="star in 5" :key="star">
						<StarIcon v-if="star <= rating" class="book-card__star book-card__star--filled" :size="12" />
						<StarOutlineIcon v-else class="book-card__star" :size="12" />
					</template>
					<span class="hidden-visually">{{ ratingLabel }}</span>
				</span>
			</span>
			<span class="book-card__title">{{ book.title }}</span>
		</router-link>
		<NcButton
			v-if="isUnread || inUpNext"
			class="book-card__up-next"
			:class="{ 'book-card__up-next--active': inUpNext }"
			variant="tertiary-no-background"
			size="small"
			:aria-label="inUpNext ? t('Remove from Up next') : t('Add to Up next')"
			:title="inUpNext ? t('Remove from Up next') : t('Add to Up next')"
			:pressed="inUpNext"
			@click="toggleUpNext">
			<template #icon>
				<BookmarkIcon v-if="inUpNext" :size="20" />
				<BookmarkOutlineIcon v-else :size="20" />
			</template>
		</NcButton>
		<AuthorLinks class="book-card__author" :authors="book.authors" placeholder=" " />
	</div>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import BookmarkIcon from 'vue-material-design-icons/Bookmark.vue'
import BookmarkOutlineIcon from 'vue-material-design-icons/BookmarkOutline.vue'
import ShareVariantIcon from 'vue-material-design-icons/ShareVariant.vue'
import StarIcon from 'vue-material-design-icons/Star.vue'
import StarOutlineIcon from 'vue-material-design-icons/StarOutline.vue'
import AuthorLinks from './AuthorLinks.vue'
import BookCover from './BookCover.vue'
import { FORMAT_EBOOK, formatInfo } from '../formats.js'
import { n, t } from '../l10n.js'
import { STATUS_UNREAD, statusInfo, visibleRating } from '../status.js'
import { updateReading } from '../store.js'

export default {
	name: 'BookCard',

	components: {
		AuthorLinks,
		BookCover,
		BookmarkIcon,
		BookmarkOutlineIcon,
		NcButton,
		ShareVariantIcon,
		StarIcon,
		StarOutlineIcon,
	},

	props: {
		book: {
			type: Object,
			required: true,
		},
	},

	computed: {
		isUnread() {
			return this.book.status === STATUS_UNREAD
		},

		/** the formats, unless it is only an ebook, as most books are */
		formats() {
			const formats = this.book.formats
			if (formats.length === 1 && formats[0] === FORMAT_EBOOK) {
				return []
			}
			return formats.map(formatInfo)
		},

		formatsLabel() {
			return this.formats.map((format) => format.label).join(', ')
		},

		/** who shared the book with the user, or who the user shared it with */
		sharingLabel() {
			if (this.book.sharedBy) {
				return t('Shared by {user}', { user: this.book.sharedBy.displayName })
			}
			const names = (this.book.sharedWith ?? []).map((share) => share.displayName)
			return names.length ? t('Shared with {users}', { users: names.join(', ') }) : ''
		},

		pillLabel() {
			return [this.formatsLabel, this.sharingLabel].filter(Boolean).join(' · ')
		},

		active() {
			return Number(this.$route.query.book) === this.book.id
		},

		inUpNext() {
			return this.book.upNext !== null && this.book.upNext !== undefined
		},

		status() {
			return statusInfo(this.book.status)
		},

		rating() {
			return visibleRating(this.book)
		},

		ratingLabel() {
			return n('Rated %n of 5 stars', 'Rated %n of 5 stars', this.rating)
		},
	},

	methods: {
		toggleUpNext() {
			updateReading(this.book, { upNext: !this.inUpNext })
		},
	},
}
</script>

<style scoped>
.book-card {
	position: relative;
	display: flex;
	flex-direction: column;
	gap: 2px;
	min-width: 0;
	padding: var(--default-grid-baseline);
	border-radius: var(--border-radius-large);
	transition: background-color var(--animation-quick);
}

.book-card:hover,
.book-card:focus-within,
.book-card--active {
	background-color: var(--color-background-hover);
}

.book-card__link {
	display: flex;
	flex-direction: column;
	gap: 2px;
	color: var(--color-main-text);
	border-radius: var(--border-radius-large);
}

.book-card__link:focus-visible {
	outline: 2px solid var(--color-main-text);
	outline-offset: 2px;
}

.book-card .book-cover {
	margin-bottom: var(--default-grid-baseline);
	transition: transform var(--animation-quick);
}

.book-card__link:hover .book-cover {
	transform: translateY(-2px);
}

.book-card__cover {
	position: relative;
	display: block;
}

/* keep the title and author of covers without image clear of the badges in the corners */
.book-card__cover :deep(.book-cover__text) {
	padding-block: calc(3 * var(--default-grid-baseline) + 26px);
}

.book-card__status {
	position: absolute;
	inset-inline-start: var(--default-grid-baseline);
	bottom: calc(2 * var(--default-grid-baseline));
	display: flex;
	align-items: center;
	justify-content: center;
	width: 26px;
	height: 26px;
	border-radius: 50%;
	background-color: var(--color-main-background);
	color: var(--color-main-text);
	box-shadow: 0 0 4px var(--color-box-shadow);
}

/* the formats of books which are not just an ebook are shown on the top left corner of the cover */
.book-card__format {
	position: absolute;
	top: calc(2 * var(--default-grid-baseline));
	inset-inline-start: calc(2 * var(--default-grid-baseline));
	display: flex;
	align-items: center;
	justify-content: center;
	gap: 2px;
	min-width: 26px;
	height: 26px;
	padding: 0 5px;
	border-radius: 13px;
	background-color: var(--color-main-background);
	color: var(--color-main-text);
	box-shadow: 0 0 4px var(--color-box-shadow);
}

.book-card__status--read {
	background-color: var(--color-success);
	color: var(--color-success-text, #fff);
}

.book-card__status--reading {
	background-color: var(--color-primary-element);
	color: var(--color-primary-element-text);
}

/* the stars sit on the bottom right corner of the cover, next to the status */
.book-card__rating {
	position: absolute;
	inset-inline-end: var(--default-grid-baseline);
	bottom: calc(2 * var(--default-grid-baseline));
	display: flex;
	align-items: center;
	height: 26px;
	padding: 0 6px;
	border-radius: 13px;
	background-color: var(--color-main-background);
	color: var(--color-text-maxcontrast);
	box-shadow: 0 0 4px var(--color-box-shadow);
}

.book-card__star--filled {
	color: var(--color-favorite, #ffcc00);
}

/* the bookmark sits on the top right corner of the cover */
.book-card__up-next {
	position: absolute !important;
	top: calc(var(--default-grid-baseline) * 2);
	inset-inline-end: calc(var(--default-grid-baseline) * 2);
	border-radius: 50% !important;
	background-color: var(--color-main-background) !important;
	box-shadow: 0 0 4px var(--color-box-shadow);
	opacity: 0;
	transition: opacity var(--animation-quick);
}

.book-card:hover .book-card__up-next,
.book-card__up-next:focus-visible,
.book-card__up-next--active {
	opacity: 1;
}

.book-card__up-next--active {
	color: var(--color-primary-element) !important;
}

@media (hover: none) {
	.book-card__up-next {
		opacity: 1;
	}
}

.book-card__title,
.book-card__author {
	overflow: hidden;
	white-space: nowrap;
	text-overflow: ellipsis;
}

.book-card__title {
	font-weight: bold;
}

.book-card__author {
	min-height: 1lh;
	color: var(--color-text-maxcontrast);
}
</style>
