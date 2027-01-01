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
 * A shared book stays connected to the owner's book when the share ends,
 * so both still see each other's rating
 */
class Version1200Date20270103000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$table = $schema->getTable('booklib_shares');
		if ($table->hasColumn('ended_at')) {
			return null;
		}
		$table->addColumn('ended_at', Types::BIGINT, ['notnull' => false]);
		return $schema;
	}
}
