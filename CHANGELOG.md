# Changelog

All notable changes to this app are documented in this file.

## Unreleased

### Sharing books

- Share a book with other users: "Share" in the menu of the sidebar. The EPUB file is shared read-only, as a normal Nextcloud share, so it also shows up in the Files app. Your notes, highlights and reading status stay private, only the rating is shown to each other. The dialog lists who you shared the book with, and whether they accepted it yet, and lets you stop sharing it
- A book shared with you goes into your library, not on a shelf, with the title, authors, cover and the other details of the owner's book, written to its `metadata.opf` and cover image. When the owner stops sharing it, the book stays in your library, without the EPUB file. If you have the book already without EPUB file, e.g. as paper book, the EPUB file is added to it. The sidebar says who shared the book with you
- If you have to accept shares, the book arrives when you accept it. If your library is in a shared folder, Nextcloud doesn't allow the shared EPUB file in there, and it stays where Nextcloud put it in your files
- Deleting a book someone shared with you removes the EPUB file from your files, the owner keeps it
- You get a notification when the owner stops sharing a book with you, or deletes it: from then on the EPUB file is gone, the book stays in your library. Restoring the book from the trash bin shares it again, without another notification. You are also notified when a book shared with you could not be added to your library
- "Shared with you" and "Shared by you" in the navigation list the shared books by person. The books show a share symbol on their cover, and the sidebar of a book you shared says who you shared it with; click it to change the shares
- You and the people you shared a book with see each other's rating in the sidebar of the book (click the arrow next to "Your rating"), also after you stopped sharing it, as long as both have the book. If you shared a book with several people, they see only your rating, not each other's. The rating is shown once the book is read. The rating dialog and the sidebar say who can see your rating

### Changes

- On low screens, e.g. laptops, the sidebar shows a small cover next to the title, so there is room for the details below. Click the cover to make it large, click it again to make it small; on large screens it starts large

### Fixes

- Moving a book with an EPUB file someone shared with you to another shelf said "Book not found", although the book was moved
- An EPUB file someone shared with you in the Files app and that you put into a book folder of your library was given the id of the owner's book folder. Your cover was not shown then, and the book could get mixed up with the owner's copy, e.g. its cover and tags

## 1.1.0 – 2026-12-29

### Formats and links

- A book can be owned in several formats: as paper book, ebook and audiobook, at least one of them. Choose them in the sidebar, and when adding a book. A book with EPUB file is always an ebook, adding the EPUB file to a paper book keeps the paper book. "Add EPUB file" is shown below the formats of an ebook without file, instead of in the menu of the sidebar
- Add audiobooks, e.g. the ones you listen to on Spotify or Audible, with "Add audiobook" in the menu to add books
- Links: save where you listen to an audiobook, e.g. on Spotify or Audible. The sidebar shows "Listen on Spotify", which opens the book in the service, or its app on your phone
- The cover shows the formats of a book, unless it is only an ebook. With books in more than one format, the navigation lists the formats to show the books of one format
- Formats and links are saved in the `metadata.opf` of the book, like its other details

### Duplicates

- Adding a book which is in the library already, with the same ISBN or the same title and author, shows a warning in the dialog: "Add to this book" adds the chosen formats and the link to the book in the library, adding it anyway is still possible
- Uploading an EPUB file of a book which is in the library already asks what to do: add the file to the book if it has none yet, e.g. to a paper book, add it as another book, or skip it

### Reading history

- The app now keeps a history of your reading: when you add, start, finish, rate and delete books, write notes and add highlights. It is kept when a book is deleted or read again, for a review of your reading year later. The books already in your library are added to it with their finish dates and ratings
- "I read it earlier": when you mark a book as read, you can say you read it before instead of today, e.g. for the books you add when starting with the app. Such books keep no finish date and don't show up under "Recently finished" on the dashboard
- The finish date in the sidebar is now shown as text, with a menu to change it: finished today, choose a date, or read earlier

### Dashboard

- Dashboard widgets: "Up next" shows the next books on your list, "Recently finished" the books you finished last and what to add next: a rating, notes or highlights. A book opens in the app with its details

### Search

- Nextcloud search: find books by title or author, authors, shelves and tags in the search at the top of every page, also with the "Books" type filter. A result opens the book, the author, the shelf or the tag in the app

### Files app

- "Show in Books" in the menu of the files and folders of the library in the Files app opens the book they belong to, or the shelf

### E-readers

- Send the EPUB of a book by email to your Kindle, PocketBook or any other e-reader with an email address. Add the e-readers in the library settings, and choose for each whether the books are sent from one of your accounts in the Mail app (e.g. the address of your e-reader account, which is approved already) or from the sender address of Nextcloud, which you approve on the e-reader

### Highlights

- Highlight sync: import the highlights and notes made on a PocketBook e-reader or in the PocketBook app from the PocketBook cloud into the `highlights.md` of a book. Connect the account in the library settings, then sync a book from its menu or its "Highlights" tab. The book is found by its file, ISBN or title, or chosen from a list; each sync appends only new highlights, below a heading with the date. The page of each highlight is shown below it, e.g. "Page 56". After deleting or emptying `highlights.md`, the next sync imports all highlights again
- Other apps can add highlight services for other e-readers with `IHighlightProvider` and `RegisterHighlightProvidersEvent`, see [Writing a highlight service](docs/highlight-providers.md)

### Fixes

- A book you add now shows up at the start of "Recently added". Before, the row stayed at the book which was first before, which hid the new one
- Covers without image no longer break the words of the title in the middle, and the badges on the cover no longer hide its title

## 1.0.0 – 2026-12-26

First release. Requires Nextcloud 32 or newer and PHP 8.2 or newer.

### Library

- Library overview with the books you are reading, your "Up next" list, the books you added recently and your shelves
- Shelves are folders in the library folder, every book has its own folder, so notes and other files can be kept next to it. Renaming a book folder or moving it to another shelf keeps its reading status, rating and tags
- Tags, using the Nextcloud system tags
- Authors index from A to Z and a page for each author
- Filter every list by title or author and sort it by title, author, date added, date finished or rating; every list remembers its sort order
- EPUB files which are not in a book folder yet are shown and moved into one when you ask for it

### Books

- Title, authors, ISBN, language, publisher, description and cover are read from EPUB 2 and EPUB 3 files
- Paper books: add the books you own or borrowed with their details and a cover, and add the EPUB file later if you get the ebook
- Edit title, authors, ISBN, publisher, publication date, language, description and cover of every book. The changes are saved in a `metadata.opf` next to the book, the format Calibre uses; an existing file keeps everything the app doesn't show
- Online search for the details and the cover of a book in Open Library, the German National Library and, with an API key, Google Books. Off by default, admins turn it on in the administration settings, section "Books", which can be delegated to other groups

### Reading

- Reading status (unread, reading, read, didn't finish) with the date you finished a book
- An "Up next" list you can reorder by drag and drop
- Star rating for the books you have read, asked for when you finish a book
- Notes (`README.md`) and highlights (`highlights.md`, e.g. exported from your reading app) next to the book, shown formatted and edited with the editor of the Text app, in the sidebar or in a larger window

### Languages

- English and German, in the informal (du) and the formal (Sie) variant
