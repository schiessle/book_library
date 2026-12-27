/*!
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createAppConfig } from '@nextcloud/vite-config'

export default createAppConfig({
	main: 'src/main.js',
	admin: 'src/admin.js',
	files: 'src/files.js',
}, {
	// remove the chunks of earlier builds from css/ as well, not only from js/
	emptyOutputDirectory: {
		additionalDirectories: ['css'],
	},
})
