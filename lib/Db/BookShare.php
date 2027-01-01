<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Db;

use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * A book shared with another user: the owner shares the EPUB file, and
 * it becomes a book in the recipient's library. This connects the two
 * books, also after the share ended, so both see each other's rating.
 *
 * @method int getShareId()
 * @method void setShareId(int $shareId)
 * @method string getOwnerId()
 * @method void setOwnerId(string $ownerId)
 * @method int getOwnerFolderId()
 * @method void setOwnerFolderId(int $ownerFolderId)
 * @method string getRecipientId()
 * @method void setRecipientId(string $recipientId)
 * @method int|null getRecipientFolderId()
 * @method void setRecipientFolderId(?int $recipientFolderId)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method int|null getDeletedAt()
 * @method void setDeletedAt(?int $deletedAt)
 * @method int|null getEndedAt()
 * @method void setEndedAt(?int $endedAt)
 */
class BookShare extends Entity {
	/** id of the Nextcloud share of the EPUB file */
	protected $shareId;
	protected $ownerId;
	/** file id of the owner's book folder */
	protected $ownerFolderId;
	protected $recipientId;
	/** file id of the recipient's book folder, null if the book couldn't be put into their library */
	protected $recipientFolderId;
	protected $createdAt = 0;
	/** when the owner deleted the book, null while it exists (again, after a restore from the trash bin) */
	protected $deletedAt;
	/** when the share ended, null while it exists */
	protected $endedAt;

	public function __construct() {
		$this->addType('shareId', Types::BIGINT);
		$this->addType('ownerId', Types::STRING);
		$this->addType('ownerFolderId', Types::BIGINT);
		$this->addType('recipientId', Types::STRING);
		$this->addType('recipientFolderId', Types::BIGINT);
		$this->addType('createdAt', Types::BIGINT);
		$this->addType('deletedAt', Types::BIGINT);
		$this->addType('endedAt', Types::BIGINT);
	}
}
