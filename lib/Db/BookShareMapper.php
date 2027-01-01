<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<BookShare>
 */
class BookShareMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'booklib_shares', BookShare::class);
	}

	/**
	 * The books shared with the user which are in their library
	 *
	 * @return array<int, BookShare> indexed by the folder id of the recipient's book
	 */
	public function findReceived(string $recipientId): array {
		$result = [];
		foreach ($this->findAllReceived($recipientId) as $share) {
			$folderId = $share->getRecipientFolderId();
			if ($folderId !== null) {
				$result[$folderId] = $share;
			}
		}
		return $result;
	}

	/**
	 * The books shared with the user, also those which couldn't be put
	 * into their library
	 *
	 * @return list<BookShare>
	 */
	public function findAllReceived(string $recipientId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('recipient_id', $qb->createNamedParameter($recipientId)));
		return $this->findEntities($qb);
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function findByShareId(int $shareId): BookShare {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('share_id', $qb->createNamedParameter($shareId, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/**
	 * The books the user shared
	 *
	 * @return list<BookShare>
	 */
	public function findByOwner(string $ownerId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)));
		return $this->findEntities($qb);
	}

	public function existsForShare(int $shareId): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from($this->getTableName())
			->where($qb->expr()->eq('share_id', $qb->createNamedParameter($shareId, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$exists = $result->fetchOne() !== false;
		$result->closeCursor();
		return $exists;
	}

	public function deleteByShareId(int $shareId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('share_id', $qb->createNamedParameter($shareId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	/**
	 * The books the user shared and the books shared with them
	 */
	public function deleteByUser(string $userId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->orX(
				$qb->expr()->eq('owner_id', $qb->createNamedParameter($userId)),
				$qb->expr()->eq('recipient_id', $qb->createNamedParameter($userId)),
			));
		$qb->executeStatement();
	}
}
