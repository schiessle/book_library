<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Highlights;

/**
 * A service that keeps the highlights made on an e-reader or in a reading
 * app, e.g. the PocketBook cloud.
 *
 * A provider only talks to the service: it connects the user's account,
 * lists the books in it and fetches their highlights. The Book library does
 * the rest: it finds the book in the service that belongs to a book in the
 * library, sorts and formats the highlights, appends the new ones to the
 * book's highlights.md and remembers which ones it imported.
 *
 * Other apps register their provider with a listener for
 * RegisterHighlightProvidersEvent. Providers are created by the dependency
 * injection container, so they can ask for any service in the constructor.
 *
 * Errors the user should see are thrown as HighlightProviderException with
 * a translated message.
 *
 * @since 1.1.0
 */
interface IHighlightProvider {
	/**
	 * Unique id of the provider, lower case letters, digits, "-" and "_",
	 * e.g. "pocketbook". It is stored with the books linked to the service,
	 * so it must never change.
	 */
	public function getId(): string;

	/**
	 * Name of the service shown to the user, e.g. "PocketBook". It is also
	 * used in the heading above the highlights of a sync.
	 */
	public function getName(): string;

	/**
	 * The fields the user fills in to connect their account, shown in the
	 * settings of the Book library
	 *
	 * @return list<SettingField>
	 */
	public function getSettingFields(): array;

	/**
	 * Connect the user's account. Store what is needed to fetch the
	 * highlights later, e.g. an access token, but not the password if that
	 * can be avoided.
	 *
	 * @param array<string, string> $values the values of the setting fields, by key; required fields are not empty
	 * @throws HighlightProviderException if the account can't be connected, e.g. a wrong password
	 */
	public function connect(string $userId, array $values): void;

	/**
	 * Forget the user's account and everything stored for it
	 */
	public function disconnect(string $userId): void;

	/**
	 * The connected account, shown to the user, e.g. the email address
	 *
	 * @return ?string null if no account is connected
	 */
	public function getAccount(string $userId): ?string;

	/**
	 * All books in the user's account
	 *
	 * @return list<RemoteBook>
	 * @throws HighlightProviderException
	 */
	public function listBooks(string $userId): array;

	/**
	 * The highlights and notes of a book in the user's account. Bookmarks
	 * without text can be left out, the Book library skips them anyway.
	 *
	 * The highlights already imported can be left out as well, which saves
	 * time if the service needs a request for every highlight. Returning
	 * them is fine, they are not imported twice.
	 *
	 * @param string $bookId RemoteBook::$id of the book
	 * @param list<string> $importedIds Highlight::$id of the highlights already imported
	 * @return list<Highlight>
	 * @throws HighlightProviderException
	 */
	public function getHighlights(string $userId, string $bookId, array $importedIds = []): array;
}
