<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\EbookLibrary;

/**
 * @psalm-type EbookLibraryAuthor = array{
 *     name: string,
 *     sortName: ?string,
 * }
 *
 * @psalm-type EbookLibraryTag = array{
 *     id: string,
 *     name: string,
 * }
 *
 * @psalm-type EbookLibraryUsedTag = array{
 *     id: string,
 *     name: string,
 *     count: int,
 * }
 *
 * @psalm-type EbookLibraryShelf = array{
 *     name: string,
 *     count: int,
 * }
 *
 * @psalm-type EbookLibraryBook = array{
 *     id: int,
 *     folderId: int,
 *     fileName: string,
 *     folderName: string,
 *     path: string,
 *     size: int|float,
 *     shelf: ?string,
 *     title: string,
 *     author: ?string,
 *     authors: list<EbookLibraryAuthor>,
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
 *     tags: list<EbookLibraryTag>,
 * }
 *
 * @psalm-type EbookLibraryLooseFile = array{
 *     name: string,
 *     path: string,
 * }
 *
 * @psalm-type EbookLibraryLibrary = array{
 *     libraryPath: string,
 *     books: list<EbookLibraryBook>,
 *     shelves: list<EbookLibraryShelf>,
 *     tags: list<EbookLibraryUsedTag>,
 *     availableTags: list<EbookLibraryTag>,
 *     pending: int,
 *     removed: int,
 *     looseFiles: list<EbookLibraryLooseFile>,
 * }
 *
 * @psalm-type EbookLibraryError = array{
 *     message: string,
 * }
 */
class ResponseDefinitions {
}
