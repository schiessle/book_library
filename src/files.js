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
import { t } from './l10n.js'

// the app's icon
const ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="currentColor" d="M19 2L14 6.5V17.5L19 13V2M6.5 5C4.55 5 2.45 5.4 1 6.5V21.16C1 21.41 1.25 21.66 1.5 21.66C1.6 21.66 1.65 21.59 1.75 21.59C3.1 20.94 5.05 20.5 6.5 20.5C8.45 20.5 10.55 20.9 12 22C13.35 21.15 15.8 20.5 17.5 20.5C19.15 20.5 20.85 20.81 22.25 21.56C22.35 21.61 22.4 21.59 22.5 21.59C22.75 21.59 23 21.34 23 21.09V6.5C22.4 6.05 21.75 5.75 21 5.5V19C19.9 18.65 18.7 18.5 17.5 18.5C15.8 18.5 13.35 19.15 12 20V6.5C10.55 5.4 8.45 5 6.5 5Z"/></svg>'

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
