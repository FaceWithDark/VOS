<?php

declare(strict_types=1);

namespace App\Service\Multitenancy;

// @mago-format-ignore-start


/// --- Main namespaces --- ///
use Doctrine\DBAL\Connection;
use LogicException;
use Throwable;


/// --- Type hint namespaces --- ///
use function is_string;
use function preg_match;
use function sprintf;
use function strtolower;
use function strtoupper;
use function trim;


/// --- Internal namespaces --- ///


// @mago-format-ignore-end
final readonly class TenantExternalRegistrar
{
	/** Initialises the instance. */
	public function __construct(
		private Connection $connection,
	) {}

	/** Registers the external tenant catalogs and returns the group catalog schema. */
	public function register(string $tenant, string $group, mixed $descriptionOption): string
	{
		if (preg_match(pattern: '/^[a-z][a-z0-9._]*$/i', subject: $tenant) !== 1) {
			throw new LogicException(
				message: sprintf(
					'Invalid tenant [%s].',
					$tenant,
				),
			);
		}

		$group = strtolower(trim($group));
		if (preg_match(pattern: '/^[a-z][a-z0-9_]*$/', subject: $group) !== 1) {
			throw new LogicException(
				message: sprintf(
					'Invalid group [%s].',
					$group,
				),
			);
		}

		$description = is_string($descriptionOption) && trim($descriptionOption) !== ''
			? trim($descriptionOption)
			: null;
		$groupCatalogSchema = sprintf(
			'%s_catalog',
			$group,
		);
		$registrationName = strtoupper($tenant);

		$existingMode = $this->connection->fetchOne(
			query: <<<SQL
				SELECT tenant_mode
				FROM vos_catalog.tournaments
				WHERE name = :name
				SQL,
			params: ['name' => $registrationName],
		);
		if (is_string($existingMode) && $existingMode !== 'external') {
			throw new LogicException(
				message: sprintf(
					'Tournament [%s] is already registered as [%s].',
					$registrationName,
					$existingMode,
				),
			);
		}

		$this->provisionCatalog(
			group: $group,
			groupCatalogSchema: $groupCatalogSchema,
			registrationName: $registrationName,
			description: $description,
		);

		return $groupCatalogSchema;
	}

	/** Creates the group catalog and registers the tenant rows. */
	private function provisionCatalog(
		string  $group,
		string  $groupCatalogSchema,
		string  $registrationName,
		?string $description,
	): void {
		$groupLiteral = $this->connection->quoteSingleIdentifier(identifier: $groupCatalogSchema);
		$commentValue = $this->connection->quote(
			value: sprintf(
				'storing %s parent tournaments series under VOS org.',
				strtoupper($group),
			),
		);

		$this->connection->beginTransaction();

		try {
			$this->connection->executeStatement(
				sql: sprintf('CREATE SCHEMA IF NOT EXISTS %s', $groupLiteral),
			);
			$this->connection->executeStatement(
				sql: <<<SQL
					CREATE TABLE IF NOT EXISTS {$groupLiteral}.tournaments (
						id INTEGER NOT NULL GENERATED ALWAYS AS IDENTITY,
						name TEXT NOT NULL,
						description TEXT DEFAULT NULL,
						status BOOLEAN NOT NULL DEFAULT TRUE,
						create_on TIMESTAMP(0) WITH TIME ZONE NOT NULL DEFAULT NOW(),
						update_on TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
						CONSTRAINT PK_TOURNAMENT_ID PRIMARY KEY (id),
						CONSTRAINT UK_TOURNAMENT_NAME UNIQUE (name)
					)
					SQL,
			);
			$this->connection->executeStatement(
				sql: sprintf(
					'COMMENT ON TABLE %s.tournaments IS %s',
					$groupLiteral,
					$commentValue,
				),
			);
			$this->connection->executeStatement(
				sql: <<<SQL
					INSERT INTO {$groupLiteral}.tournaments AS t (name, description)
					VALUES (:name, :description)
					ON CONFLICT (name) DO UPDATE
					SET description = COALESCE(EXCLUDED.description, t.description)
					SQL,
				params: [
					'name'        => $registrationName,
					'description' => $description,
				],
			);
			$this->connection->executeStatement(
				sql: <<<SQL
					INSERT INTO vos_catalog.tournaments AS t (name, description, tenant_mode, status)
					VALUES (:name, :description, 'external', TRUE)
					ON CONFLICT (name) DO UPDATE
					SET description = COALESCE(EXCLUDED.description, t.description)
					SQL,
				params: [
					'name'        => $registrationName,
					'description' => $description,
				],
			);
			$this->connection->commit();
		} catch (Throwable $exception) {
			$this->connection->rollBack();

			throw $exception;
		}
	}
}
