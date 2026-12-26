<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Lookup;

/**
 * An online catalog to search for book details
 */
interface LookupSource {
	/** identifier, also used in cover references */
	public function id(): string;

	/** name shown to the user */
	public function name(): string;

	/**
	 * @param string|null $isbn the normalized ISBN if the query is one
	 * @return list<BookCandidate>
	 */
	public function search(string $query, ?string $isbn): array;

	/**
	 * The URL of a cover reference this source returned, null if the
	 * reference is invalid
	 */
	public function coverUrl(string $reference): ?string;
}
