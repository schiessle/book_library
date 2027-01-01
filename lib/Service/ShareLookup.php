<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Service;

use OCA\BookLibrary\ResponseDefinitions;
use OCP\Files\File;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;

/**
 * Who the user shared their EPUB files with: the books shared from the
 * library, and EPUB files shared in the Files app. Not yet accepted shares
 * are included.
 *
 * @psalm-import-type BookLibraryBookShare from ResponseDefinitions
 */
class ShareLookup {
	public function __construct(
		private IShareManager $shareManager,
		private IUserManager $userManager,
	) {
	}

	/**
	 * The user shares of all files the user shared, one query for the
	 * whole library
	 *
	 * @return array<int, list<BookLibraryBookShare>> by file id
	 */
	public function byFile(IUser $owner): array {
		$result = [];
		foreach ($this->shareManager->getSharesBy($owner->getUID(), IShare::TYPE_USER, null, false, -1) as $share) {
			if ($share->getNodeType() === 'file') {
				$result[$share->getNodeId()][] = $this->serialize($share);
			}
		}
		return array_map($this->sorted(...), $result);
	}

	/**
	 * @return list<BookLibraryBookShare>
	 */
	public function ofFile(IUser $owner, File $file): array {
		return $this->sorted(array_map(
			$this->serialize(...),
			$this->shareManager->getSharesBy($owner->getUID(), IShare::TYPE_USER, $file, false, -1),
		));
	}

	/**
	 * @return BookLibraryBookShare
	 */
	public function serialize(IShare $share): array {
		$userId = $share->getSharedWith();
		return [
			'id' => $share->getId(),
			'userId' => $userId,
			'displayName' => $this->userManager->getDisplayName($userId) ?? $userId,
			'accepted' => $share->getStatus() === IShare::STATUS_ACCEPTED,
		];
	}

	/**
	 * @param list<BookLibraryBookShare> $shares
	 * @return list<BookLibraryBookShare>
	 */
	private function sorted(array $shares): array {
		usort($shares, fn (array $a, array $b) => strnatcasecmp($a['displayName'], $b['displayName']));
		return $shares;
	}
}
