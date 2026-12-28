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
 * Something that happened to a book in the user's library, see
 * HistoryService
 *
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method int getFolderId()
 * @method void setFolderId(int $folderId)
 * @method string getType()
 * @method void setType(string $type)
 * @method int getOccurredAt()
 * @method void setOccurredAt(int $occurredAt)
 * @method int getRecordedAt()
 * @method void setRecordedAt(int $recordedAt)
 * @method string|null getData()
 * @method void setData(?string $data)
 */
class HistoryEvent extends Entity {
	protected $userId;
	/** file id of the book's folder, the book id */
	protected $folderId;
	/** one of the HistoryService::* constants */
	protected $type;
	/** when it happened, e.g. the finish date the user entered */
	protected $occurredAt;
	/** when the app learned about it */
	protected $recordedAt;
	/** JSON object with the details of the event */
	protected $data;

	public function __construct() {
		$this->addType('userId', Types::STRING);
		$this->addType('folderId', Types::BIGINT);
		$this->addType('type', Types::STRING);
		$this->addType('occurredAt', Types::BIGINT);
		$this->addType('recordedAt', Types::BIGINT);
		$this->addType('data', Types::TEXT);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getDataArray(): array {
		$data = $this->data === null ? null : json_decode((string)$this->data, true);
		return is_array($data) ? $data : [];
	}
}
