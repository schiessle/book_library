/*!
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createApp } from 'vue'
import AdminSettings from './components/AdminSettings.vue'
import { n, t } from './l10n.js'

const app = createApp(AdminSettings)
app.config.globalProperties.t = t
app.config.globalProperties.n = n
app.mount('#book-library-admin')
