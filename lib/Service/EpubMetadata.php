<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\EbookLibrary\Service;

class EpubMetadata {
	public ?string $title = null;
	/** @var list<array{name: string, sortName: ?string}> */
	public array $authors = [];
	public ?string $language = null;
	public ?string $publisher = null;
	public ?string $published = null;
	public ?string $description = null;
	/** @var string[] */
	public array $subjects = [];
	/** raw image data */
	public ?string $cover = null;
}
