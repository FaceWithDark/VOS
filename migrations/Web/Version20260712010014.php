<?php

declare(strict_types=1);

namespace DoctrineMigrations\Web;

// @mago-format-ignore-start


/// --- Main namespaces --- ///
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;


/// --- Type hint namespaces --- ///


/// --- Internal namespaces --- ///


// @mago-format-ignore-end
final class Version20260712010014 extends AbstractMigration
{
	/** Schema. */
	private string $schema = 'vos_catalog';

	/** Reverts the migration. */
	public function down(Schema $schema): void
	{
		$this->addSql(sql: <<<SQL
			DROP TABLE IF EXISTS {$this->schema}.roles CASCADE;
			SQL);
	}

	/** Describes the migration. */
	public function getDescription(): string
	{
		return 'Create the roles table for roles that are not tied to any registered tournaments.';
	}

	/** Applies the migration. */
	public function up(Schema $schema): void
	{
		$this->addSql(sql: <<<SQL
			CREATE TABLE IF NOT EXISTS {$this->schema}.roles (
				id INTEGER NOT NULL GENERATED ALWAYS AS IDENTITY,
				name TEXT NOT NULL DEFAULT 'User',
				description TEXT DEFAULT NULL,
				status BOOLEAN NOT NULL DEFAULT TRUE,
				create_on TIMESTAMP(0) WITH TIME ZONE NOT NULL DEFAULT NOW(),
				update_on TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
				CONSTRAINT PK_ROLE_ID PRIMARY KEY (id),
				CONSTRAINT UK_ROLE_NAME UNIQUE (name)
			);
			SQL);
		$this->addSql(sql: <<<SQL
			COMMENT ON TABLE {$this->schema}.roles IS 'storing roles definition that ARE NOT belong to any registered tournaments under VOS org.'
			SQL);
	}
}
