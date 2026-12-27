<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Migration;

use Closure;
use OCA\BookLibrary\Db\Book;
use OCA\BookLibrary\Service\HistoryService;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * The reading history, see HistoryService. It starts with what the index
 * already knows: when the books were added, finished and rated. These
 * events are marked as "backfilled", their recordedAt is the time of the
 * migration.
 */
class Version1100Date20261227120000 extends SimpleMigrationStep {
	private const BATCH = 500;

	public function __construct(
		private IDBConnection $db,
	) {
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('booklib_history')) {
			return null;
		}

		$table = $schema->createTable('booklib_history');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		// file id of the book's folder
		$table->addColumn('folder_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('type', Types::STRING, ['notnull' => true, 'length' => 32]);
		$table->addColumn('occurred_at', Types::BIGINT, ['notnull' => true]);
		$table->addColumn('recorded_at', Types::BIGINT, ['notnull' => true]);
		// JSON object
		$table->addColumn('data', Types::TEXT, ['notnull' => false]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['user_id', 'occurred_at'], 'booklib_hist_user_time');
		$table->addIndex(['user_id', 'folder_id', 'type'], 'booklib_hist_book');
		return $schema;
	}

	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from('booklib_history')->setMaxResults(1);
		$result = $qb->executeQuery();
		$hasEvents = $result->fetchOne() !== false;
		$result->closeCursor();
		if ($hasEvents) {
			return;
		}

		$now = time();
		$lastId = 0;
		do {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from('booklib_books')
				->where($qb->expr()->gt('id', $qb->createNamedParameter($lastId, IQueryBuilder::PARAM_INT)))
				->orderBy('id')
				->setMaxResults(self::BATCH);
			$result = $qb->executeQuery();
			$rows = $result->fetchAll();
			$result->closeCursor();

			$this->db->beginTransaction();
			try {
				foreach ($rows as $row) {
					$lastId = (int)$row['id'];
					foreach ($this->events(Book::fromRow($row), $now) as $event) {
						$this->insert($event, $now);
					}
				}
				$this->db->commit();
			} catch (\Throwable $e) {
				$this->db->rollBack();
				throw $e;
			}
		} while (count($rows) === self::BATCH);
	}

	/**
	 * @return list<array{user_id: string, folder_id: int, type: string, occurred_at: int, data: array<string, mixed>}>
	 */
	private function events(Book $book, int $now): array {
		$event = fn (string $type, int $occurredAt, array $data) => [
			'user_id' => $book->getUserId(),
			'folder_id' => $book->getFolderId(),
			'type' => $type,
			'occurred_at' => $occurredAt,
			'data' => $data + ['backfilled' => true],
		];
		$snapshot = HistoryService::snapshot($book);
		$events = [$event(HistoryService::ADDED, $book->getAddedAt(), $snapshot)];
		$status = $book->getStatus();
		if ($status === Book::STATUS_READ && $book->getFinishedAt() !== null) {
			$events[] = $event(HistoryService::FINISHED, $book->getFinishedAt(), $snapshot);
		} elseif ($status !== Book::STATUS_UNREAD && $status !== Book::STATUS_READ) {
			// when the user started reading is unknown
			$events[] = $event(HistoryService::STATUS, $now, ['from' => Book::STATUS_UNREAD, 'to' => $status]);
		}
		if ($book->getRating() !== null) {
			$events[] = $event(HistoryService::RATED, $book->getFinishedAt() ?? $now, ['rating' => $book->getRating(), 'previous' => null]);
		}
		return $events;
	}

	/**
	 * @param array{user_id: string, folder_id: int, type: string, occurred_at: int, data: array<string, mixed>} $event
	 */
	private function insert(array $event, int $now): void {
		$qb = $this->db->getQueryBuilder();
		$qb->insert('booklib_history')
			->values([
				'user_id' => $qb->createNamedParameter($event['user_id']),
				'folder_id' => $qb->createNamedParameter($event['folder_id'], IQueryBuilder::PARAM_INT),
				'type' => $qb->createNamedParameter($event['type']),
				'occurred_at' => $qb->createNamedParameter($event['occurred_at'], IQueryBuilder::PARAM_INT),
				'recorded_at' => $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT),
				'data' => $qb->createNamedParameter(json_encode($event['data'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
			])
			->executeStatement();
	}
}
