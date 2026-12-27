<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Search;

use OCA\BookLibrary\AppInfo\Application;
use OCA\BookLibrary\Db\BookMapper;
use OCA\BookLibrary\Service\LibraryService;
use OCA\BookLibrary\Service\TagService;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Search\IFilteringProvider;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResult;
use OCP\Search\SearchResultEntry;

/**
 * Finds books by title and author, authors, shelves and tags of the
 * library in the unified search, and opens them in the app.
 *
 * Books and authors are searched in the database, shelves by listing the
 * library folder and tags among the tags of the user's books, so a search
 * doesn't read the books' files.
 */
class LibrarySearchProvider implements IFilteringProvider {
	/** most books looked at, the authors are taken from them as well */
	private const MAX_BOOKS = 200;

	public function __construct(
		private BookMapper $books,
		private LibraryService $library,
		private TagService $tags,
		private IURLGenerator $urlGenerator,
		private IL10N $l10n,
	) {
	}

	#[\Override]
	public function getId(): string {
		return Application::APP_ID;
	}

	#[\Override]
	public function getName(): string {
		return $this->l10n->t('Books');
	}

	#[\Override]
	public function getOrder(string $route, array $routeParameters): ?int {
		// first in the app itself
		return str_starts_with($route, Application::APP_ID . '.') ? -1 : 35;
	}

	#[\Override]
	public function getSupportedFilters(): array {
		return ['term'];
	}

	#[\Override]
	public function getAlternateIds(): array {
		return [];
	}

	#[\Override]
	public function getCustomFilters(): array {
		return [];
	}

	#[\Override]
	public function search(IUser $user, ISearchQuery $query): SearchResult {
		$term = trim((string)($query->getFilter('term')?->get() ?? ''));
		if ($term === '') {
			return SearchResult::complete($this->getName(), []);
		}
		$entries = $this->entries($user, $term);
		$offset = (int)($query->getCursor() ?? 0);
		$page = array_slice($entries, $offset, $query->getLimit());
		if ($offset + count($page) >= count($entries)) {
			return SearchResult::complete($this->getName(), $page);
		}
		return SearchResult::paginated($this->getName(), $page, $offset + count($page));
	}

	/**
	 * All results: the authors, shelves and tags, as they lead to a list of
	 * books, then the books
	 *
	 * @return list<SearchResultEntry>
	 */
	private function entries(IUser $user, string $term): array {
		$books = $this->books->search($user->getUID(), $term, self::MAX_BOOKS);

		/** @var array<string, int> $authors number of books by author name */
		$authors = [];
		foreach ($books as $book) {
			foreach ($book->getAuthorList() as $author) {
				if (mb_stripos($author['name'], $term) !== false) {
					$authors[$author['name']] = ($authors[$author['name']] ?? 0) + 1;
				}
			}
		}
		uksort($authors, 'strnatcasecmp');

		$entries = [];
		foreach ($authors as $name => $count) {
			$entries[] = new SearchResultEntry(
				'',
				$name,
				$this->l10n->n('%n book', '%n books', $count),
				$this->appUrl('author', $name),
				$this->urlGenerator->imagePath('core', 'actions/user.svg'),
			);
		}
		foreach ($this->library->getShelfNames($user) as $shelf) {
			if (mb_stripos($shelf, $term) !== false) {
				$entries[] = new SearchResultEntry(
					'',
					$shelf,
					$this->l10n->t('Shelf'),
					$this->appUrl('shelf', $shelf),
					$this->urlGenerator->imagePath(Application::APP_ID, 'shelf.svg'),
				);
			}
		}
		foreach ($this->matchingTags($user, $term) as $tag) {
			$entries[] = new SearchResultEntry(
				'',
				$tag['name'],
				$this->l10n->n('Tag of %n book', 'Tag of %n books', $tag['count']),
				$this->appUrl('tag', $tag['id']),
				$this->urlGenerator->imagePath('core', 'actions/tag.svg'),
			);
		}
		foreach ($books as $book) {
			$cover = $book->getHasCover()
				? $this->urlGenerator->linkToRoute(Application::APP_ID . '.cover.get', [
					'id' => $book->getFolderId(),
					'v' => crc32($book->getSourceVersion()),
				])
				: '';
			$entries[] = new SearchResultEntry(
				$cover,
				$book->getTitle() ?? '',
				$book->getAuthor() ?? '',
				// opens the book on its shelf, see PageController::open()
				$this->urlGenerator->linkToRoute(Application::APP_ID . '.page.open', ['fileId' => $book->getFolderId()]),
				$this->urlGenerator->imagePath(Application::APP_ID, 'app-dark.svg'),
			);
		}
		return $entries;
	}

	/**
	 * The tags of the user's books whose name contains the term
	 *
	 * @return list<array{id: string, name: string, count: int}>
	 */
	private function matchingTags(IUser $user, string $term): array {
		$folderIds = $this->books->findFolderIdsForUser($user->getUID());
		$tags = [];
		foreach ($this->tags->getTagsForFolders($user, $folderIds) as $bookTags) {
			foreach ($bookTags as $tag) {
				if (mb_stripos($tag['name'], $term) !== false) {
					$tags[$tag['id']] ??= ['id' => $tag['id'], 'name' => $tag['name'], 'count' => 0];
					$tags[$tag['id']]['count']++;
				}
			}
		}
		$tags = array_values($tags);
		usort($tags, fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));
		return $tags;
	}

	/**
	 * Link to a page of the app, see PageController::go()
	 */
	private function appUrl(string $view, string $name): string {
		return $this->urlGenerator->linkToRoute(Application::APP_ID . '.page.go', ['view' => $view, 'name' => $name]);
	}
}
