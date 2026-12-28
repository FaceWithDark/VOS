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
final class Version20260712010015 extends AbstractMigration
{
	/** Schema. */
	private string $schema = 'vos_catalog';

	/** Reverts the migration. */
	public function down(Schema $schema): void
	{
		$this->addSql(sql: <<<SQL
			DROP TABLE IF EXISTS {$this->schema}.users CASCADE;
			SQL);
	}

	/** Describes the migration. */
	public function getDescription(): string
	{
		return 'Create the users table for users that do not belong to any registered tournaments.';
	}

	/** Applies the migration. */
	public function up(Schema $schema): void
	{
		$this->addSql(sql: <<<SQL
			CREATE TABLE IF NOT EXISTS {$this->schema}.users (
				id INTEGER NOT NULL,
				role_id INTEGER NOT NULL,
				name TEXT NOT NULL,
				avatar TEXT NOT NULL,
				rank SMALLINT NOT NULL,
				country_flag CHARACTER VARYING(2) NOT NULL,
				status BOOLEAN NOT NULL DEFAULT TRUE,
				create_on TIMESTAMP(0) WITH TIME ZONE NOT NULL DEFAULT NOW(),
				update_on TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
				CONSTRAINT PK_USER_ID PRIMARY KEY (id),
				CONSTRAINT UK_USER_NAME UNIQUE (name),
				CONSTRAINT UK_USER_RANK UNIQUE (rank)
			);
			SQL);
		$this->addSql(sql: <<<SQL
			CREATE INDEX FKI_USER_ROLE_ID ON {$this->schema}.users (role_id)
			SQL);
		$this->addSql(sql: <<<SQL
			COMMENT ON TABLE {$this->schema}.users IS 'storing info about osu!taiko users that ARE NOT belong to any registered tournaments under VOS org.'
			SQL);
		$this->addSql(sql: <<<SQL
			ALTER TABLE IF EXISTS {$this->schema}.users
				ADD CONSTRAINT FK_USER_ROLE_ID FOREIGN KEY (role_id)
				REFERENCES {$this->schema}.roles (id)
				MATCH FULL
				ON UPDATE CASCADE
				ON DELETE RESTRICT
				NOT DEFERRABLE
			SQL);
	}
}
