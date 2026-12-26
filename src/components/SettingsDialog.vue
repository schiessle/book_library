<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcAppSettingsDialog
		:open="open"
		:name="t('Book library settings')"
		:showNavigation="false"
		@update:open="$emit('update:open', $event)">
		<NcAppSettingsSection id="library-folder" :name="t('Library folder')">
			<p class="settings-hint">
				{{ t('All your books are stored in this folder. Every shelf is a sub folder, every book has its own folder inside a shelf.') }}
			</p>
			<div class="settings-folder">
				<FolderOutlineIcon :size="20" />
				<code>{{ state.libraryPath }}</code>
				<NcButton @click="pickFolder">
					{{ t('Change folder') }}
				</NcButton>
			</div>
		</NcAppSettingsSection>

		<NcAppSettingsSection v-if="isAdmin" id="online-search" :name="t('Online search (for all users)')">
			<p class="settings-hint">
				{{ t('Lets users search online catalogs for the details and the cover of a book. The catalogs see what is searched (titles, authors, ISBNs), but not who searches: the requests come from this server.') }}
			</p>
			<NcCheckboxRadioSwitch
				type="switch"
				:modelValue="lookup.enabled"
				:loading="savingLookup"
				@update:modelValue="saveLookup">
				{{ t('Search Open Library and the German National Library') }}
			</NcCheckboxRadioSwitch>

			<h4 class="settings-subheading">
				{{ t('Google Books') }}
			</h4>
			<p class="settings-hint">
				{{ t('Google Books knows the most books, but needs an API key. You can create one for free in the Google Cloud console, with the "Books API" enabled.') }}
			</p>
			<div v-if="lookup.googleBooks" class="settings-folder">
				<CheckIcon :size="20" />
				<span>{{ t('An API key is saved, Google Books is searched as well.') }}</span>
				<NcButton :disabled="savingLookup" @click="saveGoogleKey('')">
					{{ t('Remove key') }}
				</NcButton>
			</div>
			<form v-else class="settings-folder" @submit.prevent="saveGoogleKey(googleKey)">
				<NcPasswordField
					v-model="googleKey"
					:label="t('Google Books API key')"
					autocomplete="off" />
				<NcButton type="submit" :disabled="!googleKey.trim() || savingLookup">
					{{ t('Save') }}
				</NcButton>
			</form>
		</NcAppSettingsSection>
	</NcAppSettingsDialog>
</template>

<script>
import { getCurrentUser } from '@nextcloud/auth'
import { FilePickerClosed, FilePickerType, getFilePickerBuilder, showError } from '@nextcloud/dialogs'
import NcAppSettingsDialog from '@nextcloud/vue/components/NcAppSettingsDialog'
import NcAppSettingsSection from '@nextcloud/vue/components/NcAppSettingsSection'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcPasswordField from '@nextcloud/vue/components/NcPasswordField'
import CheckIcon from 'vue-material-design-icons/Check.vue'
import FolderOutlineIcon from 'vue-material-design-icons/FolderOutline.vue'
import { t } from '../l10n.js'
import logger from '../logger.js'
import { errorMessage, fetchLookupSettings, saveLookupSettings } from '../services/api.js'
import { setLibraryPath, state } from '../store.js'

export default {
	name: 'SettingsDialog',

	components: {
		CheckIcon,
		FolderOutlineIcon,
		NcCheckboxRadioSwitch,
		NcPasswordField,
		NcAppSettingsDialog,
		NcAppSettingsSection,
		NcButton,
	},

	props: {
		open: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['update:open'],

	setup() {
		return { state }
	},

	data() {
		return {
			isAdmin: Boolean(getCurrentUser()?.isAdmin),
			lookup: { enabled: state.lookup.enabled, googleBooks: false },
			googleKey: '',
			savingLookup: false,
		}
	},

	watch: {
		open: {
			immediate: true,
			async handler(open) {
				if (open && this.isAdmin) {
					try {
						this.applyLookup(await fetchLookupSettings())
					} catch (error) {
						logger.error('Could not load the online search settings', { error })
					}
				}
			},
		},
	},

	methods: {
		applyLookup(settings) {
			this.lookup = settings
			state.lookup = { enabled: settings.enabled, sources: Object.values(settings.sources) }
		},

		async saveLookup(enabled, googleKey = null) {
			this.savingLookup = true
			try {
				this.applyLookup(await saveLookupSettings(enabled, googleKey))
				return true
			} catch (error) {
				showError(errorMessage(error, t('Could not save the settings')))
				return false
			} finally {
				this.savingLookup = false
			}
		},

		async saveGoogleKey(key) {
			if (await this.saveLookup(this.lookup.enabled, key.trim())) {
				this.googleKey = ''
			}
		},

		async pickFolder() {
			const picker = getFilePickerBuilder(t('Choose your library folder'))
				.allowDirectories(true)
				.setMimeTypeFilter(['httpd/unix-directory'])
				.setMultiSelect(false)
				.startAt(state.libraryPath)
				.setType(FilePickerType.Choose)
				.build()
			try {
				const path = await picker.pick()
				if (path && path !== state.libraryPath) {
					await setLibraryPath(path)
				}
			} catch (error) {
				if (!(error instanceof FilePickerClosed)) {
					logger.error('Could not pick the library folder', { error })
				}
			}
		},
	},
}
</script>

<style scoped>
.settings-hint {
	color: var(--color-text-maxcontrast);
	margin-bottom: calc(2 * var(--default-grid-baseline));
}

.settings-folder {
	display: flex;
	align-items: center;
	gap: calc(2 * var(--default-grid-baseline));
}

.settings-subheading {
	margin-top: calc(4 * var(--default-grid-baseline));
	font-weight: bold;
}
</style>
