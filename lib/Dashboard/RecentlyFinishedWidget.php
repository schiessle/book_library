<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Dashboard;

use OCA\BookLibrary\Db\BookMapper;
use OCA\BookLibrary\Service\LibraryService;
use OCP\Dashboard\Model\WidgetItems;
use OCP\IDateTimeFormatter;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserManager;

/**
 * The books finished last. The subtitle says what to add next, a rating,
 * notes or highlights, so the widget reminds of them while the book is
 * fresh.
 */
class RecentlyFinishedWidget extends BookWidget {
	public function __construct(
		IL10N $l10n,
		IURLGenerator $urlGenerator,
		private BookMapper $books,
		private LibraryService $library,
		private IUserManager $userManager,
		private IDateTimeFormatter $dateFormatter,
	) {
		parent::__construct($l10n, $urlGenerator);
	}

	#[\Override]
	public function getId(): string {
		return 'book_library-recently-finished';
	}

	#[\Override]
	public function getTitle(): string {
		return $this->l10n->t('Recently finished');
	}

	#[\Override]
	public function getOrder(): int {
		return 41;
	}

	#[\Override]
	protected function page(): string {
		return '/read';
	}

	#[\Override]
	protected function icon(): string {
		return 'finished.svg';
	}

	#[\Override]
	public function getItemsV2(string $userId, ?string $since = null, int $limit = 7): WidgetItems {
		$user = $this->userManager->get($userId);
		if ($user === null) {
			return new WidgetItems();
		}
		$items = [];
		foreach ($this->books->findRecentlyFinished($userId, $limit) as $book) {
			$files = $this->library->hasTextFiles($user, $book->getFolderId());
			$subtitle = $this->missing(
				$book->getRating() === null,
				!$files['notes'],
				// highlights are synced from e-readers, paper books have none
				$book->getFileId() !== null && !$files['highlights'],
			) ?? ($book->getFinishedAt() !== null
				? $this->l10n->t('Finished on %s', [$this->dateFormatter->formatDate($book->getFinishedAt(), 'long')])
				: $book->getAuthor() ?? '');
			$items[] = $this->item($book, $subtitle);
		}
		return new WidgetItems($items, $this->l10n->t('No finished books yet'));
	}

	/**
	 * The next thing to add to the book, null if nothing is missing: only
	 * one, as the subtitle is short, and the next one shows up once it is
	 * done
	 */
	private function missing(bool $rating, bool $notes, bool $highlights): ?string {
		return match (true) {
			$rating => $this->l10n->t('No rating yet'),
			$notes => $this->l10n->t('No notes yet'),
			$highlights => $this->l10n->t('No highlights yet'),
			default => null,
		};
	}
}
