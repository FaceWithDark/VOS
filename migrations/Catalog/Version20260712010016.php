<?php

declare(strict_types=1);

namespace DoctrineMigrations\Catalog;

// @mago-format-ignore-start


/// --- Main namespaces --- ///
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;


/// --- Type hint namespaces --- ///


/// --- Internal namespaces --- ///


// @mago-format-ignore-end
final class Version20260712010016 extends AbstractMigration
{
	/** Schemas. */
	private array $schemas = [
		'vos_catalog' => 'VOS base domain schema.',
		'vot_catalog' => 'VOT parent catalog schema.',
		'vtc_catalog' => 'VTC parent catalog schema.',
	];

	/** Reverts the migration. */
	public function down(Schema $schema): void
	{
		$this->addSql(sql: <<<SQL
			DROP SCHEMA IF EXISTS vos_catalog CASCADE
			SQL);
		$this->addSql(sql: <<<SQL
			DROP SCHEMA IF EXISTS vot_catalog CASCADE
			SQL);
		$this->addSql(sql: <<<SQL
			DROP SCHEMA IF EXISTS vtc_catalog CASCADE
			SQL);
	}

	/** Describes the migration. */
	public function getDescription(): string
	{
		return 'Create parent catalog schemas for registered VOT and VTC tournaments.';
	}

	/** Applies the migration. */
	public function up(Schema $schema): void
	{
		foreach ($this->schemas as $tourneySchema => $tourneyComment) {
			$this->addSql(sql: <<<SQL
				CREATE SCHEMA IF NOT EXISTS {$tourneySchema}
				SQL);
			$this->addSql(sql: <<<SQL
				COMMENT ON SCHEMA {$tourneySchema} IS '{$tourneyComment}'
				SQL);
		}
	}
}
