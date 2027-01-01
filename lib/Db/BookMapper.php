<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<Book>
 */
class BookMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'booklib_books', Book::class);
	}

	/**
	 * @return array<int, Book> indexed by folder id
	 */
	public function findAllForUser(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$result = [];
		foreach ($this->findEntities($qb) as $book) {
			$result[$book->getFolderId()] = $book;
		}
		return $result;
	}

	/**
	 * Books of the user whose title or one of whose authors contains the
	 * term, case insensitive
	 *
	 * @return list<Book>
	 */
	public function search(string $userId, string $term, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$pattern = $qb->createNamedParameter('%' . $this->db->escapeLikeParameter($term) . '%');
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->iLike('title', $pattern),
				$qb->expr()->iLike('author', $pattern),
			))
			->orderBy('title')
			->setMaxResults($limit);
		return $this->findEntities($qb);
	}

	/**
	 * The first books of the user's "Up next" list, in its order
	 *
	 * @return list<Book>
	 */
	public function findUpNext(string $userId, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->isNotNull('up_next'))
			->orderBy('up_next')
			->setMaxResults($limit);
		return $this->findEntities($qb);
	}

	/**
	 * The books the user finished last, the latest first. Books read
	 * earlier, without finish date, are not among them.
	 *
	 * @return list<Book>
	 */
	public function findRecentlyFinished(string $userId, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter(Book::STATUS_READ)))
			->andWhere($qb->expr()->isNotNull('finished_at'))
			->orderBy('finished_at', 'DESC')
			->addOrderBy('id', 'DESC')
			->setMaxResults($limit);
		return $this->findEntities($qb);
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function findByFolderId(string $userId, int $folderId): Book {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('folder_id', $qb->createNamedParameter($folderId, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/**
	 * @param int[] $folderIds
	 * @return array<int, Book> the user's books with these folder ids, by folder id
	 */
	public function findByFolderIds(string $userId, array $folderIds): array {
		$books = [];
		foreach (array_chunk(array_values(array_unique($folderIds)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from($this->getTableName())
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->in('folder_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			foreach ($this->findEntities($qb) as $book) {
				$books[$book->getFolderId()] = $book;
			}
		}
		return $books;
	}

	/**
	 * @param int[] $ids
	 */
	public function deleteByIds(array $ids): void {
		foreach (array_chunk($ids, 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->delete($this->getTableName())
				->where($qb->expr()->in('id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			$qb->executeStatement();
		}
	}

	/**
	 * @return int[] folder ids of all books of the user
	 */
	public function findFolderIdsForUser(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('folder_id')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$result = $qb->executeQuery();
		$folderIds = [];
		while (($folderId = $result->fetchOne()) !== false) {
			$folderIds[] = (int)$folderId;
		}
		$result->closeCursor();
		return $folderIds;
	}

	/**
	 * @param int[] $folderIds
	 * @return int[] those of the given folder ids which are a book of any user
	 */
	public function findUsedFolderIds(array $folderIds): array {
		$used = [];
		foreach (array_chunk(array_values(array_unique($folderIds)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->selectDistinct('folder_id')
				->from($this->getTableName())
				->where($qb->expr()->in('folder_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			$result = $qb->executeQuery();
			while (($folderId = $result->fetchOne()) !== false) {
				$used[] = (int)$folderId;
			}
			$result->closeCursor();
		}
		return $used;
	}

	public function deleteByUser(string $userId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$qb->executeStatement();
	}

	/**
	 * Highest position in the user's "Up next" list, -1 if it is empty
	 */
	public function maxUpNext(string $userId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->max('up_next'))
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$result = $qb->executeQuery();
		$max = $result->fetchOne();
		$result->closeCursor();
		return $max === null || $max === false ? -1 : (int)$max;
	}
}
