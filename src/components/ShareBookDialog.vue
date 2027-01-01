<!--
  - SPDX-FileCopyrightText: 2027 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcDialog
		:name="t('Share \u201c{title}\u201d', { title: book.title })"
		size="normal"
		@update:open="open => !open && $emit('close')">
		<p class="share-book__hint">
			{{ t('The people you share the book with get the EPUB file in their library, read-only. Your notes, highlights and reading status stay private.') }}
		</p>
		<NcSelectUsers
			ref="search"
			:modelValue="null"
			:options="options"
			:inputLabel="t('Share with')"
			:placeholder="t('Search for a name')"
			:loading="searching || adding"
			:disabled="adding"
			@search="search"
			@update:modelValue="add" />

		<p v-if="loading" class="share-book__hint">
			{{ t('Loading …') }}
		</p>
		<ul v-else-if="shares.length > 0" class="share-book__list" :aria-label="t('Shared with')">
			<li v-for="share in shares" :key="share.id" class="share-book__share">
				<NcAvatar :user="share.userId" :displayName="share.displayName" :size="32" />
				<span class="share-book__name">
					{{ share.displayName }}
					<span v-if="!share.accepted" class="share-book__details">{{ t('Not accepted yet') }}</span>
				</span>
				<NcButton
					variant="tertiary"
					:aria-label="t('Stop sharing with {user}', { user: share.displayName })"
					:title="t('Stop sharing with {user}', { user: share.displayName })"
					:disabled="removing === share.id"
					@click="remove(share)">
					<template #icon>
						<CloseIcon :size="20" />
					</template>
				</NcButton>
			</li>
		</ul>
		<p v-else class="share-book__hint">
			{{ t('This book is not shared with anyone.') }}
		</p>

		<template #actions>
			<NcButton @click="$emit('close')">
				{{ t('Close') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcAvatar from '@nextcloud/vue/components/NcAvatar'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcSelectUsers from '@nextcloud/vue/components/NcSelectUsers'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import { t } from '../l10n.js'
import logger from '../logger.js'
import * as api from '../services/api.js'

/**
 * Share a book with other users, and see and end its shares. The EPUB file
 * is shared read-only, the book shows up in the library of the recipient.
 */
export default {
	name: 'ShareBookDialog',

	components: {
		CloseIcon,
		NcAvatar,
		NcButton,
		NcDialog,
		NcSelectUsers,
	},

	props: {
		book: {
			type: Object,
			required: true,
		},
	},

	emits: ['close', 'changed'],

	data() {
		return {
			shares: [],
			loading: true,
			results: [],
			searching: false,
			adding: false,
			/** id of the share being removed */
			removing: null,
		}
	},

	computed: {
		/** the users found, without those the book is shared with already */
		options() {
			const shared = new Set(this.shares.map((share) => share.userId))
			return this.results
				.filter((user) => !shared.has(user.userId))
				.map((user) => ({ id: user.userId, user: user.userId, displayName: user.displayName, subname: user.subname }))
		},
	},

	beforeUnmount() {
		clearTimeout(this.searchTimer)
	},

	async created() {
		try {
			this.shares = await api.fetchShares(this.book.id)
		} catch (error) {
			logger.error('Could not load the shares', { error })
			showError(api.errorMessage(error, t('Could not load who the book is shared with')))
		} finally {
			this.loading = false
		}
	},

	methods: {
		/**
		 * Search after a short pause in typing. Only the answer to the
		 * latest search is shown.
		 *
		 * @param {string} term what the user typed
		 */
		search(term) {
			clearTimeout(this.searchTimer)
			term = term.trim()
			if (term === '') {
				this.results = []
				return
			}
			this.searchTimer = setTimeout(async () => {
				const current = this.searchTimer
				this.searching = true
				try {
					const results = await api.searchShareRecipients(term)
					if (current === this.searchTimer) {
						this.results = results
					}
				} catch (error) {
					logger.error('Could not search for users', { error })
				} finally {
					this.searching = false
				}
			}, 250)
		},

		async add(user) {
			if (!user) {
				return
			}
			this.adding = true
			try {
				const share = await api.shareBook(this.book.id, user.id)
				this.shares.push(share)
				this.shares.sort((a, b) => a.displayName.localeCompare(b.displayName))
				this.$emit('changed')
				showSuccess(share.accepted
					? t('Shared \u201c{title}\u201d with {user}', { title: this.book.title, user: share.displayName })
					: t('Shared \u201c{title}\u201d with {user}. It shows up in their library once they accept it.', { title: this.book.title, user: share.displayName }))
			} catch (error) {
				showError(api.errorMessage(error, t('Could not share the book')))
			} finally {
				this.adding = false
				this.results = []
			}
		},

		async remove(share) {
			this.removing = share.id
			try {
				await api.unshareBook(this.book.id, share.id)
				this.shares = this.shares.filter((s) => s.id !== share.id)
				this.$emit('changed')
				// the button is gone, keep the focus in the dialog
				this.$nextTick(() => this.$refs.search?.$el.querySelector('input')?.focus())
				showSuccess(t('Stopped sharing \u201c{title}\u201d with {user}. The book stays in their library, without the EPUB file.', { title: this.book.title, user: share.displayName }))
			} catch (error) {
				showError(api.errorMessage(error, t('Could not stop sharing the book')))
			} finally {
				this.removing = null
			}
		},
	},
}
</script>

<style scoped>
.share-book__hint {
	margin-block: calc(2 * var(--default-grid-baseline));
	color: var(--color-text-maxcontrast);
}

.share-book__list {
	margin-top: calc(2 * var(--default-grid-baseline));
}

.share-book__share {
	display: flex;
	align-items: center;
	gap: calc(2 * var(--default-grid-baseline));
	padding: var(--default-grid-baseline) 0;
}

.share-book__name {
	display: flex;
	flex: 1;
	flex-direction: column;
	min-width: 0;
}

.share-book__details {
	color: var(--color-text-maxcontrast);
}
</style>
