<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Db;

use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * The book in a highlight service that belongs to a book in the library,
 * and the highlights already imported from it
 *
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method int getFolderId()
 * @method void setFolderId(int $folderId)
 * @method string getProvider()
 * @method void setProvider(string $provider)
 * @method string getRemoteId()
 * @method void setRemoteId(string $remoteId)
 * @method string|null getRemoteTitle()
 * @method void setRemoteTitle(?string $remoteTitle)
 * @method string getImported()
 * @method void setImported(string $imported)
 * @method int|null getSyncedAt()
 * @method void setSyncedAt(?int $syncedAt)
 */
class HighlightLink extends Entity {
	public const REMOTE_ID_MAX_LENGTH = 255;
	public const REMOTE_TITLE_MAX_LENGTH = 512;

	protected $userId;
	/** file id of the book's folder */
	protected $folderId;
	/** id of the highlight service */
	protected $provider;
	/** id of the book in the service */
	protected $remoteId;
	/** title of the book in the service, to show which book is linked */
	protected $remoteTitle;
	/** JSON list of the ids of the highlights already imported */
	protected $imported = '[]';
	protected $syncedAt;

	public function __construct() {
		$this->addType('userId', Types::STRING);
		$this->addType('folderId', Types::BIGINT);
		$this->addType('provider', Types::STRING);
		$this->addType('remoteId', Types::STRING);
		$this->addType('remoteTitle', Types::STRING);
		$this->addType('imported', Types::TEXT);
		$this->addType('syncedAt', Types::BIGINT);
	}

	/**
	 * @return list<string>
	 */
	public function getImportedIds(): array {
		$ids = json_decode((string)$this->imported, true);
		return is_array($ids) ? array_values(array_filter($ids, 'is_string')) : [];
	}

	/**
	 * @param list<string> $ids
	 */
	public function setImportedIds(array $ids): void {
		$this->setImported(json_encode(array_values(array_unique($ids)), JSON_THROW_ON_ERROR));
	}
}
