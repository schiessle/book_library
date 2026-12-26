<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<span class="author-links">
		<template v-if="authors.length">
			<template v-for="(author, index) in authors" :key="author.name">
				<router-link
					class="author-links__link"
					:to="{ name: 'author', params: { author: author.name } }"
					:title="t('All books by {author}', { author: author.name })">{{ author.name }}</router-link><template v-if="index < authors.length - 1">, </template>
			</template>
		</template>
		<template v-else-if="placeholder">{{ placeholder }}</template>
	</span>
</template>

<script>
export default {
	name: 'AuthorLinks',

	props: {
		authors: {
			type: Array,
			required: true,
		},

		/** text shown if there are no authors */
		placeholder: {
			type: String,
			default: '',
		},
	},
}
</script>

<style scoped>
.author-links__link {
	color: inherit;
}

.author-links__link:hover,
.author-links__link:focus-visible {
	color: var(--color-main-text);
	text-decoration: underline;
}
</style>
