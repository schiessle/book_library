<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Index of the books found in the users' library folders. A book is
 * identified by the file id of its folder, which stays the same when the
 * folder is renamed or moved to another shelf. The files are the source of
 * truth for the metadata, this table caches it. The reading status, the
 * "Up next" list and the rating are only stored here.
 */
class Version1000Date20261224000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('booklib_books')) {
			return null;
		}

		$table = $schema->createTable('booklib_books');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		// file id of the book's folder
		$table->addColumn('folder_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		// file id of the EPUB in the folder, null for paper books
		$table->addColumn('file_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
		$table->addColumn('title', Types::STRING, ['notnull' => false, 'length' => 512]);
		// display string, e.g. "Terry Pratchett, Neil Gaiman"
		$table->addColumn('author', Types::STRING, ['notnull' => false, 'length' => 512]);
		// JSON list of {name, sortName}
		$table->addColumn('authors', Types::TEXT, ['notnull' => false]);
		$table->addColumn('isbn', Types::STRING, ['notnull' => false, 'length' => 13]);
		$table->addColumn('language', Types::STRING, ['notnull' => false, 'length' => 32]);
		$table->addColumn('publisher', Types::STRING, ['notnull' => false, 'length' => 512]);
		$table->addColumn('published', Types::STRING, ['notnull' => false, 'length' => 64]);
		$table->addColumn('description', Types::TEXT, ['notnull' => false]);
		$table->addColumn('has_cover', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
		// fingerprint of the files the metadata was read from
		$table->addColumn('source_version', Types::STRING, ['notnull' => true, 'length' => 32, 'default' => '']);
		$table->addColumn('added_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
		$table->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'unread']);
		$table->addColumn('finished_at', Types::BIGINT, ['notnull' => false]);
		// position in the "Up next" list, null if the book is not in it
		$table->addColumn('up_next', Types::INTEGER, ['notnull' => false]);
		// 1 to 5 stars, null if not rated
		$table->addColumn('rating', Types::SMALLINT, ['notnull' => false]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['user_id', 'folder_id'], 'booklib_user_folder');
		// to find out whether any user still has a book, see CoverService
		$table->addIndex(['folder_id'], 'booklib_folder');
		return $schema;
	}
}
