<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="up-next">
		<div class="up-next__header">
			<h2>{{ t('Up next') }}</h2>
			<p v-if="books.length > 1" class="up-next__hint">
				{{ t('Drag the books into the order you want to read them.') }}
			</p>
		</div>

		<NcEmptyContent v-if="!state.loaded && state.loading" :name="t('Loading your library …')">
			<template #icon>
				<NcLoadingIcon />
			</template>
		</NcEmptyContent>
		<NcEmptyContent
			v-else-if="books.length === 0"
			:name="t('Nothing up next yet')"
			:description="t('Use the bookmark on a book cover or in its details to add it here.')">
			<template #icon>
				<BookmarkOutlineIcon />
			</template>
		</NcEmptyContent>

		<ol v-else class="up-next__list" @dragover.prevent>
			<li
				v-for="(book, index) in books"
				:key="book.id"
				class="up-next__item"
				:class="{ 'up-next__item--dragging': draggingId === book.id }"
				draggable="true"
				@dragstart="onDragStart($event, book)"
				@dragenter.prevent="onDragEnter(book)"
				@dragover.prevent
				@drop.prevent="onDrop"
				@dragend="onDragEnd">
				<DragVerticalIcon class="up-next__handle" :size="20" />
				<span class="up-next__position">{{ index + 1 }}</span>
				<router-link
					class="up-next__book"
					:to="{ query: { ...$route.query, book: book.id } }"
					draggable="false">
					<BookCover class="up-next__cover" :book="book" />
					<span class="up-next__text">
						<span class="up-next__title">{{ book.title }}</span>
						<span class="up-next__author">{{ book.author || t('Unknown author') }}</span>
					</span>
				</router-link>
				<NcButton v-if="index === 0" variant="primary" @click="startReading(book)">
					<template #icon>
						<BookOpenPageVariantOutlineIcon :size="20" />
					</template>
					{{ t('Start reading') }}
				</NcButton>
				<NcActions :aria-label="t('Actions for {title}', { title: book.title })">
					<NcActionButton v-if="index > 0" closeAfterClick @click="startReading(book)">
						<template #icon>
							<BookOpenPageVariantOutlineIcon :size="20" />
						</template>
						{{ t('Start reading') }}
					</NcActionButton>
					<NcActionButton v-if="index > 0" closeAfterClick @click="move(book, 0)">
						<template #icon>
							<ArrowCollapseUpIcon :size="20" />
						</template>
						{{ t('Move to top') }}
					</NcActionButton>
					<NcActionButton v-if="index > 0" closeAfterClick @click="move(book, index - 1)">
						<template #icon>
							<ArrowUpIcon :size="20" />
						</template>
						{{ t('Move up') }}
					</NcActionButton>
					<NcActionButton v-if="index < books.length - 1" closeAfterClick @click="move(book, index + 1)">
						<template #icon>
							<ArrowDownIcon :size="20" />
						</template>
						{{ t('Move down') }}
					</NcActionButton>
					<NcActionButton closeAfterClick @click="remove(book)">
						<template #icon>
							<BookmarkRemoveOutlineIcon :size="20" />
						</template>
						{{ t('Remove from Up next') }}
					</NcActionButton>
				</NcActions>
			</li>
		</ol>
	</div>
</template>

<script>
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import ArrowCollapseUpIcon from 'vue-material-design-icons/ArrowCollapseUp.vue'
import ArrowDownIcon from 'vue-material-design-icons/ArrowDown.vue'
import ArrowUpIcon from 'vue-material-design-icons/ArrowUp.vue'
import BookmarkOutlineIcon from 'vue-material-design-icons/BookmarkOutline.vue'
import BookmarkRemoveOutlineIcon from 'vue-material-design-icons/BookmarkRemoveOutline.vue'
import BookOpenPageVariantOutlineIcon from 'vue-material-design-icons/BookOpenPageVariantOutline.vue'
import DragVerticalIcon from 'vue-material-design-icons/DragVertical.vue'
import BookCover from '../components/BookCover.vue'
import { STATUS_READING } from '../status.js'
import { booksById, reorderUpNext, state, updateReading, upNextBooks } from '../store.js'

export default {
	name: 'UpNextView',

	components: {
		ArrowCollapseUpIcon,
		ArrowDownIcon,
		ArrowUpIcon,
		BookCover,
		BookmarkOutlineIcon,
		BookmarkRemoveOutlineIcon,
		BookOpenPageVariantOutlineIcon,
		DragVerticalIcon,
		NcActionButton,
		NcActions,
		NcButton,
		NcEmptyContent,
		NcLoadingIcon,
	},

	setup() {
		return { state }
	},

	data() {
		return {
			draggingId: null,
			/** order while dragging, so the list can be previewed live */
			dragOrder: null,
		}
	},

	computed: {
		books() {
			if (this.dragOrder) {
				return this.dragOrder.map((id) => booksById.value.get(id)).filter(Boolean)
			}
			return upNextBooks.value
		},
	},

	methods: {
		onDragStart(event, book) {
			this.draggingId = book.id
			this.dragOrder = upNextBooks.value.map((b) => b.id)
			event.dataTransfer.effectAllowed = 'move'
			event.dataTransfer.setData('text/plain', book.title)
		},

		onDragEnter(target) {
			if (this.draggingId === null || target.id === this.draggingId) {
				return
			}
			const order = this.dragOrder.filter((id) => id !== this.draggingId)
			order.splice(this.dragOrder.indexOf(target.id), 0, this.draggingId)
			this.dragOrder = order
		},

		onDrop() {
			this.finishDrag(true)
		},

		onDragEnd() {
			// dropped outside of the list: keep the previewed order as well
			this.finishDrag(true)
		},

		finishDrag(save) {
			if (this.draggingId === null) {
				return
			}
			const order = this.dragOrder
			const changed = order.some((id, index) => upNextBooks.value[index]?.id !== id)
			this.draggingId = null
			this.dragOrder = null
			if (save && changed) {
				reorderUpNext(order)
			}
		},

		move(book, position) {
			const order = upNextBooks.value.map((b) => b.id).filter((id) => id !== book.id)
			order.splice(position, 0, book.id)
			reorderUpNext(order)
		},

		startReading(book) {
			updateReading(book, { status: STATUS_READING })
		},

		remove(book) {
			updateReading(book, { upNext: false })
		},
	},
}
</script>

<style scoped>
.up-next {
	padding: calc(2 * var(--default-grid-baseline)) calc(4 * var(--default-grid-baseline));
	padding-inline-start: calc(var(--default-clickable-area) + 4 * var(--default-grid-baseline));
	max-width: 900px;
}

.up-next__header {
	min-height: var(--default-clickable-area);
	margin-bottom: calc(2 * var(--default-grid-baseline));
}

.up-next__header h2 {
	margin: 0;
	font-size: 1.25em;
	line-height: var(--default-clickable-area);
}

.up-next__hint {
	color: var(--color-text-maxcontrast);
}

.up-next__list {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline);
}

.up-next__item {
	display: flex;
	align-items: center;
	gap: calc(2 * var(--default-grid-baseline));
	padding: var(--default-grid-baseline) calc(2 * var(--default-grid-baseline));
	border-radius: var(--border-radius-large);
	background-color: var(--color-main-background);
	cursor: grab;
	transition: background-color var(--animation-quick);
}

.up-next__item:hover {
	background-color: var(--color-background-hover);
}

.up-next__item--dragging {
	opacity: .5;
	outline: 2px dashed var(--color-primary-element);
}

.up-next__handle {
	color: var(--color-text-maxcontrast);
}

.up-next__position {
	min-width: 2ch;
	font-size: 1.2em;
	font-weight: bold;
	text-align: end;
	color: var(--color-text-maxcontrast);
}

.up-next__book {
	display: flex;
	flex: 1 1 auto;
	align-items: center;
	gap: calc(3 * var(--default-grid-baseline));
	min-width: 0;
	color: var(--color-main-text);
}

.up-next__cover {
	flex: 0 0 56px;
	width: 56px;
	font-size: 7px;
}

.up-next__text {
	display: flex;
	flex-direction: column;
	min-width: 0;
}

.up-next__title,
.up-next__author {
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.up-next__title {
	font-weight: bold;
}

.up-next__author {
	color: var(--color-text-maxcontrast);
}
</style>
