<?php

declare(strict_types=1);

namespace DoctrineMigrations\Catalog;

// @mago-format-ignore-start


/// --- Main namespaces --- ///
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;


/// --- Type hint namespaces --- ///
use function array_keys;


/// --- Internal namespaces --- ///


// @mago-format-ignore-end
final class Version20260712010017 extends AbstractMigration
{
	/** Schema. */
	private string $schema = 'vos_catalog';

	/** Parent schemas. */
	private array $parentSchemas = [
		'vot_catalog' => 'VOT',
		'vtc_catalog' => 'VTC',
	];

	/** Reverts the migration. */
	public function down(Schema $schema): void
	{
		$this->addSql(sql: <<<SQL
			DROP TABLE IF EXISTS {$this->schema}.tournaments CASCADE;
			SQL);
		foreach (array_keys(array: $this->parentSchemas) as $parentSchema) {
			$this->addSql(sql: <<<SQL
				DROP TABLE IF EXISTS {$parentSchema}.tournaments CASCADE;
				SQL);
		}
	}

	/** Describes the migration. */
	public function getDescription(): string
	{
		return 'Create the tournaments catalog tables for VOS, VOT and VTC.';
	}

	/** Applies the migration. */
	public function up(Schema $schema): void
	{
		$this->addSql(sql: <<<SQL
			CREATE TABLE IF NOT EXISTS {$this->schema}.tournaments (
				id INTEGER NOT NULL GENERATED ALWAYS AS IDENTITY,
				name TEXT NOT NULL,
				description TEXT DEFAULT NULL,
				tenant_mode CHARACTER VARYING(20) NOT NULL DEFAULT 'internal',
				status BOOLEAN NOT NULL DEFAULT TRUE,
				create_on TIMESTAMP(0) WITH TIME ZONE NOT NULL DEFAULT NOW(),
				update_on TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
				CONSTRAINT PK_TOURNAMENT_ID PRIMARY KEY (id),
				CONSTRAINT UK_TOURNAMENT_NAME UNIQUE (name),
				CONSTRAINT CK_TOURNAMENT_TENANT_MODE CHECK (tenant_mode IN ('internal', 'external'))
			);
			SQL);
		$this->addSql(sql: <<<SQL
			COMMENT ON TABLE {$this->schema}.tournaments IS 'storing any registered tournaments under VOS org.'
			SQL);
		foreach ($this->parentSchemas as $parentSchema => $label) {
			$this->addSql(sql: <<<SQL
				CREATE TABLE IF NOT EXISTS {$parentSchema}.tournaments (
					id INTEGER NOT NULL GENERATED ALWAYS AS IDENTITY,
					name TEXT NOT NULL,
					description TEXT DEFAULT NULL,
					status BOOLEAN NOT NULL DEFAULT TRUE,
					create_on TIMESTAMP(0) WITH TIME ZONE NOT NULL DEFAULT NOW(),
					update_on TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
					CONSTRAINT PK_TOURNAMENT_ID PRIMARY KEY (id),
					CONSTRAINT UK_TOURNAMENT_NAME UNIQUE (name)
				);
				SQL);
			$this->addSql(sql: <<<SQL
				COMMENT ON TABLE {$parentSchema}.tournaments IS 'storing {$label} parent series tournaments under VOS org.'
				SQL);
		}
	}
}
