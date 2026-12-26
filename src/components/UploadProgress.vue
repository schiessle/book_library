<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<ul v-if="state.uploads.length" class="upload-progress" :aria-label="t('Uploads')">
		<li v-for="upload in state.uploads" :key="upload.name">
			<span class="upload-progress__name">{{ upload.name }}</span>
			<NcProgressBar :value="upload.progress" size="medium" />
		</li>
	</ul>
</template>

<script>
import NcProgressBar from '@nextcloud/vue/components/NcProgressBar'
import { state } from '../store.js'

export default {
	name: 'UploadProgress',

	components: {
		NcProgressBar,
	},

	setup() {
		return { state }
	},
}
</script>

<style scoped>
.upload-progress {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline);
	max-width: 500px;
	margin-bottom: calc(4 * var(--default-grid-baseline));
}

.upload-progress__name {
	display: block;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
	color: var(--color-text-maxcontrast);
}
</style>
