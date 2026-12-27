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
		<NcAppSettingsSection id="ereaders" :name="t('E-readers')">
			<EreaderSettings />
		</NcAppSettingsSection>
		<NcAppSettingsSection
			v-if="state.highlightProviders.length > 0"
			id="highlight-sync"
			:name="t('Highlight sync')">
			<p class="settings-hint">
				{{ t('Import the highlights and notes you made on your e-reader into the highlights of your books. Connect your account here, then use "Sync highlights" in the menu of a book.') }}
			</p>
			<HighlightServiceSettings
				v-for="provider in state.highlightProviders"
				:key="provider.id"
				:provider="provider" />
		</NcAppSettingsSection>
	</NcAppSettingsDialog>
</template>

<script>
import { FilePickerClosed, FilePickerType, getFilePickerBuilder } from '@nextcloud/dialogs'
import NcAppSettingsDialog from '@nextcloud/vue/components/NcAppSettingsDialog'
import NcAppSettingsSection from '@nextcloud/vue/components/NcAppSettingsSection'
import NcButton from '@nextcloud/vue/components/NcButton'
import FolderOutlineIcon from 'vue-material-design-icons/FolderOutline.vue'
import EreaderSettings from './EreaderSettings.vue'
import HighlightServiceSettings from './HighlightServiceSettings.vue'
import { t } from '../l10n.js'
import logger from '../logger.js'
import { setLibraryPath, state } from '../store.js'

export default {
	name: 'SettingsDialog',

	components: {
		EreaderSettings,
		FolderOutlineIcon,
		HighlightServiceSettings,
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

	methods: {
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
</style>
