<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Books shared with other users: the owner's book and the book it became
 * in the recipient's library, see BookShare
 */
class Version1200Date20270101000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable('booklib_shares')) {
			return null;
		}
		$table = $schema->createTable('booklib_shares');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		// id of the Nextcloud share of the EPUB file
		$table->addColumn('share_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('owner_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		// file id of the owner's book folder
		$table->addColumn('owner_folder_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('recipient_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		// file id of the recipient's book folder, null if the book couldn't be put into their library
		$table->addColumn('recipient_folder_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
		$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['share_id'], 'booklib_shares_share');
		$table->addIndex(['recipient_id'], 'booklib_shares_recipient');
		$table->addIndex(['owner_id', 'owner_folder_id'], 'booklib_shares_owner');
		return $schema;
	}
}
