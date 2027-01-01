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
 * When the owner deleted a shared book: the recipient is told right away,
 * not again when the share ends with the emptied trash bin
 */
class Version1200Date20270102000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$table = $schema->getTable('booklib_shares');
		if ($table->hasColumn('deleted_at')) {
			return null;
		}
		$table->addColumn('deleted_at', Types::BIGINT, ['notnull' => false]);
		return $schema;
	}
}
