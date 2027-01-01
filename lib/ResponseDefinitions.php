<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary;

/**
 * @psalm-type BookLibraryAuthor = array{
 *     name: string,
 *     sortName: ?string,
 * }
 *
 * @psalm-type BookLibraryTag = array{
 *     id: string,
 *     name: string,
 * }
 *
 * @psalm-type BookLibraryUsedTag = array{
 *     id: string,
 *     name: string,
 *     count: int,
 * }
 *
 * @psalm-type BookLibraryCandidate = array{
 *     source: string,
 *     title: string,
 *     authors: list<string>,
 *     isbn: ?string,
 *     publisher: ?string,
 *     published: ?string,
 *     language: ?string,
 *     description: ?string,
 *     cover: ?string,
 *     link: ?string,
 * }
 *
 * @psalm-type BookLibraryLookupSettings = array{
 *     enabled: bool,
 *     googleBooks: bool,
 *     sources: array<string, string>,
 * }
 *
 * @psalm-type BookLibraryHighlightField = array{
 *     key: string,
 *     label: string,
 *     type: string,
 *     required: bool,
 *     hint: ?string,
 * }
 *
 * @psalm-type BookLibraryHighlightProvider = array{
 *     id: string,
 *     name: string,
 *     account: ?string,
 *     fields: list<BookLibraryHighlightField>,
 * }
 *
 * @psalm-type BookLibraryRemoteBook = array{
 *     id: string,
 *     title: string,
 *     authors: list<string>,
 * }
 *
 * @psalm-type BookLibraryEreader = array{
 *     id: string,
 *     type: 'email',
 *     name: string,
 *     email: string,
 *     sender: string,
 * }
 *
 * @psalm-type BookLibraryEreaderSender = array{
 *     id: string,
 *     label: string,
 *     address: string,
 * }
 *
 * @psalm-type BookLibraryEreaderSettings = array{
 *     ereaders: list<BookLibraryEreader>,
 *     sender: string,
 *     senders: list<BookLibraryEreaderSender>,
 * }
 *
 * @psalm-type BookLibraryShelf = array{
 *     name: string,
 *     count: int,
 * }
 *
 * @psalm-type BookLibraryLink = array{
 *     format: 'audio',
 *     url: string,
 * }
 *
 * @psalm-type BookLibraryUser = array{
 *     userId: string,
 *     displayName: string,
 * }
 *
 * @psalm-type BookLibraryBookShare = array{
 *     id: string,
 *     userId: string,
 *     displayName: string,
 *     accepted: bool,
 * }
 *
 * A user connected with the user by a shared book, see SharedRatings.
 * The rating is null if they didn't rate the book, or are not done
 * reading it.
 *
 * @psalm-type BookLibrarySharedRating = array{
 *     userId: string,
 *     displayName: string,
 *     rating: ?int,
 * }
 *
 * @psalm-type BookLibraryBook = array{
 *     id: int,
 *     formats: list<'paper'|'ebook'|'audio'>,
 *     links: list<BookLibraryLink>,
 *     fileId: ?int,
 *     fileName: ?string,
 *     folderName: string,
 *     path: string,
 *     size: int|float|null,
 *     shelf: ?string,
 *     title: string,
 *     author: ?string,
 *     authors: list<BookLibraryAuthor>,
 *     isbn: ?string,
 *     language: ?string,
 *     publisher: ?string,
 *     published: ?string,
 *     description: ?string,
 *     hasCover: bool,
 *     coverVersion: int,
 *     addedAt: int,
 *     indexed: bool,
 *     status: 'unread'|'reading'|'read'|'dnf',
 *     finishedAt: ?int,
 *     upNext: ?int,
 *     rating: ?int,
 *     hasHighlights: bool,
 *     tags: list<BookLibraryTag>,
 *     sharedBy: ?BookLibraryUser,
 *     sharedWith: list<BookLibraryBookShare>,
 *     sharedRatings: list<BookLibrarySharedRating>,
 * }
 *
 * @psalm-type BookLibraryLooseFile = array{
 *     name: string,
 *     path: string,
 * }
 *
 * @psalm-type BookLibraryLibrary = array{
 *     libraryPath: string,
 *     books: list<BookLibraryBook>,
 *     shelves: list<BookLibraryShelf>,
 *     tags: list<BookLibraryUsedTag>,
 *     availableTags: list<BookLibraryTag>,
 *     pending: int,
 *     removed: int,
 *     looseFiles: list<BookLibraryLooseFile>,
 * }
 *
 * @psalm-type BookLibraryHighlightSync = array{
 *     status: 'synced'|'choose',
 *     added: int,
 *     total: int,
 *     remoteTitle: ?string,
 *     candidates: list<BookLibraryRemoteBook>,
 *     book: ?BookLibraryBook,
 * }
 *
 * @psalm-type BookLibraryDuplicate = array{
 *     message: string,
 *     book: BookLibraryBook,
 * }
 *
 * @psalm-type BookLibraryError = array{
 *     message: string,
 * }
 */
class ResponseDefinitions {
}
