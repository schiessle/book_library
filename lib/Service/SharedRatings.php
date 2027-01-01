<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Service;

use OCA\BookLibrary\Db\Book;
use OCA\BookLibrary\Db\BookMapper;
use OCA\BookLibrary\Db\BookShare;
use OCA\BookLibrary\Db\BookShareMapper;
use OCA\BookLibrary\ResponseDefinitions;
use OCP\IUserManager;

/**
 * The ratings of a shared book, seen both ways: the owner sees the
 * ratings of everyone they shared the book with, a recipient sees the
 * owner's rating. Recipients don't see each other's. It stays like this
 * when the share ended, as long as both have the book.
 *
 * A rating is only shown for a book the user read, like in their own
 * library: a book read again keeps its rating, but doesn't show it.
 *
 * @psalm-import-type BookLibrarySharedRating from ResponseDefinitions
 */
class SharedRatings {
	public function __construct(
		private BookShareMapper $shares,
		private BookMapper $books,
		private IUserManager $userManager,
	) {
	}

	/**
	 * @return array<int, list<BookLibrarySharedRating>> the users who see the user's rating, with their own rating, by the id of the user's book
	 */
	public function forUser(string $userId): array {
		/** @var array<int, array<string, list<array{link: BookShare, peerFolderId: int}>>> $connections by book, then by user */
		$connections = [];
		/** @var array<string, list<int>> $peerBooks folder ids of the other users' books, by user */
		$peerBooks = [];
		foreach ($this->shares->findConnections($userId) as $link) {
			$isOwner = $link->getOwnerId() === $userId;
			$bookId = $isOwner ? $link->getRecipientFolderId() : $link->getOwnerFolderId();
			$ownBookId = $isOwner ? $link->getOwnerFolderId() : $link->getRecipientFolderId();
			$peer = $isOwner ? $link->getRecipientId() : $link->getOwnerId();
			if ($bookId === null || $ownBookId === null) {
				continue;
			}
			$connections[$ownBookId][$peer][] = ['link' => $link, 'peerFolderId' => $bookId];
			$peerBooks[$peer][] = $bookId;
		}
		if ($connections === []) {
			return [];
		}

		/** @var array<string, array<int, Book>> $found */
		$found = [];
		foreach ($peerBooks as $peer => $folderIds) {
			$found[$peer] = $this->books->findByFolderIds($peer, $folderIds);
		}

		$result = [];
		foreach ($connections as $ownBookId => $byPeer) {
			$ratings = [];
			foreach ($byPeer as $peer => $candidates) {
				$book = $this->pick($candidates, $found[$peer] ?? []);
				if ($book === null) {
					continue; // they removed the book
				}
				$peer = (string)$peer;
				$ratings[] = [
					'userId' => $peer,
					'displayName' => $this->userManager->getDisplayName($peer) ?? $peer,
					'rating' => $book->getStatus() === Book::STATUS_READ ? $book->getRating() : null,
				];
			}
			if ($ratings !== []) {
				usort($ratings, fn (array $a, array $b) => strnatcasecmp($a['displayName'], $b['displayName']));
				$result[$ownBookId] = $ratings;
			}
		}
		return $result;
	}

	/**
	 * The other user's book, if the book was shared between the two more
	 * than once: the latest one they still have, rated ones first
	 *
	 * @param list<array{link: BookShare, peerFolderId: int}> $candidates
	 * @param array<int, Book> $books the other user's books by folder id
	 */
	private function pick(array $candidates, array $books): ?Book {
		usort($candidates, fn (array $a, array $b) => $b['link']->getCreatedAt() <=> $a['link']->getCreatedAt());
		$latest = null;
		foreach ($candidates as $candidate) {
			$book = $books[$candidate['peerFolderId']] ?? null;
			if ($book === null) {
				continue;
			}
			if ($book->getStatus() === Book::STATUS_READ && $book->getRating() !== null) {
				return $book;
			}
			$latest ??= $book;
		}
		return $latest;
	}
}
