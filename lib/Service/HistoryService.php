<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Service;

use OCA\BookLibrary\Db\Book;
use OCA\BookLibrary\Db\HistoryEvent;
use OCA\BookLibrary\Db\HistoryEventMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;

/**
 * The reading history: what happened to the books of a user, kept even
 * when a book is deleted or read again, for a review of the year later.
 *
 * Every event has two times: when it happened (occurredAt, e.g. the finish
 * date the user entered) and when the app learned about it (recordedAt).
 * Events whose times are far apart were most likely entered afterwards,
 * e.g. when a user adds the books they read in the past. The history only
 * records the facts, deciding what counts for a review is up to its reader.
 *
 * See docs/reading-history.md for the events and their data.
 */
class HistoryService {
	/** a book was found in the library for the first time */
	public const ADDED = 'added';
	/** a book was deleted or disappeared from the library */
	public const REMOVED = 'removed';
	/** the reading status changed to anything but read */
	public const STATUS = 'status';
	/** the book was marked as read, or its finish date was changed */
	public const FINISHED = 'finished';
	public const RATED = 'rated';
	/** the notes were edited, recorded at most once a day per book */
	public const NOTES = 'notes';
	/** the highlights were edited by hand, recorded at most once a day per book */
	public const HIGHLIGHTS = 'highlights';
	/** new highlights were imported from a highlight service */
	public const HIGHLIGHTS_SYNCED = 'highlights_synced';
	/** the book was sent to an e-reader */
	public const SENT = 'sent';

	private const ONCE_A_DAY = [self::NOTES, self::HIGHLIGHTS];
	private const DAY = 86400;

	public function __construct(
		private HistoryEventMapper $mapper,
		private ITimeFactory $timeFactory,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Record an event. This never fails: a history which misses an event
	 * is better than an action of the user which fails because of it.
	 *
	 * @param array<string, mixed> $data
	 * @param ?int $occurredAt when it happened, now if null
	 */
	public function record(string $userId, int $folderId, string $type, array $data = [], ?int $occurredAt = null): void {
		try {
			$now = $this->timeFactory->getTime();
			if (in_array($type, self::ONCE_A_DAY, true)
				&& $this->mapper->hasEventSince($userId, $folderId, $type, $now - self::DAY)) {
				return;
			}
			$event = new HistoryEvent();
			$event->setUserId($userId);
			$event->setFolderId($folderId);
			$event->setType($type);
			$event->setOccurredAt($occurredAt ?? $now);
			$event->setRecordedAt($now);
			$event->setData($data === [] ? null : json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
			$this->mapper->insert($event);
		} catch (\Throwable $e) {
			$this->logger->warning('Could not record the "' . $type . '" event of book ' . $folderId, ['exception' => $e]);
		}
	}

	/**
	 * What is known about the book at the time of the event, so the history
	 * still knows the book after it was deleted or changed. Callers add the
	 * shelf, where it is known.
	 *
	 * @return array{title: ?string, authors: list<string>, format: string, language?: string, published?: string}
	 */
	public static function snapshot(Book $book): array {
		$snapshot = [
			'title' => $book->getTitle(),
			'authors' => array_column($book->getAuthorList(), 'name'),
			'format' => $book->getFileId() === null ? 'paper' : 'ebook',
		];
		if ($book->getLanguage() !== null) {
			$snapshot['language'] = $book->getLanguage();
		}
		if ($book->getPublished() !== null) {
			$snapshot['published'] = $book->getPublished();
		}
		return $snapshot;
	}

	public function deleteForUser(string $userId): void {
		$this->mapper->deleteByUser($userId);
	}
}
