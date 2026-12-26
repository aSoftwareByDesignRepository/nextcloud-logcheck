<?php

declare(strict_types=1);

namespace OCA\LogCheck\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Durable outbound-mail abuse control.
 *
 * lck_mail_events reserves one exact recipient-visible alert edge before
 * SMTP work, so retries cannot fan out duplicate mail. lck_mail_budget stores
 * hourly/daily counters per actor, recipient, and workflow entity. Counter
 * rows are incremented with SQL-level atomic updates; overflow is fail-closed
 * for email only.
 */
class Version1304Date20261225000000 extends SimpleMigrationStep
{
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper
	{
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('lck_mail_events')) {
			$table = $schema->createTable('lck_mail_events');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
			$table->addColumn('event_hash', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('kind', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('actor_user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('recipient_hash', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('entity_type', Types::STRING, ['notnull' => true, 'length' => 32, 'default' => '-']);
			$table->addColumn('entity_id', Types::BIGINT, ['notnull' => false, 'length' => 20, 'default' => null]);
			$table->addColumn('created_at', Types::DATETIME, ['notnull' => true]);
			$table->setPrimaryKey(['id'], 'lck_me_pk');
			$table->addUniqueIndex(['event_hash'], 'lck_me_hash_uq');
			$table->addIndex(['actor_user_id', 'created_at'], 'lck_me_actor_idx');
		}

		if (!$schema->hasTable('lck_mail_budget')) {
			$table = $schema->createTable('lck_mail_budget');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
			$table->addColumn('scope_hash', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('actor_user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('recipient_hash', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('window_kind', Types::STRING, ['notnull' => true, 'length' => 16]);
			$table->addColumn('window_key', Types::STRING, ['notnull' => true, 'length' => 16]);
			$table->addColumn('send_count', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('entity_type', Types::STRING, ['notnull' => true, 'length' => 32, 'default' => '-']);
			$table->addColumn('entity_id', Types::BIGINT, ['notnull' => false, 'length' => 20, 'default' => null]);
			$table->addColumn('updated_at', Types::DATETIME, ['notnull' => true]);
			$table->setPrimaryKey(['id'], 'lck_mb_pk');
			$table->addUniqueIndex(['scope_hash'], 'lck_mb_scope_uq');
			$table->addIndex(['actor_user_id', 'window_kind'], 'lck_mb_actor_idx');
		}

		return $schema;
	}
}
