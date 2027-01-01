<!--
  - SPDX-FileCopyrightText: 2027 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="library-view">
		<div class="library-view__header">
			<h2>{{ withYou ? t('Shared with you') : t('Shared by you') }}</h2>
		</div>

		<NcEmptyContent v-if="!state.loaded && state.loading" :name="t('Loading your library …')">
			<template #icon>
				<NcLoadingIcon />
			</template>
		</NcEmptyContent>
		<NcEmptyContent
			v-else-if="groups.length === 0"
			:name="withYou ? t('No books shared with you') : t('You have not shared any books yet')"
			:description="withYou ? t('Books other people share with you show up here and in your library.') : t('Share a book with &quot;Share&quot; in the menu of its details.')">
			<template #icon>
				<ShareVariantOutlineIcon />
			</template>
		</NcEmptyContent>

		<section
			v-for="group in groups"
			v-else
			:key="group.userId"
			class="library-section">
			<h3 class="sharing-view__person">
				<NcAvatar :user="group.userId" :displayName="group.displayName" :size="32" />
				{{ withYou ? t('From {user}', { user: group.displayName }) : t('With {user}', { user: group.displayName }) }}
			</h3>
			<BookGrid :books="group.books" />
		</section>
	</div>
</template>

<script>
import NcAvatar from '@nextcloud/vue/components/NcAvatar'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import ShareVariantOutlineIcon from 'vue-material-design-icons/ShareVariantOutline.vue'
import BookGrid from '../components/BookGrid.vue'
import { sharedByYou, sharedWithYou, state } from '../store.js'

/**
 * The books shared with the user, by owner, or the books the user shared,
 * by recipient
 */
export default {
	name: 'SharingView',

	components: {
		BookGrid,
		NcAvatar,
		NcEmptyContent,
		NcLoadingIcon,
		ShareVariantOutlineIcon,
	},

	setup() {
		return { state }
	},

	computed: {
		withYou() {
			return this.$route.name === 'sharedWithYou'
		},

		groups() {
			return this.withYou ? sharedWithYou.value : sharedByYou.value
		},
	},
}
</script>

<style scoped>
.library-view {
	padding: calc(2 * var(--default-grid-baseline)) calc(4 * var(--default-grid-baseline));
	/* leave room for the navigation toggle */
	padding-inline-start: calc(var(--default-clickable-area) + 4 * var(--default-grid-baseline));
}

.library-view__header {
	display: flex;
	align-items: center;
	min-height: var(--default-clickable-area);
	margin-bottom: calc(4 * var(--default-grid-baseline));
}

.library-view__header h2 {
	margin: 0;
	font-size: 1.25em;
}

.library-section + .library-section {
	margin-top: calc(6 * var(--default-grid-baseline));
}

.sharing-view__person {
	display: flex;
	align-items: center;
	gap: calc(2 * var(--default-grid-baseline));
	margin: 0 0 calc(2 * var(--default-grid-baseline));
	font-size: 1.1em;
}
</style>
