<?php

declare(strict_types=1);

namespace DoctrineMigrations\Catalog;

// @mago-format-ignore-start


/// --- Main namespaces --- ///
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;


/// --- Type hint namespaces --- ///
use function array_keys;
use function str_replace;


/// --- Internal namespaces --- ///


// @mago-format-ignore-end
final class Version20260712010020 extends AbstractMigration
{
	/** Parent catalog tournament descriptions keyed by schema and tourney name. */
	private array $tournaments = [
		'vot_catalog' => [
			'VOT1'   => 'Vietnamese Osu!taiko Tournament 1',
			'VOT2'   => 'Vietnamese Osu!taiko Tournament 2',
			'VOT3'   => 'Vietnamese Osu!taiko Tournament 3',
			'VOT4'   => 'Vietnamese Osu!taiko Tournament 4',
			'VOT5'   => 'Vietnamese Osu!taiko Tournament 5',
			'VOT5.5' => 'Vietnamese Osu!taiko Tournament 5.5',
			'VOT6'   => 'Vietnamese Osu!taiko Tournament 6',
		],
		'vtc_catalog' => [
			'VTC1' => "Vietnam's Taiko Colosseum 1",
			'VTC2' => "Vietnam's Taiko Colosseum 2",
			'VTC3' => "Vietnam's Taiko Colosseum 3",
		],
	];

	/** Reverts the migration. */
	public function down(Schema $schema): void
	{
		foreach ($this->tournaments as $tournamentSchema => $tournaments) {
			foreach (array_keys(array: $tournaments) as $name) {
				$this->addSql(
					sql: <<<SQL
							DELETE FROM {$tournamentSchema}.tournaments
							WHERE name = '{$name}'
						SQL,
				);
			}
		}
	}

	/** Describes the migration. */
	public function getDescription(): string
	{
		return 'Insert the existing VOT and VTC tournaments into their parent catalogs.';
	}

	/** Applies the migration. */
	public function up(Schema $schema): void
	{
		foreach ($this->tournaments as $tournamentSchema => $tournaments) {
			foreach ($tournaments as $name => $description) {
				$escapedDescription = str_replace(
					search: "'",
					replace: "''",
					subject: $description,
				);
				$this->addSql(
					sql: <<<SQL
							INSERT INTO {$tournamentSchema}.tournaments (name, description)
							VALUES ('{$name}', '{$escapedDescription}')
							ON CONFLICT (name) DO NOTHING
						SQL,
				);
			}
		}
	}
}
