<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<HistoryEvent>
 */
class HistoryEventMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'booklib_history', HistoryEvent::class);
	}

	/**
	 * The user's events which happened in the given time span, oldest first
	 *
	 * @return list<HistoryEvent>
	 */
	public function findForUser(string $userId, int $from, int $to): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->gte('occurred_at', $qb->createNamedParameter($from, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->lt('occurred_at', $qb->createNamedParameter($to, IQueryBuilder::PARAM_INT)))
			->orderBy('occurred_at')
			->addOrderBy('id');
		return $this->findEntities($qb);
	}

	/**
	 * Whether an event of this type was recorded for the book since the given time
	 */
	public function hasEventSince(string $userId, int $folderId, string $type, int $since): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('folder_id', $qb->createNamedParameter($folderId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('type', $qb->createNamedParameter($type)))
			->andWhere($qb->expr()->gte('recorded_at', $qb->createNamedParameter($since, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$found = $result->fetchOne() !== false;
		$result->closeCursor();
		return $found;
	}

	public function deleteByUser(string $userId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$qb->executeStatement();
	}
}
