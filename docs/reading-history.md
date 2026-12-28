<!--
  - SPDX-FileCopyrightText: 2026 Bjoern Schiessle
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Reading history

The Book library records what happens to the books of a user in the table `booklib_history`, for a review of the year ("Wrapped") later. The index in `booklib_books` only knows the current state of a book: a book read again loses its old finish date, a deleted book disappears. The history keeps all of it.

Events are recorded by `HistoryService::record()` in the services which make the change, so every way to change a book is covered: the app, the API, the highlight sync. Recording never fails an action: if an event can't be stored, a warning is logged and the action goes on. The history of a user is deleted with the user.

## Two times

Every event has two times:

- `occurred_at`: when it happened. Mostly the time of the action, but for `finished` the finish date the user entered, and for `added` the upload time of the book's file.
- `recorded_at`: when the app learned about it.

The history only records facts. Deciding what counts for a review is up to the review.

## Books read earlier

A user who starts with the app adds the books they already own and marks the ones they read in the past as read. When a book is marked as read, the app asks for a rating, and offers "I read it earlier": the book is read, without finish date, and its `finished` event has `earlier: true`. A review leaves such books out. The sidebar shows "Read earlier" instead of the date, and its menu changes it back to a date.

Books marked as read before this existed, or by users who skipped the question, still have the day they were marked as finish date. A review can tell them apart from the books really read that day, for example:

- the first event of a user shows when they started using the app; books marked as read in the first weeks after it, without being marked as "reading" in the app before, were most likely read before
- many books marked as read on the same day were not all read that day
- `added` events whose `occurred_at` is long before their `recorded_at` are books which were in the library folder before the app indexed them

## Events

`folder_id` is the book id, the file id of the book folder. `data` is a JSON object, or null.

| Type | When | `data` |
|---|---|---|
| `added` | a book is found in the library for the first time | snapshot, `shelf` |
| `removed` | a book is deleted in the app (with `shelf`) or disappeared from the library folder | snapshot |
| `status` | the reading status changes to anything but read | `from`, `to` (`unread`, `reading`, `dnf`) |
| `finished` | a book is marked as read, or its finish date is changed | snapshot, `shelf`, `from` (the status before), `upNext: true` if it was on the "Up next" list, `earlier: true` for a book read earlier without date, `replaces` (the old finish date, null for none) if the book was read already and only the date was changed |
| `rated` | the rating changes | `rating` and `previous`, both null when there is none |
| `notes` | the notes are saved with content, at most once a day per book | – |
| `highlights` | the highlights are edited by hand, at most once a day per book | – |
| `highlights_synced` | new highlights were imported from a highlight service | `provider`, `count` |
| `sent` | the EPUB was sent to an e-reader | – |

The snapshot is what was known about the book at that time, so a review still knows it after it was deleted or changed: `title`, `authors` (list of names), `formats` (list of `paper`, `ebook` and `audio`) and, where known, `language` and `published`.

## Events from before the history

The migration which created the table filled it with what the index already knew: an `added` event for every book, a `finished` event for every read book with its finish date, a `rated` event for every rating, and a `status` event for books being read or not finished. These events have `"backfilled": true` in their data and the time of the migration as `recorded_at`.

## Adding events

Add a constant to `HistoryService`, record it where the change is made, after it was saved, and add it to the table above. Keep the data small, and add what a review will need, as it can't be looked up later.
