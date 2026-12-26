<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Service;

use OCP\Files\File;
use OCP\Files\Folder;

/**
 * A book folder in the library and the files the book is made of. Ebooks
 * have an EPUB, paper books only a metadata.opf. Both can have a
 * metadata.opf with edited metadata and a cover image.
 */
class BookEntry {
	public function __construct(
		public readonly Folder $folder,
		public readonly ?string $shelf,
		public readonly ?File $epub,
		public readonly ?File $opf,
		public readonly ?File $cover,
		public readonly ?File $highlights = null,
	) {
	}

	public function isPaper(): bool {
		return $this->epub === null;
	}

	/**
	 * Changes when any of the files the metadata is read from is changed,
	 * added, removed or replaced
	 */
	public function sourceVersion(): string {
		$parts = array_map(
			fn (?File $file) => $file === null ? '-' : $file->getId() . ':' . $file->getMTime() . ':' . $file->getSize(),
			[$this->epub, $this->opf, $this->cover],
		);
		return md5(implode('|', $parts));
	}

	/**
	 * When the book was added: the upload time of its main file
	 */
	public function addedAt(): int {
		$file = $this->epub ?? $this->opf;
		return $file === null ? $this->folder->getMTime() : ($file->getUploadTime() ?: $file->getMTime());
	}
}
