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
final class Version20260712010013 extends AbstractMigration
{
	/** Schema. */
	private string $schema = 'vos_catalog';

	/** Reverts the migration. */
	public function down(Schema $schema): void
	{
		$this->addSql(sql: <<<SQL
			DROP SCHEMA IF EXISTS {$this->schema} CASCADE
			SQL);
	}

	/** Describes the migration. */
	public function getDescription(): string
	{
		return 'Create the vos_catalog schema for web-related data.';
	}

	/** Applies the migration. */
	public function up(Schema $schema): void
	{
		$this->addSql(sql: <<<SQL
			CREATE SCHEMA IF NOT EXISTS {$this->schema}
			SQL);
		$this->addSql(sql: <<<SQL
			COMMENT ON SCHEMA {$this->schema} IS 'VOS base domain schema.'
			SQL);
	}
}
