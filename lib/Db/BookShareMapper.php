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
	 * into their library. Only shares which didn't end.
	 *
	 * @return list<BookShare>
	 */
	public function findAllReceived(string $recipientId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('recipient_id', $qb->createNamedParameter($recipientId)))
			->andWhere($qb->expr()->isNull('ended_at'));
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
	 * The books the user shares, only shares which didn't end
	 *
	 * @return list<BookShare>
	 */
	public function findByOwner(string $ownerId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)))
			->andWhere($qb->expr()->isNull('ended_at'));
		return $this->findEntities($qb);
	}

	/**
	 * The books which connect the user with another user: the books the
	 * user shared and the books shared with them which are in their
	 * library, also those whose share ended
	 *
	 * @return list<BookShare>
	 */
	public function findConnections(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->orX(
				$qb->expr()->eq('owner_id', $qb->createNamedParameter($userId)),
				$qb->expr()->eq('recipient_id', $qb->createNamedParameter($userId)),
			))
			->andWhere($qb->expr()->isNotNull('recipient_folder_id'));
		return $this->findEntities($qb);
	}

	/**
	 * Forget the ended shares of books the user removed from their library
	 *
	 * @param int[] $folderIds the user's removed books
	 */
	public function deleteEndedForBooks(string $userId, array $folderIds): void {
		foreach (array_chunk(array_values($folderIds), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$ids = $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY);
			$user = $qb->createNamedParameter($userId);
			$qb->delete($this->getTableName())
				->where($qb->expr()->isNotNull('ended_at'))
				->andWhere($qb->expr()->orX(
					$qb->expr()->andX($qb->expr()->eq('owner_id', $user), $qb->expr()->in('owner_folder_id', $ids)),
					$qb->expr()->andX($qb->expr()->eq('recipient_id', $user), $qb->expr()->in('recipient_folder_id', $ids)),
				));
			$qb->executeStatement();
		}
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
