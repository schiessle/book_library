/*!
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createRouter, createWebHashHistory } from 'vue-router'
import AuthorsView from './views/AuthorsView.vue'
import BookListView from './views/BookListView.vue'
import HomeView from './views/HomeView.vue'
import SharingView from './views/SharingView.vue'
import UpNextView from './views/UpNextView.vue'

export default createRouter({
	history: createWebHashHistory(),
	routes: [
		{ path: '/', name: 'home', component: HomeView },
		{ path: '/all', name: 'all', component: BookListView },
		{ path: '/recent', name: 'recent', component: BookListView },
		{ path: '/unshelved', name: 'unshelved', component: BookListView },
		{ path: '/reading', name: 'reading', component: BookListView },
		{ path: '/upnext', name: 'upnext', component: UpNextView },
		{ path: '/read', name: 'read', component: BookListView },
		{ path: '/dnf', name: 'dnf', component: BookListView },
		{ path: '/shelf/:shelf', name: 'shelf', component: BookListView, props: true },
		{ path: '/tag/:tagId', name: 'tag', component: BookListView, props: true },
		{ path: '/format/:format', name: 'format', component: BookListView, props: true },
		{ path: '/shared/with-you', name: 'sharedWithYou', component: SharingView },
		{ path: '/shared/by-you', name: 'sharedByYou', component: SharingView },
		{ path: '/authors', name: 'authors', component: AuthorsView },
		{ path: '/author/:author', name: 'author', component: BookListView, props: true },
		{ path: '/:pathMatch(.*)*', redirect: '/' },
	],
})
