<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcDialog
		:name="t('Which book is it in {service}?', { service: provider.name })"
		size="normal"
		isForm
		@submit="submit"
		@update:open="open => !open && $emit('close')">
		<p class="remote-book__hint">
			{{ t('Choose the book in your {service} account that belongs to "{title}". It is remembered for the next syncs.', { service: provider.name, title: book.title }) }}
		</p>
		<NcSelect
			v-model="selected"
			:options="options"
			:inputLabel="t('Book in {service}', { service: provider.name })"
			:placeholder="t('Search by title or author')"
			:clearable="false"
			label="label" />
		<p v-if="candidates.length === 0" class="remote-book__hint">
			{{ t('There are no books in your {service} account.', { service: provider.name }) }}
		</p>

		<template #actions>
			<NcButton @click="$emit('close')">
				{{ t('Cancel') }}
			</NcButton>
			<NcButton type="submit" variant="primary" :disabled="selected === null">
				{{ t('Sync highlights') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcSelect from '@nextcloud/vue/components/NcSelect'

/**
 * Choose which book in a highlight service belongs to a book of the
 * library, if it could not be found by itself. The most likely books come
 * first.
 */
export default {
	name: 'RemoteBookDialog',

	components: {
		NcButton,
		NcDialog,
		NcSelect,
	},

	props: {
		book: {
			type: Object,
			required: true,
		},

		provider: {
			type: Object,
			required: true,
		},

		/** books of the service: id, title and authors */
		candidates: {
			type: Array,
			required: true,
		},
	},

	emits: ['close', 'choose'],

	data() {
		return {
			selected: null,
		}
	},

	computed: {
		options() {
			return this.candidates.map((candidate) => ({
				id: candidate.id,
				label: candidate.authors.length > 0
					? `${candidate.title} – ${candidate.authors.join(', ')}`
					: candidate.title,
			}))
		},
	},

	methods: {
		submit() {
			if (this.selected) {
				this.$emit('choose', this.selected.id)
			}
		},
	},
}
</script>

<style scoped>
.remote-book__hint {
	margin-bottom: calc(2 * var(--default-grid-baseline));
	color: var(--color-text-maxcontrast);
}
</style>
