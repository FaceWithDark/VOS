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
final class Version20260712010006 extends AbstractMigration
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
				DROP TABLE IF EXISTS {$tourneySchema}.beatmaps CASCADE;
				SQL);
		}
	}

	/** Describes the migration. */
	public function getDescription(): string
	{
		return sprintf(
			'Create `beatmaps` tables across all tenant schemas for registered %s tournaments.',
			'VOT',
		);
	}

	/** Applies the migration. */
	public function up(Schema $schema): void
	{
		foreach (array_keys(array: $this->schemas) as $tourneySchema) {
			$this->addSql(sql: <<<SQL
				CREATE TABLE IF NOT EXISTS {$tourneySchema}.beatmaps (
					id INTEGER NOT NULL,
					mod_id INTEGER NOT NULL,
					round_id INTEGER NOT NULL,
					details JSONB NOT NULL,
					status BOOLEAN NOT NULL DEFAULT TRUE,
					create_on TIMESTAMP(0) WITH TIME ZONE NOT NULL DEFAULT NOW(),
					update_on TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
					CONSTRAINT PK_BEATMAP_ID PRIMARY KEY (id)
				)
				SQL);
			$this->addSql(sql: <<<SQL
				CREATE INDEX FKI_BEATMAP_MOD_ID ON {$tourneySchema}.beatmaps (mod_id)
				SQL);
			$this->addSql(sql: <<<SQL
				CREATE INDEX FKI_BEATMAP_ROUND_ID ON {$tourneySchema}.beatmaps (round_id)
				SQL);
		}

		foreach (array_keys(array: $this->schemas) as $tourneySchema) {
			$this->addSql(sql: <<<SQL
				COMMENT ON TABLE {$tourneySchema}.beatmaps IS 'storing beatmaps information used in a mappool within any registered tournaments under VOS org.'
				SQL);
			$this->addSql(sql: <<<SQL
				COMMENT ON COLUMN {$tourneySchema}.beatmaps.details IS 'Template beatmap data:
					```yaml
					name: string
					fa: string
					banner: string
					diff: string
					sr: float
					bpm: float
					length: string
					od: float
					hp: float
					mapper: string
					selector: string
					```'
				SQL);
			$this->addSql(sql: <<<SQL
				ALTER TABLE IF EXISTS {$tourneySchema}.beatmaps
					ADD CONSTRAINT FK_BEATMAP_MOD_ID FOREIGN KEY (mod_id)
					REFERENCES {$tourneySchema}.mods (id)
					MATCH FULL
					ON UPDATE CASCADE
					ON DELETE RESTRICT
					NOT DEFERRABLE
				SQL);
			$this->addSql(sql: <<<SQL
				ALTER TABLE IF EXISTS {$tourneySchema}.beatmaps
					ADD CONSTRAINT FK_BEATMAP_ROUND_ID FOREIGN KEY (round_id)
					REFERENCES {$tourneySchema}.rounds (id)
					MATCH FULL
					ON UPDATE CASCADE
					ON DELETE RESTRICT
					NOT DEFERRABLE
				SQL);
		}
	}
}
