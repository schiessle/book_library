<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Dashboard;

use OCA\BookLibrary\AppInfo\Application;
use OCA\BookLibrary\Db\Book;
use OCP\Dashboard\IAPIWidgetV2;
use OCP\Dashboard\IButtonWidget;
use OCP\Dashboard\IIconWidget;
use OCP\Dashboard\Model\WidgetButton;
use OCP\Dashboard\Model\WidgetItem;
use OCP\IL10N;
use OCP\IURLGenerator;

/**
 * A dashboard widget with a list of books. The dashboard renders the items
 * itself, so the widgets need no script of their own, and they are shown
 * by the mobile apps as well. The books are read from the book index only.
 */
abstract class BookWidget implements IAPIWidgetV2, IIconWidget, IButtonWidget {
	public function __construct(
		protected IL10N $l10n,
		protected IURLGenerator $urlGenerator,
	) {
	}

	/** the page of the app with all books of the widget, e.g. "/upnext" */
	abstract protected function page(): string;

	/** the icon in img/ */
	abstract protected function icon(): string;

	#[\Override]
	public function getIconClass(): string {
		return '';
	}

	#[\Override]
	public function getIconUrl(): string {
		return $this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath(Application::APP_ID, $this->icon()));
	}

	#[\Override]
	public function getUrl(): ?string {
		return $this->urlGenerator->getAbsoluteURL($this->urlGenerator->linkToRoute(Application::APP_ID . '.page.index') . '#' . $this->page());
	}

	#[\Override]
	public function load(): void {
	}

	#[\Override]
	public function getWidgetButtons(string $userId): array {
		return [new WidgetButton(WidgetButton::TYPE_MORE, (string)$this->getUrl(), $this->l10n->t('Show all'))];
	}

	/**
	 * The book with its cover, it opens the book in the app
	 */
	protected function item(Book $book, string $subtitle): WidgetItem {
		$icon = $book->getHasCover()
			? $this->urlGenerator->linkToRoute(Application::APP_ID . '.cover.get', [
				'id' => $book->getFolderId(),
				'v' => crc32($book->getSourceVersion()),
			])
			: $this->urlGenerator->imagePath(Application::APP_ID, 'app-dark.svg');
		return new WidgetItem(
			$book->getTitle() ?? '',
			$subtitle,
			// opens the book on its shelf, see PageController::open()
			$this->urlGenerator->linkToRouteAbsolute(Application::APP_ID . '.page.open', ['fileId' => $book->getFolderId()]),
			$this->urlGenerator->getAbsoluteURL($icon),
			(string)$book->getFolderId(),
		);
	}
}
