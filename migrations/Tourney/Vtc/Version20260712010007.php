<?php

declare(strict_types=1);

namespace DoctrineMigrations\Tourney\Vtc;

// @mago-format-ignore-start


/// --- Main namespaces --- ///
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;


/// --- Type hint namespaces --- ///
use function array_keys;
use function sprintf;


/// --- Internal namespaces --- ///



// @mago-format-ignore-end
final class Version20260712010007 extends AbstractMigration
{
	/** Schemas. */
	private array $schemas = [
		'vtc1_tenant' => 'VTC1',
		'vtc2_tenant' => 'VTC2',
		'vtc3_tenant' => 'VTC3',
	];

	/** Reverts the migration. */
	public function down(Schema $schema): void
	{
		foreach (array_keys(array: $this->schemas) as $tourneySchema) {
			$this->addSql(sql: <<<SQL
				DROP SCHEMA IF EXISTS {$tourneySchema} CASCADE
				SQL);
		}
	}

	/** Describes the migration. */
	public function getDescription(): string
	{
		return sprintf(
			'Create tenant schemas for registered %s tournaments.',
			'VTC',
		);
	}

	/** Applies the migration. */
	public function up(Schema $schema): void
	{
		foreach ($this->schemas as $tourneySchema => $tourneyLabel) {
			$this->addSql(sql: <<<SQL
				CREATE SCHEMA IF NOT EXISTS {$tourneySchema}
				SQL);
			$this->addSql(sql: <<<SQL
				COMMENT ON SCHEMA {$tourneySchema} IS '{$tourneyLabel} tenant schema for registered VTC tournaments.'
				SQL);
		}
	}
}
