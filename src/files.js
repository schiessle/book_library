/*!
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * "Show in Books" for the files and folders of the library in the Files app.
 * This runs on every page of the Files app, so it is kept small and only
 * compares paths: which book or shelf an item belongs to is looked up on
 * the server when the action is used.
 */

import { FileType, registerFileAction } from '@nextcloud/files'
import { loadState } from '@nextcloud/initial-state'
import { generateUrl } from '@nextcloud/router'
import appIcon from '../img/app.svg?raw'
import { t } from './l10n.js'

// the app's icon, in the color of the text
const ICON = appIcon.replace(/fill="[^"]*"/, 'fill="currentColor"')

const libraryPath = '/' + loadState('book_library', 'libraryPath', '/books').replace(/^\/+|\/+$/g, '')

/**
 * Whether the node is the library folder or in it, and not hidden
 *
 * @param {import('@nextcloud/files').INode} node a file or folder
 */
function inLibrary(node) {
	if (!node.root?.startsWith('/files/') || node.fileid === undefined) {
		return false
	}
	if (node.path === libraryPath) {
		return node.type === FileType.Folder
	}
	return node.path.startsWith(libraryPath + '/')
		&& !node.path.slice(libraryPath.length + 1).split('/').some((part) => part.startsWith('.'))
}

registerFileAction({
	id: 'book_library-show',
	displayName: () => t('Show in Books'),
	iconSvgInline: () => ICON,
	enabled: ({ nodes }) => nodes.length === 1 && inLibrary(nodes[0]),
	async exec({ nodes }) {
		window.location.href = generateUrl('/apps/book_library/open/{fileId}', { fileId: nodes[0].fileid })
		return null
	},
	order: 50,
})
