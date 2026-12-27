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
 * The books finished last. The subtitle says what is still missing, a
 * rating or notes, so the widget reminds of them while the book is fresh.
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
			$rated = $book->getRating() !== null;
			$notes = $this->library->hasNotes($user, $book->getFolderId());
			$subtitle = match (true) {
				!$rated && !$notes => $this->l10n->t('No rating and no notes yet'),
				!$rated => $this->l10n->t('No rating yet'),
				!$notes => $this->l10n->t('No notes yet'),
				$book->getFinishedAt() !== null => $this->l10n->t('Finished on %s', [$this->dateFormatter->formatDate($book->getFinishedAt(), 'long')]),
				default => $book->getAuthor() ?? '',
			};
			$items[] = $this->item($book, $subtitle);
		}
		return new WidgetItems($items, $this->l10n->t('No finished books yet'));
	}
}
