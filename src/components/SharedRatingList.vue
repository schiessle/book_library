<!--
  - SPDX-FileCopyrightText: 2027 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<ul class="shared-ratings">
		<li v-for="other in ratings" :key="other.userId" class="shared-ratings__row">
			<NcAvatar
				:user="other.userId"
				:displayName="other.displayName"
				:size="24"
				disableMenu />
			<span class="shared-ratings__name">{{ other.displayName }}</span>
			<span v-if="other.rating" class="shared-ratings__stars" :title="ratingLabel(other.rating)">
				<template v-for="star in MAX_RATING" :key="star">
					<StarIcon v-if="star <= other.rating" class="shared-ratings__star shared-ratings__star--filled" :size="16" />
					<StarOutlineIcon v-else class="shared-ratings__star" :size="16" />
				</template>
				<span class="hidden-visually">{{ ratingLabel(other.rating) }}</span>
			</span>
			<span v-else class="shared-ratings__none">{{ t('No rating yet') }}</span>
		</li>
	</ul>
</template>

<script>
import NcAvatar from '@nextcloud/vue/components/NcAvatar'
import StarIcon from 'vue-material-design-icons/Star.vue'
import StarOutlineIcon from 'vue-material-design-icons/StarOutline.vue'
import { MAX_RATING } from './StarRating.vue'
import { n } from '../l10n.js'

/**
 * The ratings of the users a book is shared with, or of the owner of a
 * book shared with the user. Read-only.
 */
export default {
	name: 'SharedRatingList',

	components: {
		NcAvatar,
		StarIcon,
		StarOutlineIcon,
	},

	props: {
		/** list of { userId, displayName, rating }, rating null if not rated */
		ratings: {
			type: Array,
			required: true,
		},
	},

	setup() {
		return { MAX_RATING }
	},

	methods: {
		ratingLabel(rating) {
			return n('Rated %n of 5 stars', 'Rated %n of 5 stars', rating)
		},
	},
}
</script>

<style scoped>
.shared-ratings {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline);
	margin: 0;
	padding: 0;
	list-style: none;
}

.shared-ratings__row {
	display: flex;
	align-items: center;
	gap: calc(2 * var(--default-grid-baseline));
	min-height: var(--default-clickable-area);
}

.shared-ratings__name {
	overflow: hidden;
	margin-inline-end: auto;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.shared-ratings__stars {
	display: flex;
	flex-shrink: 0;
	color: var(--color-text-maxcontrast);
}

.shared-ratings__star--filled {
	color: var(--color-favorite, #ffcc00);
}

.shared-ratings__none {
	flex-shrink: 0;
	color: var(--color-text-maxcontrast);
}
</style>
