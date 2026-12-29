<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Writing a highlight service

The Book library can import the highlights and notes a user made on an e-reader into the `highlights.md` of a book. It comes with a service for the PocketBook cloud. Other apps can add services for other e-readers and reading apps, such as Kobo, Kindle, KOReader, Readwise or a Calibre server.

A service only talks to the e-reader's cloud or server. It connects the user's account, lists the books in it and fetches their highlights. Everything else is done by the Book library:

- the settings form where the user connects the account, built from the fields the service describes
- the "Sync highlights from …" actions in the book menu and the Highlights tab
- finding the book in the account that belongs to a book in the library, or letting the user choose it, and remembering the choice
- sorting the highlights by their position in the book and writing them as Markdown
- appending them to `highlights.md`: into an empty file as they are, otherwise below a heading with the name of the service and the date
- remembering which highlights were imported, so every sync adds only new ones, and skipping passages that are already in the file
- notifications while the sync runs, error messages and rate limiting

This guide explains how to write such a service in your own Nextcloud app.

## Contents

- [How a sync works](#how-a-sync-works)
- [A minimal service](#a-minimal-service)
- [The interface](#the-interface)
- [Value objects](#value-objects)
- [Registering the service](#registering-the-service)
- [Storing the login](#storing-the-login)
- [Errors](#errors)
- [Finding the book](#finding-the-book)
- [How highlights are written](#how-highlights-are-written)
- [Performance and limits](#performance-and-limits)
- [Testing](#testing)
- [Compatibility](#compatibility)

## How a sync works

1. The user connects their account in the Book library settings, section "Highlight sync". The Book library shows a form with the fields of your service and calls `connect()` with the values.
2. The user chooses "Sync highlights from *Your service*" for a book.
3. The first time, the Book library calls `listBooks()` and looks for the book (see [Finding the book](#finding-the-book)). If it is not clear which book it is, the user chooses it from the list. The choice is stored.
4. The Book library calls `getHighlights()` with the id of the book in your service and the ids of the highlights imported before.
5. It skips the highlights that were imported before or whose text is already in `highlights.md`, sorts the others and appends them to the file.

If the user deletes or empties `highlights.md`, the next sync starts over and imports all highlights again. If the user disconnects the account, `disconnect()` is called and the stored books and imported highlights of your service are forgotten.

## A minimal service

A complete app with a service that returns fixed highlights. It is a good starting point, and useful to try the Book library's side without a real account.

`appinfo/info.xml`:

```xml
<?xml version="1.0"?>
<info>
	<id>myreader_highlights</id>
	<name>MyReader highlights</name>
	<summary>Import highlights from MyReader into the Book library</summary>
	<description>Adds MyReader as highlight service to the Book library</description>
	<version>1.0.0</version>
	<licence>agpl</licence>
	<author>Your Name</author>
	<namespace>MyReaderHighlights</namespace>
	<category>tools</category>
	<dependencies>
		<nextcloud min-version="32" max-version="35"/>
	</dependencies>
</info>
```

`lib/AppInfo/Application.php`:

```php
<?php

declare(strict_types=1);

namespace OCA\MyReaderHighlights\AppInfo;

use OCA\BookLibrary\Highlights\RegisterHighlightProvidersEvent;
use OCA\MyReaderHighlights\Listener\RegisterProviderListener;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

class Application extends App implements IBootstrap {
	public function __construct() {
		parent::__construct('myreader_highlights');
	}

	public function register(IRegistrationContext $context): void {
		$context->registerEventListener(RegisterHighlightProvidersEvent::class, RegisterProviderListener::class);
	}

	public function boot(IBootContext $context): void {
	}
}
```

`lib/Listener/RegisterProviderListener.php`:

```php
<?php

declare(strict_types=1);

namespace OCA\MyReaderHighlights\Listener;

use OCA\BookLibrary\Highlights\RegisterHighlightProvidersEvent;
use OCA\MyReaderHighlights\MyReaderProvider;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * @template-implements IEventListener<RegisterHighlightProvidersEvent>
 */
class RegisterProviderListener implements IEventListener {
	public function handle(Event $event): void {
		if ($event instanceof RegisterHighlightProvidersEvent) {
			$event->register(MyReaderProvider::class);
		}
	}
}
```

`lib/MyReaderProvider.php`:

```php
<?php

declare(strict_types=1);

namespace OCA\MyReaderHighlights;

use OCA\BookLibrary\Highlights\Highlight;
use OCA\BookLibrary\Highlights\HighlightProviderException;
use OCA\BookLibrary\Highlights\IHighlightProvider;
use OCA\BookLibrary\Highlights\RemoteBook;
use OCA\BookLibrary\Highlights\SettingField;
use OCP\Config\IUserConfig;
use OCP\IL10N;

class MyReaderProvider implements IHighlightProvider {
	private const APP_ID = 'myreader_highlights';

	public function __construct(
		private IUserConfig $userConfig,
		private IL10N $l10n,
	) {
	}

	public function getId(): string {
		return 'myreader';
	}

	public function getName(): string {
		return 'MyReader';
	}

	public function getSettingFields(): array {
		return [
			new SettingField('token', $this->l10n->t('Access token'), SettingField::TYPE_PASSWORD, true,
				$this->l10n->t('Create one in the settings of your MyReader account')),
		];
	}

	public function connect(string $userId, array $values): void {
		// check the token with the service here and throw a
		// HighlightProviderException if it is refused
		$this->userConfig->setValueString($userId, self::APP_ID, 'token', $values['token'], flags: IUserConfig::FLAG_SENSITIVE);
		$this->userConfig->setValueString($userId, self::APP_ID, 'account', 'jane@example.com');
	}

	public function disconnect(string $userId): void {
		$this->userConfig->deleteUserConfig($userId, self::APP_ID, 'token');
		$this->userConfig->deleteUserConfig($userId, self::APP_ID, 'account');
	}

	public function getAccount(string $userId): ?string {
		$account = $this->userConfig->getValueString($userId, self::APP_ID, 'account');
		return $account === '' ? null : $account;
	}

	public function listBooks(string $userId): array {
		return [
			new RemoteBook('book-1', 'Emma', ['Jane Austen'], isbn: '9780141439587'),
		];
	}

	public function getHighlights(string $userId, string $bookId, array $importedIds = []): array {
		if ($bookId !== 'book-1') {
			throw new HighlightProviderException($this->l10n->t('The book was not found in MyReader'));
		}
		return [
			new Highlight('h-1', 'Emma Woodhouse, handsome, clever, and rich', 'The opening line', cfi: 'epubcfi(/6/4!/4/2/1:0)'),
		];
	}
}
```

Enable the app, open the Book library settings: the section "Highlight sync" shows "MyReader" with an "Access token" field.

## The interface

All classes of the API are in the namespace `OCA\BookLibrary\Highlights`. A service implements `IHighlightProvider`.

### `getId(): string`

Unique id of the service: 1 to 32 lower case letters, digits, `-` and `_`, for example `myreader`. It is stored with the books linked to your service, so **never change it**. A service with an invalid id, or an id another service uses, is ignored and logged.

### `getName(): string`

The name shown to the user, for example in "Sync highlights from MyReader", and in the heading above the highlights of a sync: "MyReader sync 27.12.2026". Usually the product name, not translated.

### `getSettingFields(): list<SettingField>`

The fields of the form to connect an account, in the order they are shown. See [`SettingField`](#settingfield). An empty list is allowed: the form then only has a "Connect" button, for example if your service needs no login because it reads from a server the admin configured.

### `connect(string $userId, array $values): void`

Called when the user submits the form. `$values` has a string for the key of every field. The Book library has already checked them:

- required fields are not empty
- values are at most 1024 characters
- values are trimmed, except passwords

Check the values with your service and store what you need for later requests (see [Storing the login](#storing-the-login)). Throw a `HighlightProviderException` with a translated message if the account can't be connected, for example because of a wrong password. The message is shown to the user.

### `disconnect(string $userId): void`

Forget the account: delete everything you stored for the user. If your service can revoke tokens, do it here. Don't throw if nothing was stored.

### `getAccount(string $userId): ?string`

`null` if the user has not connected an account. Otherwise a short text that tells the user which account is connected, shown as "Connected as …", for example the email address. The Book library calls it often (every page load, every sync), so don't make a request to your service here; return what you stored in `connect()`.

### `listBooks(string $userId): list<RemoteBook>`

All books in the user's account, with as much information as your service has: it is used to find the book (see [Finding the book](#finding-the-book)) and shown in the list the user chooses from. Only called for the first sync of a book, or when the user chooses another book.

### `getHighlights(string $userId, string $bookId, array $importedIds = []): list<Highlight>`

The highlights and notes of the book with the id `RemoteBook::$id`. `$importedIds` are the `Highlight::$id`s imported before:

- If your service needs a request for every highlight, skip those ids. That makes later syncs much faster.
- If you get all highlights with one request anyway, just return all of them; the Book library filters them.

The order doesn't matter, the Book library sorts them. Bookmarks without text can be left out; they are skipped anyway.

## Value objects

### `SettingField`

```php
new SettingField(
	key: 'email',                     // key in the $values of connect()
	label: $l10n->t('Email address'), // translated
	type: SettingField::TYPE_EMAIL,   // TYPE_TEXT, TYPE_EMAIL or TYPE_PASSWORD
	required: true,
	hint: $l10n->t('The email address of your MyReader account'), // translated, optional
);
```

Password fields are cleared after the account is connected and never shown again.

### `RemoteBook`

```php
new RemoteBook(
	id: 'a3f9…',                 // id in your service, passed to getHighlights(), at most 255 characters
	title: 'Emma',
	authors: ['Jane Austen'],
	isbn: '9780141439587',       // optional, any format, it is normalized
	md5: '0011…eeff',            // optional, MD5 of the book file as hex string
	fileName: 'emma.epub',       // optional, name of the book file in your service
	size: 1234567,               // optional, size of the book file in bytes
);
```

The `id` must stay the same for the book, it is stored. Titles longer than 512 characters are cut.

### `Highlight`

```php
new Highlight(
	id: 'f81d…',                           // id in your service, must stay the same across syncs
	text: 'Emma Woodhouse, handsome, …',   // the highlighted passage, '' for a note without passage
	note: 'The opening line',              // optional, the user's note
	cfi: 'epubcfi(/6/4!/4/2/1:0)',         // optional, position in the book as EPUB CFI
	createdAt: 1798372800,                 // optional, Unix timestamp
	color: 'yellow',                       // optional, not shown yet
	page: 56,                              // optional, page of the passage
	endPage: 57,                           // optional, last page if the passage spans several pages
);
```

- The `id` is what makes "only new highlights" work. It **must be stable**: the same highlight has to get the same id on every sync. If your service has no ids, build one from what doesn't change, for example `md5($position . $text)`.
- Text and note are plain text. Don't escape Markdown, the Book library does that.
- `cfi` is used to sort. If any highlight of a sync has no CFI, all are sorted by `createdAt` instead. Prefixes before `epubcfi(`, such as `#` or `pbr:/external#`, are fine.
- `page` is shown below the passage, as "Page 56", or "Pages 56–57" with an `endPage`, in the language of the user. Give the page as the reading app shows it to the user.

### `HighlightProviderException`

An error the user should see; see [Errors](#errors).

## Registering the service

The Book library dispatches `RegisterHighlightProvidersEvent` when it needs the services. Register a listener for it in your `Application::register()`, and call `$event->register(YourProvider::class)` in the listener; see [A minimal service](#a-minimal-service).

- Your provider is created by Nextcloud's dependency injection when it is needed, so ask for any service in the constructor, like in a controller.
- Your app doesn't need the Book library to be installed. Without it the event is never dispatched, and your provider class is never loaded.
- If your provider can't be created, it is skipped and the error is logged; the other services keep working.

## Storing the login

Store tokens per user with `IUserConfig` in your app's namespace, with `IUserConfig::FLAG_SENSITIVE`: sensitive values are stored encrypted.

```php
$this->userConfig->setValueString($userId, 'myreader_highlights', 'refresh_token', $token, flags: IUserConfig::FLAG_SENSITIVE);
```

- **Don't store the user's password** if your service gives you a token for it. The PocketBook service only uses the password to log in and keeps the access and refresh tokens.
- Refresh expired tokens in your provider, before the requests that need them.
- If the service refuses the stored login for good, call `disconnect()` and throw a `HighlightProviderException` that asks the user to connect again. `getAccount()` then returns `null` and the settings show the form again.
- When a user is deleted, Nextcloud deletes their `IUserConfig` values; nothing else to do.

## Errors

- **`HighlightProviderException`**: its message is shown to the user as is, so translate it with your app's `IL10N` and say what the user can do, for example "MyReader is not available, please try again later". Log the technical details yourself.
- **Any other exception**: logged by the Book library; the user sees "Something went wrong". Use this only for bugs.

Use Nextcloud's HTTP client (`OCP\Http\Client\IClientService`) for requests. It uses the proxy of the instance, and refuses local addresses unless the admin allows them. Set a timeout, and respect the `has_internet_connection` system setting if your service is on the internet.

## Finding the book

For the first sync of a book, the Book library compares the book with every `RemoteBook` of `listBooks()`. Each match adds points:

| Same … | Points |
|---|---|
| MD5 of the EPUB file | certain |
| ISBN, without hyphens and spaces (an ISBN-10 doesn't match the ISBN-13 of the same book) | 50 |
| title, ignoring case, spaces and punctuation | 40 |
| one title contains the other | 20 |
| file name | 30 |
| file size | 30 |
| one of the authors | 10 |

A book with at least 50 points, and more than any other, is linked without asking. Otherwise the user chooses from all books, the most likely first. So provide the MD5, ISBN, file name and size if your service knows them. Then most books are found by themselves.

## How highlights are written

```markdown
> Emma Woodhouse, handsome, clever, and rich, with a comfortable home
> and happy disposition

**Note:** The opening line

> The real evils of Emma's situation were the power of having rather
> too much her own way
```

- Each passage is a quote; the note follows it, starting with the translated "Note:". A note without passage is only the note.
- Markdown characters in the text are escaped, so a passage starting with `#` doesn't become a heading.
- Control characters are removed; line breaks are kept, several empty lines become one.
- Later syncs add a heading: `## MyReader sync 27.12.2026`, with the date in the user's language.
- Highlights whose text (20 characters or more) is already in the file are skipped, ignoring case, spaces and punctuation. That avoids duplicates when the user imported highlights before, with another tool or by hand.

## Performance and limits

- A sync is one web request. Keep it fast enough for the PHP time limit: use `$importedIds` to skip highlights you have to fetch one by one.
- `listBooks()` is called for the first sync of every book. If your service needs many requests for it, cache the result for a few minutes with `ICacheFactory`.
- A user can start 30 syncs and 10 connection attempts in 5 minutes.

## Testing

- With a service like the one in [A minimal service](#a-minimal-service), you can try every path without a real account: a book with highlights, a book without highlights (return `[]`), a failing service (throw a `HighlightProviderException`), and an unclear match (return two books with the same title).
- Unit test your provider with a mocked `IClientService` or with a mocked client class of your own. The PocketBook service in this repository shows how: `lib/Highlights/PocketBook/` and `tests/Unit/Highlights/PocketBookProviderTest.php`.
- For static analysis (Psalm, PHPStan), add this repository's `lib/Highlights` to your stubs or autoloader, as the classes are only available when the Book library is installed.

## Compatibility

The API is available since Book library 1.1.0; every class and method is marked with `@since`. Changes that break existing services will only come with a new major version and are listed in the [changelog](../CHANGELOG.md). New optional parameters or value object properties can come with minor versions.

## See also

- [`lib/Highlights/IHighlightProvider.php`](../lib/Highlights/IHighlightProvider.php): the interface, with documentation
- [`lib/Highlights/PocketBook/`](../lib/Highlights/PocketBook/): the PocketBook cloud service, a complete example with login, token renewal and error handling
- [`lib/Highlights/HighlightSyncService.php`](../lib/Highlights/HighlightSyncService.php): the Book library's side of the sync
