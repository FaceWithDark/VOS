<?php

declare(strict_types=1);

namespace DoctrineMigrations\Tourney\Vot;

// @mago-format-ignore-start


/// --- Main namespaces --- ///
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;


/// --- Type hint namespaces --- ///
use function array_keys;
use function sprintf;


/// --- Internal namespaces --- ///



// @mago-format-ignore-end
final class Version20260712010002 extends AbstractMigration
{
	/** Schemas. */
	private array $schemas = [
		'vot1_tenant'   => 'VOT1',
		'vot2_tenant'   => 'VOT2',
		'vot3_tenant'   => 'VOT3',
		'vot4_tenant'   => 'VOT4',
		'vot5_tenant'   => 'VOT5',
		'vot5_5_tenant' => 'VOT5.5',
		'vot6_tenant'   => 'VOT6',
	];

	/** Reverts the migration. */
	public function down(Schema $schema): void
	{
		foreach (array_keys(array: $this->schemas) as $tourneySchema) {
			$this->addSql(sql: <<<SQL
				DROP TABLE IF EXISTS {$tourneySchema}.roles CASCADE;
				SQL);
		}
	}

	/** Describes the migration. */
	public function getDescription(): string
	{
		return sprintf(
			'Create `roles` tables across all tenant schemas for registered %s tournaments.',
			'VOT',
		);
	}

	/** Applies the migration. */
	public function up(Schema $schema): void
	{
		foreach (array_keys(array: $this->schemas) as $tourneySchema) {
			$this->addSql(sql: <<<SQL
				CREATE TABLE IF NOT EXISTS {$tourneySchema}.roles (
					id INTEGER NOT NULL GENERATED ALWAYS AS IDENTITY,
					name TEXT NOT NULL DEFAULT 'Player',
					description TEXT DEFAULT NULL,
					status BOOLEAN NOT NULL DEFAULT TRUE,
					create_on TIMESTAMP(0) WITH TIME ZONE NOT NULL DEFAULT NOW(),
					update_on TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
					CONSTRAINT PK_ROLE_ID PRIMARY KEY (id),
					CONSTRAINT UK_ROLE_NAME UNIQUE (name)
				)
				SQL);
		}

		foreach (array_keys(array: $this->schemas) as $tourneySchema) {
			$this->addSql(sql: <<<SQL
				COMMENT ON TABLE {$tourneySchema}.roles IS 'storing roles definition that ARE belong to one or more registered tournaments under VOS org.'
				SQL);
		}
	}
}
