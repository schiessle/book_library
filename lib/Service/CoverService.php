<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Service;

use OCA\BookLibrary\Db\BookMapper;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\Image;

/**
 * Stores scaled down cover images in the app data folder, keyed by the file
 * id of the book's folder:
 *
 *   covers/<folder id>
 *
 * Users who share a book share its cover. A cover is only deleted when no
 * user has the book in their library any more, see deleteUnused().
 */
class CoverService {
	private const MAX_WIDTH = 400;
	private const MAX_HEIGHT = 600;

	public function __construct(
		private IAppData $appData,
		private BookMapper $mapper,
	) {
	}

	/**
	 * @return bool whether a cover could be stored
	 */
	public function store(int $folderId, string $data): bool {
		$image = new Image();
		$image->loadFromData($data);
		if (!$image->valid()) {
			return false;
		}
		$image->fixOrientation();
		$image->scaleDownToFit(self::MAX_WIDTH, self::MAX_HEIGHT);
		$scaled = $image->data();
		if ($scaled === null) {
			return false;
		}
		$folder = $this->getFolder();
		$name = (string)$folderId;
		if ($folder->fileExists($name)) {
			$folder->getFile($name)->putContent($scaled);
		} else {
			$folder->newFile($name, $scaled);
		}
		return true;
	}

	/**
	 * @throws NotFoundException
	 */
	public function get(int $folderId): ISimpleFile {
		return $this->getFolder()->getFile((string)$folderId);
	}

	/**
	 * Delete the covers of the given books, unless another user still has
	 * the book in their library. Call it after removing the books from the
	 * index.
	 *
	 * @param int[] $folderIds
	 */
	public function deleteUnused(array $folderIds): void {
		$unused = array_diff($folderIds, $this->mapper->findUsedFolderIds($folderIds));
		if ($unused === []) {
			return;
		}
		$folder = $this->getFolder();
		foreach ($unused as $folderId) {
			try {
				$folder->getFile((string)$folderId)->delete();
			} catch (NotFoundException) {
			}
		}
	}

	private function getFolder(): ISimpleFolder {
		try {
			return $this->appData->getFolder('covers');
		} catch (NotFoundException) {
			return $this->appData->newFolder('covers');
		}
	}
}
