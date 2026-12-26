<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcSettingsSection
		:name="t('Online search')"
		:description="t('Lets users search online catalogs for the details and the cover of a book when they add or edit it. The catalogs see what is searched (titles, authors, ISBNs), but not who searches: the requests come from this server.')">
		<NcCheckboxRadioSwitch
			type="switch"
			:modelValue="settings.enabled"
			:loading="saving"
			@update:modelValue="save">
			{{ t('Search Open Library and the German National Library') }}
		</NcCheckboxRadioSwitch>
	</NcSettingsSection>

	<NcSettingsSection
		:name="t('Google Books')"
		:description="t('Google Books knows the most books, but needs an API key. Create one for free in the Google Cloud console, with the \u0022Books API\u0022 enabled. It is only used while the online search is on.')">
		<div v-if="settings.googleBooks" class="admin-settings__row">
			<CheckIcon :size="20" />
			<span>{{ t('An API key is saved, Google Books is searched as well.') }}</span>
			<NcButton :disabled="saving" @click="saveGoogleKey('')">
				{{ t('Remove key') }}
			</NcButton>
		</div>
		<form v-else class="admin-settings__row" @submit.prevent="saveGoogleKey(googleKey)">
			<NcPasswordField
				v-model="googleKey"
				class="admin-settings__key"
				:label="t('Google Books API key')"
				autocomplete="off" />
			<NcButton type="submit" :disabled="!googleKey.trim() || saving">
				{{ t('Save') }}
			</NcButton>
		</form>
	</NcSettingsSection>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import { loadState } from '@nextcloud/initial-state'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcPasswordField from '@nextcloud/vue/components/NcPasswordField'
import NcSettingsSection from '@nextcloud/vue/components/NcSettingsSection'
import CheckIcon from 'vue-material-design-icons/Check.vue'
import { t } from '../l10n.js'
import { errorMessage, saveLookupSettings } from '../services/api.js'

export default {
	name: 'AdminSettings',

	components: {
		CheckIcon,
		NcButton,
		NcCheckboxRadioSwitch,
		NcPasswordField,
		NcSettingsSection,
	},

	data() {
		return {
			settings: loadState('book_library', 'admin-lookup', { enabled: false, googleBooks: false }),
			googleKey: '',
			saving: false,
		}
	},

	methods: {
		/**
		 * @param {boolean} enabled whether the online search is on
		 * @param {string|null} googleKey the API key, empty to remove it, null to keep it
		 * @return {Promise<boolean>} whether the settings were saved
		 */
		async save(enabled, googleKey = null) {
			this.saving = true
			try {
				const { enabled: savedEnabled, googleBooks } = await saveLookupSettings(enabled, googleKey)
				this.settings = { enabled: savedEnabled, googleBooks }
				showSuccess(t('Settings saved'))
				return true
			} catch (error) {
				showError(errorMessage(error, t('Could not save the settings')))
				return false
			} finally {
				this.saving = false
			}
		},

		async saveGoogleKey(key) {
			if (await this.save(this.settings.enabled, key.trim())) {
				this.googleKey = ''
			}
		},
	},
}
</script>

<style scoped>
.admin-settings__row {
	display: flex;
	align-items: center;
	gap: calc(2 * var(--default-grid-baseline));
	max-width: 600px;
}

.admin-settings__key {
	flex: 1 1 auto;
}
</style>
