<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Book library

Your ebooks, paper books and audiobooks, organized right inside Nextcloud.

Book library turns a folder in your Nextcloud into a book shelf: it shows your books with their covers, lets you sort them onto shelves, tag them, keep notes and track what you are reading. It handles EPUB files as well as the paper books you own or borrow and your audiobooks. Your books stay ordinary files in your Nextcloud, so they sync to your devices, can be shared like any other file and are still there if you ever stop using the app.

![The library overview with the books you are reading, your "Up next" list and the recently added books, among them a book you own as paper book and audiobook](screenshots/1-library.png)

## Features

- **Library overview**: the books you are reading, your "Up next" list, the books you added recently and all your shelves at a glance
- **Shelves**: sort your books onto shelves like "Classics" or "Science Fiction". Each shelf is a folder in your library
- **Paper books**: add the books you read on paper, with title, authors, ISBN, publisher, year, language, description and a cover photo. If you get the ebook later, add the EPUB file to the book and keep its status, rating and notes
- **No duplicates**: when you add a book you already have, e.g. the EPUB file of a paper book, the app notices it and offers to add the file or format to the book in your library
- **Formats and links**: a book can be a paper book, an ebook and an audiobook at the same time. Add audiobooks you listen to on Spotify, Audible or elsewhere, and save the link: "Listen on Spotify" opens the book in the service, or its app on your phone
- **Online search**: find the details and the cover of a book by title, author or ISBN in [Open Library](https://openlibrary.org), the catalog of the [German National Library](https://www.dnb.de) and, with an API key, [Google Books](https://books.google.com). Off until an admin turns it on, see below
- **Metadata from the book**: title, authors, ISBN, language, publisher, year, description and cover are read from the EPUB file (EPUB 2 and EPUB 3). You can correct them; your changes are saved next to the book and win over the EPUB file
- **Tags**: tag your books with the regular Nextcloud tags, so they show up in the Files app as well
- **Authors**: an A–Z index of all authors, sorted by last name, and a page for each author
- **Reading status**: mark books as unread, reading, read or didn't finish. Read books remember when you finished them. For books you read before you started with the app, choose "I read it earlier" instead of a date
- **Up next**: line up the books you want to read next and change the order by drag and drop
- **Ratings**: give the books you have read one to five stars. When you finish a book, the app asks how you liked it
- **Notes**: write notes about a book. They are shown formatted and edited with the editor of Nextcloud's Text app, in the sidebar or in a larger window. They are saved as a `README.md` next to the book, so you can also edit them in the Files app or the Text app
- **Highlights**: keep the passages you highlighted while reading, for example exported from your reading app as Markdown. They are saved as `highlights.md` next to the book and shown formatted in their own tab, edited like the notes
- **Highlight sync**: import the highlights and notes you made on a PocketBook e-reader or in the PocketBook app from the PocketBook cloud into the highlights of a book. Each sync adds only the new ones. Other apps can add more services, see below
- **Send to your e-reader**: send the EPUB of a book by email to your Kindle, PocketBook or any other e-reader with an email address, see below
- **Search and sort**: filter every list by title or author and sort it by title, author, date added, date finished or rating. Every list remembers its sort order
- **Nextcloud search**: find books by title or author, authors, shelves and tags in the search at the top of every Nextcloud page, or only those with the "Books" type filter, and open them in the app
- **Dashboard**: two widgets for the Nextcloud dashboard: "Up next" with the next books on your list, and "Recently finished", which also tells you what to add next: a rating, notes or highlights
- **Languages**: English and German, in the informal (du) and the formal (Sie) variant, following the language setting of each user
- **Drag and drop upload**: drop EPUB files onto the app to add them, directly onto the shelf you are looking at

| | |
|---|---|
| ![A book you own as paper book and audiobook, with "Listen on Spotify" in the sidebar](screenshots/2-paper-book.png) | ![The highlights of a book, shown formatted](screenshots/3-highlights.png) |
| ![Notes in the large editor of the Text app](screenshots/4-notes-editor.png) | ![Editing the details of a book, with the online search](screenshots/5-edit-details.png) |
| ![The books you have read, best rated first](screenshots/6-read-best-rated.png) | ![All authors from A to Z](screenshots/7-authors.png) |
| ![Rating a book after finishing it](screenshots/8-rate-the-book.png) | ![The "Up next" and "Recently finished" widgets on the Nextcloud dashboard](screenshots/9-dashboard.png) |

## How your books are stored

Your files are the source of truth. Everything lives in your library folder, `/books` by default. You can choose another folder in the library settings.

```
books/
├── Classics/                         ← a shelf
│   ├── Pride and Prejudice/          ← a book folder
│   │   ├── pride-and-prejudice.epub
│   │   ├── README.md                 ← your notes
│   │   └── highlights.md             ← your highlights
│   └── Der Process/                  ← a paper book
│       ├── metadata.opf              ← title, authors, ISBN, ...
│       └── cover.jpg
└── Alice's Adventures in Wonderland/ ← a book that is not on a shelf
    └── alice.epub
```

- A **shelf** is a folder directly inside the library folder. A **book** is a folder with an EPUB file or a `metadata.opf` file in it, so you can keep other files, like quotes or a reading guide, next to the book. A book without EPUB file is a paper book, unless you chose other formats for it.
- `metadata.opf` is the metadata format of EPUB, the same file Calibre writes next to the books in its library. For ebooks it holds the details you changed. It also holds the formats you chose for the book and the link to the audiobook, as `<meta name="book_library:formats" content="paper audio"/>` and `<meta name="book_library:link:audio" content="https://…"/>`. If it exists already, for example from Calibre, the app only changes the fields it shows and keeps everything else. A `cover.jpg`, `cover.png` or `cover.webp` in the book folder replaces the cover of the EPUB file.
- You can add books in the app, or put EPUB files into the library with the Files app or the desktop client. When the app finds EPUB files which are not in a book folder yet, it shows them and moves them into a folder of their own when you ask it to.
- Folders and files starting with a dot are ignored.
- In the Files app, "Show in Books" in the menu of a file or folder of the library opens its book or shelf in the app. A book's "Show in files" goes the other way.
- The metadata of the books is cached in the database. Your reading status, the "Up next" list and your ratings are only stored in the database.

## Online search

The search is off by default, because the catalogs see what is searched (titles, authors, ISBNs). They don't see who searches: the requests, and the downloads of the covers, come from the Nextcloud server. An admin turns the search on in the administration settings, section "Books", or with

```bash
occ config:app:set book_library online_lookup --value=1 --type=boolean
```

- **Open Library** is a free catalog of the Internet Archive with books from all over the world.
- **German National Library** (Deutsche Nationalbibliothek) catalogs all books published in German or in Germany, and translations from German.
- **Google Books** knows the most books, but needs an API key: requests without one share a daily quota which is used up most of the time. Create a key in the Google Cloud console with the "Books API" enabled and enter it in the same settings section.

The search respects the `has_internet_connection` system setting and the proxy of the instance. Results are cached for a day.

## Highlight sync

Connect your PocketBook cloud account in the library settings, section "Highlight sync", with the email address and password of the account. The password is only used to log in; the app keeps the access tokens it gets, encrypted. Then use "Sync highlights from PocketBook" in the menu of a book, or the sync button in its "Highlights" tab.

- The first time, the app looks for the book in your account by the EPUB file (its MD5 hash, name or size), the ISBN or the title and author. If that is not clear, you choose the book from a list. The choice is remembered.
- The highlights are sorted by their position in the book, and the page of each is written below it, e.g. "Page 56" or "Pages 56–57". Into an empty `highlights.md` they are written as they are; later syncs append only the highlights that are new, below a heading like "PocketBook sync 27.12.2026". Highlights whose text is already in the file, for example imported with another tool, are skipped. Each highlight is imported once, so a highlight you deleted from the file doesn't come back. If you delete or empty the whole `highlights.md`, the next sync starts over and imports all highlights again.
- The PocketBook cloud has no public API. The app uses the API of the PocketBook web reader, as found out by the [PocketBook Cloud Highlight Importer](https://github.com/lenalebt/obsidian-pocketbook-cloud-highlight-importer) for Obsidian. PocketBook can change it at any time, which would break the sync until the app is updated.
- The requests to the PocketBook cloud come from the Nextcloud server. They respect the `has_internet_connection` system setting and the proxy of the instance.

### Other e-readers

Other apps can add services for other e-readers: they implement the login and fetching of the highlights, the Book library does the rest. See [Writing a highlight service](docs/highlight-providers.md).

## Send to your e-reader

Some e-readers have their own email address: a book sent to it as attachment shows up on the device. Add your e-readers in the library settings, section "E-readers", with a name and their address, then use "Send to …" in the menu of a book.

- **Kindle**: the address ends with `@kindle.com`; you find it on Amazon under "Manage your content and devices" → "Preferences" → "Personal document settings". Amazon converts the EPUB.
- **PocketBook**: the address ends with `@pbsync.com`; you get it when you activate "Send-to-PocketBook" on the device.
- **Kobo and Tolino** have no such address.

E-readers only accept mails from approved senders. The address of your Kindle or PocketBook account is approved already. For each e-reader you choose who sends the books:

- **One of your accounts in the [Mail app](https://apps.nextcloud.com/apps/mail)**, if it is installed: the mail is sent from that account, through its mail server. Choose the account with the address of your e-reader account, and nothing else needs to be approved. The mail is kept in the account's sent folder, with the book.
- **Nextcloud**: the mail is sent with the mail settings of Nextcloud, from its sender address, which the settings show. **Add that address to the approved senders of your e-reader**, otherwise the mails are ignored. PocketBook asks you by mail to approve a new sender the first time. Your own email address, if you set one in your personal settings, is used as reply-to.

The mails can't be sent from your own address through the mail settings of Nextcloud: mail servers reject or filter mails from addresses they don't send for (SPF, DKIM, DMARC).

EPUB files larger than 50 MB can't be sent; your mail server may allow less. The app can only tell whether the mail was sent, not whether the e-reader accepted it.

## Requirements

- Nextcloud 32 or newer
- PHP 8.2 or newer with the `zip` extension
- Optional: the Text app (enabled by default) for editing notes and highlights. Without it they are edited as plain Markdown text

## Installation

Install the app from the [Nextcloud App Store](https://apps.nextcloud.com/apps/book_library): open Apps in Nextcloud, search for "Book library" and choose "Download and enable", or run `occ app:install book_library`. Nextcloud then shows updates like for every other app.

To install a release by hand instead, for example on a server without access to the App Store:

1. Download `book_library-<version>.tar.gz` from the [releases](https://github.com/schiessle/book_library/releases). Optionally check it with the `.sha256` file next to it: `sha256sum -c book_library-<version>.tar.gz.sha256`
2. Unpack it into the apps folder of your Nextcloud, usually `custom_apps`, and make it readable for the web server:

   ```bash
   tar -xzf book_library-<version>.tar.gz -C /var/www/html/custom_apps
   chown -R www-data:www-data /var/www/html/custom_apps/book_library
   ```

3. Enable it under Apps → Your apps, or with `occ app:enable book_library`

To update, replace the `book_library` folder with the one of the new release and run `occ upgrade`, or open Nextcloud in the browser, which asks to update.

## Development

### Frontend

The frontend uses Vue 3 and the `@nextcloud/vue` components.

```bash
npm ci
npm run build     # or: npm run watch
npm run lint      # ESLint
npm run stylelint
```

If Node is not installed on the host, run the commands in a container, for example:

```bash
docker run --rm --security-opt label=disable -u $(id -u):$(id -g) -e HOME=/tmp -v "$PWD":/app -w /app node:24-alpine npm run build
```

**Don't mount the folder with `:Z`.** On SELinux systems like Fedora, `:Z` relabels the app folder as private to the Node container, and the Nextcloud container can no longer read it: the app disappears and its page fails with an internal server error. `--security-opt label=disable` leaves the labels alone. If it happened anyway, restore the label of the parent folder with `chcon -R --reference=.. .`

### Backend

The PHP tools are installed with Composer, each in its own folder below `vendor-bin/`:

```bash
composer install
composer lint        # PHP syntax check
composer cs:check    # coding standard, fix with: composer cs:fix
composer psalm       # static analysis
composer openapi     # regenerate openapi.json after changing the API
composer test:unit   # PHPUnit, see below
```

The tests need a Nextcloud server: the app has to be in a folder next to the server's `apps` folder (for example `apps`, `custom_apps` or `dev_apps`) and the server's `tests/` folder has to be present. The integration tests use the database of that instance, but only touch rows of their own test users.

The tests deliberately extend PHPUnit's `TestCase` and not the server's `\Test\TestCase`. The server's base class deletes everything in the data directory after each test class. That is fine on a throwaway instance like the one in CI, but deletes all user files on a development instance.

### Releases

`make appstore` builds the frontend and packs everything the app needs at runtime into `build/artifacts/book_library-<version>.tar.gz`, the format of the Nextcloud app store, with a SHA-256 checksum. Building the same commit twice gives the same archive. CI builds this archive for every change, installs it into a fresh Nextcloud and enables it.

To publish a release:

1. Change the version in `appinfo/info.xml` and `package.json` (run `npm install --package-lock-only` to update the lock file)
2. Add a section for the version to `CHANGELOG.md`, like `## 1.1.0 – 2027-03-01`: it becomes the release notes
3. Commit, then tag and push: `git tag -s v1.1.0 -m "Book library 1.1.0" && git push origin v1.1.0`. The release workflow checks that the tag matches the version in `info.xml`, builds and tests the archive and publishes it as a GitHub release
4. Sign the archive and publish it in the [Nextcloud App Store](https://apps.nextcloud.com/developer/apps/releases/new):

   ```bash
   scripts/sign-release.sh 1.1.0
   ```

   The script downloads the archive from the GitHub release, checks it against its checksum and that it contains the version, signs it with the private key and checks the signature with the certificate. Paste the download link and the signature it prints into the upload form. The key and the certificate are expected in `~/.nextcloud/certificates/book_library.key` and `.crt`; other paths can be given as the second and third argument.

The private key stays on the machine of the release manager: the App Store only needs the signature of the archive. The files in the archive are not code signed (no `appinfo/signature.json`), which is only required for apps the App Store features. Once a release is code signed, all later releases must be signed as well.

Database changes after a release need a new migration in `lib/Migration/`; released migrations must not be changed.

### API

The app's frontend talks to an OCS API below `/ocs/v2.php/apps/book_library/api/v1/`. It is described in [`openapi.json`](openapi.json).

### Code layout

- `lib/Service/LibraryService.php`: scanning the library folder, indexing, books, shelves and notes
- `lib/Service/EpubParser.php`: metadata and cover extraction from EPUB 2 and EPUB 3 files and `metadata.opf` files
- `lib/Service/OpfWriter.php`: writes the edited metadata to `metadata.opf`, keeping what the app doesn't manage
- `lib/Service/CoverService.php`: scaled down covers in the app data folder
- `lib/Service/TagService.php`: wrapper around the system tags API
- `lib/Lookup/`: the online search: one class per catalog and `LookupService`, which combines them
- `lib/Highlights/`: the highlight sync: the interface for services, matching books, formatting and `HighlightSyncService`; `PocketBook/` is the PocketBook cloud
- `lib/Controller/ApiController.php`: the OCS API
- `lib/Listener/UserDeletedListener.php`: removes the data of deleted users
- `lib/Ereader/`: sending books to e-readers by email
- `src/`: the Vue frontend
- `docs/`: documentation for developers, e.g. [how to write a highlight service](docs/highlight-providers.md)
- `tests/`: PHPUnit tests

## License

AGPL-3.0-or-later, see [LICENSES](LICENSES/).
