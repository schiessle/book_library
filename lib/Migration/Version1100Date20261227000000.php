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
 * Links between the books in the library and the books in highlight
 * services like the PocketBook cloud, with the highlights already imported
 */
class Version1100Date20261227000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('booklib_hl_links')) {
			return null;
		}

		$table = $schema->createTable('booklib_hl_links');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		// file id of the book's folder
		$table->addColumn('folder_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('provider', Types::STRING, ['notnull' => true, 'length' => 32]);
		$table->addColumn('remote_id', Types::STRING, ['notnull' => true, 'length' => 255]);
		$table->addColumn('remote_title', Types::STRING, ['notnull' => false, 'length' => 512]);
		// JSON list of the ids of the imported highlights
		$table->addColumn('imported', Types::TEXT, ['notnull' => false]);
		$table->addColumn('synced_at', Types::BIGINT, ['notnull' => false]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['user_id', 'folder_id', 'provider'], 'booklib_hl_link');
		return $schema;
	}
}
