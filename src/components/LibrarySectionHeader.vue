<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="section-header">
		<h2>{{ name }}</h2>
		<NcButton v-if="to" :to="to" variant="tertiary">
			{{ t('Show all') }}
			<template #icon>
				<ChevronRightIcon :size="20" />
			</template>
		</NcButton>
	</div>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import ChevronRightIcon from 'vue-material-design-icons/ChevronRight.vue'

export default {
	name: 'LibrarySectionHeader',

	components: {
		ChevronRightIcon,
		NcButton,
	},

	props: {
		name: {
			type: String,
			required: true,
		},

		to: {
			type: Object,
			default: null,
		},
	},
}
</script>

<style scoped>
.section-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: var(--default-grid-baseline);
	min-height: var(--default-clickable-area);
	margin-bottom: var(--default-grid-baseline);
}

.section-header h2 {
	margin: 0;
	font-size: 1.25em;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}
</style>
