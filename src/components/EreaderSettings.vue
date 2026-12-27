<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="ereader-settings">
		<p class="ereader-settings__hint">
			{{ t('Send books by email to your e-reader, for example to the address of your Kindle (…@kindle.com) or PocketBook (…@pbsync.com). Then use "Send to …" in the menu of a book.') }}
		</p>
		<NcNoteCard type="info">
			<p>{{ t('Your e-reader only accepts mails from approved senders. The address of your Kindle or PocketBook account is approved already.') }}</p>
			<p v-if="hasMailAccounts">
				{{ t('Send from your account in the Mail app with that address, or from Nextcloud ({sender}): then add this address to the approved senders of your e-reader.', { sender: state.ereaders.sender }) }}
			</p>
			<p v-else>
				{{ t('The books are sent from {sender}. Add this address to the approved senders of your e-reader, otherwise it ignores the mails.', { sender: state.ereaders.sender }) }}
			</p>
		</NcNoteCard>

		<ul v-if="state.ereaders.ereaders.length > 0" class="ereader-settings__list">
			<li v-for="ereader in state.ereaders.ereaders" :key="ereader.id" class="ereader-settings__item">
				<TabletCellphoneIcon :size="20" />
				<span class="ereader-settings__name">{{ ereader.name }}</span>
				<span class="ereader-settings__email">{{ ereader.email }}</span>
				<NcSelect
					v-if="hasMailAccounts"
					class="ereader-settings__sender"
					:modelValue="senderOption(ereader.sender)"
					:options="senderOptions"
					:inputLabel="t('Send from')"
					:clearable="false"
					:disabled="busy"
					@update:modelValue="option => changeSender(ereader, option)" />
				<NcButton
					variant="tertiary"
					:aria-label="t('Remove {ereader}', { ereader: ereader.name })"
					:title="t('Remove {ereader}', { ereader: ereader.name })"
					:disabled="busy"
					@click="remove(ereader)">
					<template #icon>
						<TrashCanOutlineIcon :size="20" />
					</template>
				</NcButton>
			</li>
		</ul>

		<form class="ereader-settings__form" @submit.prevent="add">
			<NcTextField
				v-model="name"
				:label="t('Name of the e-reader')"
				:placeholder="t('e.g. Kindle')" />
			<NcTextField
				v-model="email"
				type="email"
				:label="t('Email address of the e-reader')"
				:placeholder="t('e.g. name@kindle.com')" />
			<NcSelect
				v-if="hasMailAccounts"
				v-model="sender"
				:options="senderOptions"
				:inputLabel="t('Send from')"
				:clearable="false" />
			<div>
				<NcButton type="submit" :disabled="busy || !name.trim() || !email.trim()">
					<template #icon>
						<PlusIcon :size="20" />
					</template>
					{{ t('Add e-reader') }}
				</NcButton>
			</div>
		</form>
	</div>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import TabletCellphoneIcon from 'vue-material-design-icons/TabletCellphone.vue'
import TrashCanOutlineIcon from 'vue-material-design-icons/TrashCanOutline.vue'
import { t } from '../l10n.js'
import { saveEreaders, state } from '../store.js'

/**
 * The user's e-readers to send books to by email
 */
export default {
	name: 'EreaderSettings',

	components: {
		NcButton,
		NcNoteCard,
		NcSelect,
		NcTextField,
		PlusIcon,
		TabletCellphoneIcon,
		TrashCanOutlineIcon,
	},

	setup() {
		return { state }
	},

	data() {
		return {
			name: '',
			email: '',
			sender: null,
			busy: false,
		}
	},

	computed: {
		/** whether the user has accounts in the Mail app to send from */
		hasMailAccounts() {
			return (state.ereaders.senders ?? []).length > 1
		},

		senderOptions() {
			return (state.ereaders.senders ?? []).map((sender) => ({
				id: sender.id,
				label: sender.id === '' ? `${sender.label} (${sender.address})` : `${sender.label} <${sender.address}>`,
			}))
		},
	},

	methods: {
		async add() {
			const sender = this.sender?.id ?? ''
			await this.save([...state.ereaders.ereaders, { name: this.name, email: this.email, sender }], () => {
				this.name = ''
				this.email = ''
				this.sender = null
			})
		},

		/**
		 * @param {string} id the sender id, empty for Nextcloud
		 * @return {object} the option, also for a mail account that was removed
		 */
		senderOption(id) {
			return this.senderOptions.find((option) => option.id === id)
				?? { id, label: t('Removed mail account') }
		},

		async changeSender(ereader, option) {
			if (option && option.id !== ereader.sender) {
				await this.save(state.ereaders.ereaders.map((e) => e.id === ereader.id ? { ...e, sender: option.id } : e))
			}
		},

		async remove(ereader) {
			await this.save(state.ereaders.ereaders.filter((e) => e.id !== ereader.id))
		},

		/**
		 * @param {object[]} ereaders all e-readers
		 * @param {() => void} onSaved called if they were saved
		 */
		async save(ereaders, onSaved = () => {}) {
			this.busy = true
			try {
				if (await saveEreaders(ereaders)) {
					onSaved()
				}
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped>
.ereader-settings__hint {
	color: var(--color-text-maxcontrast);
	margin-bottom: calc(2 * var(--default-grid-baseline));
}

.ereader-settings__list {
	margin: calc(2 * var(--default-grid-baseline)) 0;
}

.ereader-settings__item {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: calc(2 * var(--default-grid-baseline));
}

.ereader-settings__item + .ereader-settings__item {
	margin-top: calc(2 * var(--default-grid-baseline));
}

.ereader-settings__sender {
	min-width: 260px;
}

.ereader-settings__name {
	font-weight: bold;
}

.ereader-settings__email {
	margin-inline-end: auto;
	color: var(--color-text-maxcontrast);
	overflow: hidden;
	text-overflow: ellipsis;
}

.ereader-settings__form {
	display: flex;
	flex-direction: column;
	gap: calc(2 * var(--default-grid-baseline));
	max-width: 400px;
}
</style>
