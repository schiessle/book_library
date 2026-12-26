# Changelog

All notable changes to this app are documented in this file.

## 0.1.9 – unreleased

First version.

### Added

- Library overview with the books you are reading, your "Up next" list, recently added books and your shelves
- Shelves are folders in the library folder, every book has its own folder. Renaming a book folder, moving it to another shelf or replacing its EPUB keeps the reading status, rating and tags
- Title, authors, language, publisher, description and cover are read from EPUB 2 and EPUB 3 files
- Tags, using the Nextcloud system tags
- Authors index (A–Z) and a page per author
- Reading status (unread, reading, read, didn't finish), finish date and an "Up next" list you can reorder by drag and drop
- Star rating for read books, asked for when a book is marked as read
- Notes in a `README.md` next to the book
- EPUB files which are not in a book folder yet are moved into one when you ask for it
- Lists remember their sort order
- Paper books: a book folder with a `metadata.opf` instead of an EPUB file, added and edited in the app. The EPUB file can be added later
- German translation, informal (de) and formal (de_DE)
- Notes and highlights are shown formatted and edited with the editor of the Text app, in the sidebar or a larger window; a plain text field if the Text app is disabled
- Highlights: a `highlights.md` next to the book, e.g. exported from the reading app, shown formatted in its own tab. The tab appears once the file exists, "Add highlights" in the book's menu creates it
- Online search for the details and the cover of a book in Open Library, the German National Library and (with an API key) Google Books. Off by default, admins turn it on in the administration settings, section "Books", which can be delegated to other groups
- Edit title, authors, ISBN, publisher, publication date, language, description and cover of every book. The changes are saved in a `metadata.opf` next to the book, existing files (e.g. from Calibre) keep everything the app doesn't show
