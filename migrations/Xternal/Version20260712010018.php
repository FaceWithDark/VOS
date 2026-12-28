<?php

declare(strict_types=1);

namespace DoctrineMigrations\Xternal;

// @mago-format-ignore-start


/// --- Main namespaces --- ///
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;


/// --- Type hint namespaces --- ///
use function array_keys;


/// --- Internal namespaces --- ///


// @mago-format-ignore-end
final class Version20260712010018 extends AbstractMigration
{
	/** Schemas. */
	private array $schemas = [
		'vos_catalog'   => true,
		'vot_catalog'   => true,
		'vtc_catalog'   => true,
		'vot1_tenant'   => true,
		'vot2_tenant'   => true,
		'vot3_tenant'   => true,
		'vot4_tenant'   => true,
		'vot5_tenant'   => true,
		'vot5_5_tenant' => true,
		'vot6_tenant'   => true,
		'vtc1_tenant'   => true,
		'vtc2_tenant'   => true,
		'vtc3_tenant'   => true,
	];

	/** Reverts the migration. */
	public function down(Schema $schema): void
	{
		foreach (array_keys(array: $this->schemas) as $tourneySchema) {
			$this->addSql(sql: <<<SQL
				DROP TABLE IF EXISTS {$tourneySchema}.messenger_messages CASCADE;
				SQL);
		}
	}

	/** Describes the migration. */
	public function getDescription(): string
	{
		return 'Create messenger_messages tables across all catalog and tenant schemas.';
	}

	/** Applies the migration. */
	public function up(Schema $schema): void
	{
		foreach (array_keys(array: $this->schemas) as $tourneySchema) {
			$this->addSql(sql: <<<SQL
				CREATE TABLE IF NOT EXISTS {$tourneySchema}.messenger_messages (
					id BIGINT GENERATED ALWAYS AS IDENTITY NOT NULL,
					body TEXT NOT NULL,
					headers TEXT NOT NULL,
					queue_name CHARACTER VARYING(190) NOT NULL,
					created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
					available_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
					delivered_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
					CONSTRAINT PK_MESSENGER_MESSAGE_ID PRIMARY KEY (id)
				)
				SQL);
			$this->addSql(sql: <<<SQL
				CREATE INDEX IF NOT EXISTS IDX_MESSENGER_MESSAGE_ID
				ON {$tourneySchema}.messenger_messages (
					queue_name,
					available_at,
					delivered_at,
					id
				)
				SQL);
		}
	}
}
