<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Dashboard;

use OCA\BookLibrary\Db\BookMapper;
use OCP\Dashboard\Model\WidgetItems;
use OCP\IL10N;
use OCP\IURLGenerator;

/**
 * The first books of the "Up next" list, in its order
 */
class UpNextWidget extends BookWidget {
	public function __construct(
		IL10N $l10n,
		IURLGenerator $urlGenerator,
		private BookMapper $books,
	) {
		parent::__construct($l10n, $urlGenerator);
	}

	#[\Override]
	public function getId(): string {
		return 'book_library-up-next';
	}

	#[\Override]
	public function getTitle(): string {
		return $this->l10n->t('Up next');
	}

	#[\Override]
	public function getOrder(): int {
		return 40;
	}

	#[\Override]
	protected function page(): string {
		return '/upnext';
	}

	#[\Override]
	protected function icon(): string {
		return 'up-next.svg';
	}

	#[\Override]
	public function getItemsV2(string $userId, ?string $since = null, int $limit = 7): WidgetItems {
		$items = [];
		foreach ($this->books->findUpNext($userId, $limit) as $book) {
			$items[] = $this->item($book, $book->getAuthor() ?? '');
		}
		return new WidgetItems($items, $this->l10n->t('Nothing lined up yet. Add the books you want to read next to "Up next" in your library.'));
	}
}
