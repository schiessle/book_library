<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Highlights\PocketBook;

/**
 * A request to the PocketBook cloud failed. The code is the HTTP status,
 * 0 if the cloud could not be reached or sent something unexpected. The
 * message is for the log, not for the user.
 */
class PocketBookException extends \Exception {
}
