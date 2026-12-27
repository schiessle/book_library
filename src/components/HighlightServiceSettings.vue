<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="highlight-service">
		<h3 class="highlight-service__name">
			{{ provider.name }}
		</h3>

		<div v-if="provider.account" class="highlight-service__connected">
			<CheckCircleOutlineIcon :size="20" class="highlight-service__check" />
			<span>{{ t('Connected as {account}', { account: provider.account }) }}</span>
			<NcButton :disabled="busy" @click="disconnect">
				{{ t('Disconnect') }}
			</NcButton>
		</div>

		<form v-else class="highlight-service__form" @submit.prevent="connect">
			<template v-for="field in provider.fields" :key="field.key">
				<NcPasswordField
					v-if="field.type === 'password'"
					v-model="values[field.key]"
					:label="field.label"
					:helperText="field.hint || ''"
					:required="field.required"
					autocomplete="off" />
				<NcTextField
					v-else
					v-model="values[field.key]"
					:type="field.type === 'email' ? 'email' : 'text'"
					:label="field.label"
					:helperText="field.hint || ''"
					:required="field.required" />
			</template>
			<div>
				<NcButton type="submit" variant="primary" :disabled="busy || !complete">
					<template v-if="busy" #icon>
						<NcLoadingIcon :size="20" />
					</template>
					{{ t('Connect') }}
				</NcButton>
			</div>
		</form>
	</div>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcPasswordField from '@nextcloud/vue/components/NcPasswordField'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import CheckCircleOutlineIcon from 'vue-material-design-icons/CheckCircleOutline.vue'
import { connectHighlightProvider, disconnectHighlightProvider } from '../store.js'

/**
 * Connect or disconnect the account of a highlight service, e.g. the
 * PocketBook cloud. The fields of the form come from the service.
 */
export default {
	name: 'HighlightServiceSettings',

	components: {
		CheckCircleOutlineIcon,
		NcButton,
		NcLoadingIcon,
		NcPasswordField,
		NcTextField,
	},

	props: {
		provider: {
			type: Object,
			required: true,
		},
	},

	data() {
		return {
			values: Object.fromEntries(this.provider.fields.map((field) => [field.key, ''])),
			busy: false,
		}
	},

	computed: {
		complete() {
			return this.provider.fields.every((field) => !field.required || this.values[field.key].trim() !== '')
		},
	},

	methods: {
		async connect() {
			this.busy = true
			try {
				if (await connectHighlightProvider(this.provider, this.values)) {
					// don't keep the password around
					this.values = Object.fromEntries(this.provider.fields.map((field) => [field.key, '']))
				}
			} finally {
				this.busy = false
			}
		},

		async disconnect() {
			this.busy = true
			try {
				await disconnectHighlightProvider(this.provider)
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped>
.highlight-service + .highlight-service {
	margin-top: calc(4 * var(--default-grid-baseline));
}

.highlight-service__name {
	margin: 0 0 calc(2 * var(--default-grid-baseline));
	font-size: 1em;
	font-weight: bold;
}

.highlight-service__connected {
	display: flex;
	align-items: center;
	gap: calc(2 * var(--default-grid-baseline));
}

.highlight-service__check {
	color: var(--color-success-text);
}

.highlight-service__form {
	display: flex;
	flex-direction: column;
	gap: calc(2 * var(--default-grid-baseline));
	max-width: 400px;
}
</style>
