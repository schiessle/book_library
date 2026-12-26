<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="authors-view">
		<div class="authors-view__header">
			<h2>{{ t('Authors') }}</h2>
			<div class="authors-view__filter">
				<NcTextField
					v-model="filter"
					:label="t('Filter authors')"
					:showTrailingButton="filter !== ''"
					:trailingButtonLabel="t('Clear filter')"
					@trailingButtonClick="filter = ''">
					<template #icon>
						<MagnifyIcon :size="20" />
					</template>
				</NcTextField>
			</div>
		</div>

		<NcEmptyContent v-if="!state.loaded && state.loading" :name="t('Loading your library …')">
			<template #icon>
				<NcLoadingIcon />
			</template>
		</NcEmptyContent>
		<NcEmptyContent
			v-else-if="groups.length === 0"
			:name="filter ? t('No authors match your filter') : t('No authors yet')">
			<template #icon>
				<AccountMultipleOutlineIcon />
			</template>
		</NcEmptyContent>

		<template v-else>
			<nav v-if="!filter && groups.length > 1" class="authors-view__letters" :aria-label="t('Jump to letter')">
				<a
					v-for="group in groups"
					:key="group.letter"
					:href="`#authors-${group.letter}`"
					@click.prevent="jumpTo(group.letter)">{{ group.letter }}</a>
			</nav>

			<section
				v-for="group in groups"
				:id="`authors-${group.letter}`"
				:key="group.letter"
				class="authors-view__group">
				<h3>{{ group.letter }}</h3>
				<ul class="authors-view__list">
					<li v-for="author in group.authors" :key="author.key">
						<router-link class="author-entry" :to="{ name: 'author', params: { author: author.name } }">
							<NcAvatar
								:displayName="author.name"
								:isNoUser="true"
								:size="44"
								:disableMenu="true"
								:disableTooltip="true" />
							<span class="author-entry__text">
								<span class="author-entry__name">{{ author.name }}</span>
								<span class="author-entry__count">{{ n('{count} book', '{count} books', author.books.length, { count: author.books.length }) }}</span>
							</span>
						</router-link>
					</li>
				</ul>
			</section>
		</template>
	</div>
</template>

<script>
import NcAvatar from '@nextcloud/vue/components/NcAvatar'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import AccountMultipleOutlineIcon from 'vue-material-design-icons/AccountMultipleOutline.vue'
import MagnifyIcon from 'vue-material-design-icons/Magnify.vue'
import { authors, state } from '../store.js'

export default {
	name: 'AuthorsView',

	components: {
		AccountMultipleOutlineIcon,
		MagnifyIcon,
		NcAvatar,
		NcEmptyContent,
		NcLoadingIcon,
		NcTextField,
	},

	setup() {
		return { state }
	},

	data() {
		return {
			filter: '',
		}
	},

	computed: {
		groups() {
			const filter = this.filter.trim().toLocaleLowerCase()
			const groups = []
			for (const author of authors.value) {
				if (filter && !author.name.toLocaleLowerCase().includes(filter)) {
					continue
				}
				let group = groups.at(-1)
				if (group?.letter !== author.letter) {
					group = { letter: author.letter, authors: [] }
					groups.push(group)
				}
				group.authors.push(author)
			}
			return groups
		},
	},

	methods: {
		jumpTo(letter) {
			document.getElementById(`authors-${letter}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' })
		},
	},
}
</script>

<style scoped>
.authors-view {
	padding: calc(2 * var(--default-grid-baseline)) calc(4 * var(--default-grid-baseline));
	padding-inline-start: calc(var(--default-clickable-area) + 4 * var(--default-grid-baseline));
}

.authors-view__header {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: calc(2 * var(--default-grid-baseline));
	min-height: var(--default-clickable-area);
	margin-bottom: calc(2 * var(--default-grid-baseline));
}

.authors-view__header h2 {
	margin: 0;
	font-size: 1.25em;
}

.authors-view__filter {
	width: min(100%, 320px);
}

.authors-view__letters {
	position: sticky;
	top: 0;
	z-index: 1;
	display: flex;
	flex-wrap: wrap;
	gap: 2px;
	margin-bottom: calc(2 * var(--default-grid-baseline));
	padding: var(--default-grid-baseline) 0;
	background-color: var(--color-main-background);
}

.authors-view__letters a {
	min-width: var(--clickable-area-small, 24px);
	padding: 2px var(--default-grid-baseline);
	border-radius: var(--border-radius-element, var(--border-radius));
	text-align: center;
	font-weight: bold;
	color: var(--color-text-maxcontrast);
}

.authors-view__letters a:hover,
.authors-view__letters a:focus-visible {
	background-color: var(--color-background-hover);
	color: var(--color-main-text);
}

.authors-view__group {
	scroll-margin-top: calc(var(--default-clickable-area) + 2 * var(--default-grid-baseline));
}

.authors-view__group h3 {
	margin: calc(2 * var(--default-grid-baseline)) 0 var(--default-grid-baseline);
	font-size: 1.1em;
	color: var(--color-text-maxcontrast);
	border-bottom: 1px solid var(--color-border);
}

.authors-view__list {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
	gap: var(--default-grid-baseline);
}

.author-entry {
	display: flex;
	align-items: center;
	gap: calc(2 * var(--default-grid-baseline));
	padding: var(--default-grid-baseline) calc(2 * var(--default-grid-baseline));
	border-radius: var(--border-radius-large);
	color: var(--color-main-text);
}

.author-entry:hover,
.author-entry:focus-visible {
	background-color: var(--color-background-hover);
}

.author-entry__text {
	display: flex;
	flex-direction: column;
	min-width: 0;
}

.author-entry__name {
	font-weight: bold;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.author-entry__count {
	color: var(--color-text-maxcontrast);
}
</style>
