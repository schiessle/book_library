<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Highlights;

use OCA\BookLibrary\Db\HighlightLink;
use OCA\BookLibrary\Db\HighlightLinkMapper;
use OCA\BookLibrary\ResponseDefinitions;
use OCA\BookLibrary\Service\HistoryService;
use OCA\BookLibrary\Service\LibraryException;
use OCA\BookLibrary\Service\LibraryService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDateTimeFormatter;
use OCP\IL10N;
use OCP\IUser;

/**
 * Imports the highlights of a book from a highlight service into the
 * book's highlights.md.
 *
 * The first sync of a book finds the book in the service (see BookMatcher)
 * or lets the user choose it, and remembers it. Every sync appends only the
 * highlights not imported before: into an empty highlights.md as they are,
 * otherwise below a heading with the name of the service and the date.
 * Highlights whose text is already in the file, e.g. imported by another
 * tool, are skipped as well. Highlights the user deleted from the file are
 * not imported again, unless the whole file was deleted or emptied: then
 * the next sync starts over.
 *
 * @psalm-import-type BookLibraryBook from ResponseDefinitions
 * @psalm-import-type BookLibraryHighlightProvider from ResponseDefinitions
 * @psalm-import-type BookLibraryHighlightSync from ResponseDefinitions
 */
class HighlightSyncService {
	private const MAX_VALUE_LENGTH = 1024;
	/** shorter passages are too likely to be part of another one */
	private const MIN_FINGERPRINT_LENGTH = 20;

	public function __construct(
		private ProviderRegistry $registry,
		private HighlightLinkMapper $links,
		private LibraryService $library,
		private BookMatcher $matcher,
		private HighlightFormatter $formatter,
		private IDateTimeFormatter $dateFormatter,
		private ITimeFactory $timeFactory,
		private IL10N $l10n,
		private HistoryService $history,
	) {
	}

	/**
	 * @return list<BookLibraryHighlightProvider>
	 */
	public function getProviders(IUser $user): array {
		return array_values(array_map(fn (IHighlightProvider $provider) => $this->describe($provider, $user), $this->registry->getProviders()));
	}

	/**
	 * @param array<array-key, mixed> $values
	 * @return BookLibraryHighlightProvider
	 * @throws LibraryException
	 * @throws HighlightProviderException
	 */
	public function connect(IUser $user, string $providerId, array $values): array {
		$provider = $this->provider($providerId);
		$clean = [];
		foreach ($provider->getSettingFields() as $field) {
			$value = $values[$field->key] ?? '';
			if (!is_string($value) || mb_strlen($value) > self::MAX_VALUE_LENGTH) {
				throw new LibraryException($this->l10n->t('Invalid value for %s', [$field->label]));
			}
			$value = $field->type === SettingField::TYPE_PASSWORD ? $value : trim($value);
			if ($field->required && $value === '') {
				throw new LibraryException($this->l10n->t('Please fill in %s', [$field->label]));
			}
			$clean[$field->key] = $value;
		}
		$provider->connect($user->getUID(), $clean);
		return $this->describe($provider, $user);
	}

	/**
	 * Forget the account and which books and highlights were imported from it
	 *
	 * @return BookLibraryHighlightProvider
	 * @throws LibraryException
	 */
	public function disconnect(IUser $user, string $providerId): array {
		$provider = $this->provider($providerId);
		$provider->disconnect($user->getUID());
		$this->links->deleteByProvider($user->getUID(), $providerId);
		return $this->describe($provider, $user);
	}

	/**
	 * @param ?string $remoteId the book in the service the user chose, null to use the one linked before or find it
	 * @return BookLibraryHighlightSync
	 * @throws LibraryException
	 * @throws HighlightProviderException
	 */
	public function sync(IUser $user, int $bookId, string $providerId, ?string $remoteId = null): array {
		$provider = $this->provider($providerId);
		$userId = $user->getUID();
		if ($provider->getAccount($userId) === null) {
			throw new LibraryException($this->l10n->t('Please connect your %s account in the settings first', [$provider->getName()]));
		}
		$book = $this->library->getBook($user, $bookId);

		try {
			$link = $this->links->find($userId, $bookId, $providerId);
		} catch (DoesNotExistException) {
			$link = null;
		}
		$isNew = $link === null;
		if ($remoteId !== null || $link === null) {
			$remoteBooks = $provider->listBooks($userId);
			if ($remoteId !== null) {
				$remoteBook = $this->findRemoteBook($remoteBooks, $remoteId);
			} else {
				$result = $this->matcher->match($this->matchData($user, $book), $remoteBooks);
				$remoteBook = $result['match'];
				if ($remoteBook === null) {
					return $this->result('choose', 0, null, $result['ranked'], null, 0);
				}
			}
			$link = $this->link($link, $userId, $bookId, $providerId, $remoteBook);
		}

		$content = $this->library->getHighlights($user, $bookId);
		// the user deleted or emptied highlights.md: start over
		$imported = trim($content) === '' ? [] : $link->getImportedIds();
		$highlights = $provider->getHighlights($userId, $link->getRemoteId(), $imported);
		$new = $this->newHighlights($highlights, $imported, $content);
		if ($new !== []) {
			$this->library->setHighlights($user, $bookId, $this->append($content, $new, $provider->getName()), false);
			$this->history->record($userId, $bookId, HistoryService::HIGHLIGHTS_SYNCED, ['provider' => $providerId, 'count' => count($new)]);
		}

		// also the ones skipped as duplicates, to not compare them again
		$link->setImportedIds([...$imported, ...array_map(fn (Highlight $highlight) => $highlight->id, $highlights)]);
		$link->setSyncedAt($this->timeFactory->getTime());
		$isNew ? $this->links->insert($link) : $this->links->update($link);

		return $this->result('synced', count($new), $link->getRemoteTitle(), [], $new === [] ? $book : $this->library->getBook($user, $bookId), count($link->getImportedIds()));
	}

	/**
	 * @param list<Highlight> $highlights
	 * @param list<string> $imported
	 * @return list<Highlight> the highlights to add, sorted
	 */
	private function newHighlights(array $highlights, array $imported, string $content): array {
		$known = array_flip($imported);
		$existing = HighlightFormatter::fingerprint($content);
		$new = [];
		foreach ($highlights as $highlight) {
			if (isset($known[$highlight->id]) || trim($highlight->text . ($highlight->note ?? '')) === '') {
				continue;
			}
			$fingerprint = HighlightFormatter::fingerprint($highlight->text !== '' ? $highlight->text : ($highlight->note ?? ''));
			if (mb_strlen($fingerprint) >= self::MIN_FINGERPRINT_LENGTH && str_contains($existing, $fingerprint)) {
				continue;
			}
			$known[$highlight->id] = true;
			$new[] = $highlight;
		}
		return $this->formatter->sort($new);
	}

	/**
	 * @param list<Highlight> $highlights
	 */
	private function append(string $content, array $highlights, string $providerName): string {
		$markdown = $this->formatter->format(
			$highlights,
			$this->l10n->t('Note:'),
			fn (int $first, int $last): string => $first === $last
				? $this->l10n->t('Page %s', [$first])
				: $this->l10n->t('Pages %1$s–%2$s', [$first, $last]),
		);
		if (trim($content) === '') {
			return $markdown . "\n";
		}
		$date = $this->dateFormatter->formatDate($this->timeFactory->getTime(), 'medium');
		$heading = $this->l10n->t('%1$s sync %2$s', [$providerName, $date]);
		return rtrim($content) . "\n\n## " . $heading . "\n\n" . $markdown . "\n";
	}

	/**
	 * @param BookLibraryBook $book
	 * @return array{title: string, authors: list<string>, isbn: ?string, fileName: ?string, size: ?int, md5: ?string}
	 */
	private function matchData(IUser $user, array $book): array {
		$epub = $this->library->getEpubFile($user, $book['id']);
		$md5 = null;
		if ($epub !== null) {
			$hash = $epub->hash('md5');
			$md5 = is_string($hash) && $hash !== '' ? $hash : null;
		}
		return [
			'title' => $book['title'],
			'authors' => array_map(fn (array $author) => $author['name'], $book['authors']),
			'isbn' => $book['isbn'],
			'fileName' => $epub?->getName(),
			'size' => $epub === null ? null : (int)$epub->getSize(),
			'md5' => $md5,
		];
	}

	/**
	 * @param list<RemoteBook> $remoteBooks
	 * @throws LibraryException
	 */
	private function findRemoteBook(array $remoteBooks, string $remoteId): RemoteBook {
		foreach ($remoteBooks as $remoteBook) {
			if ($remoteBook->id === $remoteId) {
				return $remoteBook;
			}
		}
		throw new LibraryException($this->l10n->t('The book was not found in your account'), 404);
	}

	private function link(?HighlightLink $link, string $userId, int $bookId, string $providerId, RemoteBook $remoteBook): HighlightLink {
		if ($link === null || $link->getRemoteId() !== $remoteBook->id) {
			// another book: its highlights were not imported yet
			$link ??= new HighlightLink();
			$link->setUserId($userId);
			$link->setFolderId($bookId);
			$link->setProvider($providerId);
			$link->setRemoteId(mb_substr($remoteBook->id, 0, HighlightLink::REMOTE_ID_MAX_LENGTH));
			$link->setImportedIds([]);
		}
		$link->setRemoteTitle(mb_substr($remoteBook->title, 0, HighlightLink::REMOTE_TITLE_MAX_LENGTH));
		return $link;
	}

	/**
	 * @throws LibraryException
	 */
	private function provider(string $providerId): IHighlightProvider {
		return $this->registry->getProvider($providerId)
			?? throw new LibraryException($this->l10n->t('Unknown highlight service'), 404);
	}

	/**
	 * @return BookLibraryHighlightProvider
	 */
	private function describe(IHighlightProvider $provider, IUser $user): array {
		return [
			'id' => $provider->getId(),
			'name' => $provider->getName(),
			'account' => $provider->getAccount($user->getUID()),
			'fields' => array_map(fn (SettingField $field) => $field->toArray(), $provider->getSettingFields()),
		];
	}

	/**
	 * @param 'synced'|'choose' $status
	 * @param list<RemoteBook> $candidates
	 * @param ?BookLibraryBook $book
	 * @param int $total highlights of the book in the service, imported before or now
	 * @return BookLibraryHighlightSync
	 */
	private function result(string $status, int $added, ?string $remoteTitle, array $candidates, ?array $book, int $total): array {
		return [
			'status' => $status,
			'added' => $added,
			'total' => $total,
			'remoteTitle' => $remoteTitle,
			'candidates' => array_map(fn (RemoteBook $remoteBook) => [
				'id' => $remoteBook->id,
				'title' => $remoteBook->title,
				'authors' => $remoteBook->authors,
			], $candidates),
			'book' => $book,
		];
	}
}
