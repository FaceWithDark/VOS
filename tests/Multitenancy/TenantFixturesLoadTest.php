<?php

declare(strict_types=1);

namespace App\Tests\Multitenancy;

// @mago-format-ignore-start


/// --- Main namespaces --- ///
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\KernelInterface;


/// --- Type hint namespaces --- ///
use function ctype_digit;
use function is_int;
use function is_string;


/// --- Internal namespaces --- ///


// @mago-format-ignore-end
/**
 * NOTE:
 *
 * Covers the tenant fixtures load command against the real test database:
 * external group catalog creation, tenant registration, idempotency, validation,
 * and doctrine schema filtering.
 */
#[CoversNothing]
final class TenantFixturesLoadTest extends KernelTestCase
{
	/**
	 * Covers: onboarding creates the group catalog, registers the tenant, and stays idempotent.
	 * @mago-expect lint:literal-named-argument
	 */
	#[Test]
	public function loadsExternalTenantIntoGroupCatalogAndVosCatalog(): void
	{
		$kernel     = self::bootKernel();
		$connection = $this->getConnection();
		$this->cleanup(connection: $connection);

		try {
			$tester = $this->runLoadCommand(
				kernel: $kernel,
				input: [
					'--mode'        => 'external',
					'--tenant'      => 'IGTS25',
					'--group'       => 'igts',
					'--description' => 'IGTS 25 Invitational',
				],
			);
			self::assertSame(Command::SUCCESS, $tester->getStatusCode());
			self::assertStringContainsString('IGTS25', $tester->getDisplay());
			self::assertStringContainsString('igts_catalog', $tester->getDisplay());

			self::assertSame(1, $this->fetchInt(
				$connection,
				"SELECT 1 FROM information_schema.schemata WHERE schema_name = 'igts_catalog'",
			));
			self::assertSame(1, $this->fetchInt(
				$connection,
				'SELECT COUNT(*) FROM igts_catalog.tournaments WHERE name = :name',
				['name' => 'IGTS25'],
			));
			self::assertSame(1, $this->fetchInt(
				$connection,
				'SELECT COUNT(*) FROM vos_catalog.tournaments WHERE name = :name',
				['name' => 'IGTS25'],
			));
			self::assertSame('IGTS 25 Invitational', $this->fetchString(
				$connection,
				'SELECT description FROM igts_catalog.tournaments WHERE name = :name',
				['name' => 'IGTS25'],
			));
			self::assertSame('IGTS 25 Invitational', $this->fetchString(
				$connection,
				'SELECT description FROM vos_catalog.tournaments WHERE name = :name',
				['name' => 'IGTS25'],
			));
			self::assertSame('external', $this->fetchString(
				$connection,
				'SELECT tenant_mode FROM vos_catalog.tournaments WHERE name = :name',
				['name' => 'IGTS25'],
			));
			self::assertSame('true', $this->fetchString(
				$connection,
				'SELECT status::text FROM vos_catalog.tournaments WHERE name = :name',
				['name' => 'IGTS25'],
			));

			$this->assertGroupCatalogSchema(connection: $connection);

			$tester = $this->runLoadCommand(
				kernel: $kernel,
				input: [
					'--mode'   => 'external',
					'--tenant' => 'igts25',
					'--group'  => 'igts',
				],
			);
			self::assertSame(Command::SUCCESS, $tester->getStatusCode());
			self::assertSame(1, $this->fetchInt(
				$connection,
				'SELECT COUNT(*) FROM igts_catalog.tournaments WHERE name = :name',
				['name' => 'IGTS25'],
			));
			self::assertSame(1, $this->fetchInt(
				$connection,
				'SELECT COUNT(*) FROM vos_catalog.tournaments WHERE name = :name',
				['name' => 'IGTS25'],
			));
			self::assertSame('IGTS 25 Invitational', $this->fetchString(
				$connection,
				'SELECT description FROM igts_catalog.tournaments WHERE name = :name',
				['name' => 'IGTS25'],
			));
			self::assertSame('IGTS 25 Invitational', $this->fetchString(
				$connection,
				'SELECT description FROM vos_catalog.tournaments WHERE name = :name',
				['name' => 'IGTS25'],
			));

			$tester = $this->runLoadCommand(
				kernel: $kernel,
				input: [
					'--mode'        => 'external',
					'--tenant'      => 'IGTS25',
					'--group'       => 'igts',
					'--description' => 'IGTS 25 Updated',
				],
			);
			self::assertSame(Command::SUCCESS, $tester->getStatusCode());
			self::assertSame(1, $this->fetchInt(
				$connection,
				'SELECT COUNT(*) FROM igts_catalog.tournaments WHERE name = :name',
				['name' => 'IGTS25'],
			));
			self::assertSame('IGTS 25 Updated', $this->fetchString(
				$connection,
				'SELECT description FROM igts_catalog.tournaments WHERE name = :name',
				['name' => 'IGTS25'],
			));
			self::assertSame('IGTS 25 Updated', $this->fetchString(
				$connection,
				'SELECT description FROM vos_catalog.tournaments WHERE name = :name',
				['name' => 'IGTS25'],
			));

			$tester = $this->runLoadCommand(
				kernel: $kernel,
				input: [
					'--mode'   => 'external',
					'--tenant' => 'IGTS26',
					'--group'  => 'igts',
				],
			);
			self::assertSame(Command::SUCCESS, $tester->getStatusCode());
			self::assertSame(2, $this->fetchInt($connection, 'SELECT COUNT(*) FROM igts_catalog.tournaments'));
			self::assertSame(1, $this->fetchInt(
				$connection,
				'SELECT COUNT(*) FROM vos_catalog.tournaments WHERE name = :name',
				['name' => 'IGTS26'],
			));
			self::assertNull($connection->fetchOne(
				query: 'SELECT description FROM igts_catalog.tournaments WHERE name = :name',
				params: ['name' => 'IGTS26'],
			));
			self::assertNull($connection->fetchOne(
				query: 'SELECT description FROM vos_catalog.tournaments WHERE name = :name',
				params: ['name' => 'IGTS26'],
			));

			$this->assertSchemaFilterExcludesDynamicSchemas(connection: $connection);
		} finally {
			$this->cleanup(connection: $connection);
		}
	}

	/**
	 * Covers: invalid inputs and internal-name conflicts are rejected without side effects.
	 * @mago-expect lint:literal-named-argument
	 */
	#[Test]
	public function rejectsInvalidInputAndInternalConflicts(): void
	{
		$kernel     = self::bootKernel();
		$connection = $this->getConnection();

		try {
			$tester = $this->runLoadCommand(
				kernel: $kernel,
				input: [
					'--mode'   => 'external',
					'--tenant' => '123IGTS',
					'--group'  => 'igts',
				],
			);

			self::assertSame(Command::FAILURE, $tester->getStatusCode());
			self::assertStringContainsString('Invalid tenant', $tester->getDisplay());

			$tester = $this->runLoadCommand(
				kernel: $kernel,
				input: [
					'--mode'   => 'external',
					'--tenant' => 'IGTS-25',
					'--group'  => 'igts',
				],
			);

			self::assertSame(Command::FAILURE, $tester->getStatusCode());
			self::assertStringContainsString('Invalid tenant', $tester->getDisplay());

			$tester = $this->runLoadCommand(
				kernel: $kernel,
				input: [
					'--mode'   => 'external',
					'--tenant' => 'IGTS99',
					'--group'  => 'Bad-Group',
				],
			);

			self::assertSame(Command::FAILURE, $tester->getStatusCode());
			self::assertStringContainsString('Invalid group', $tester->getDisplay());

			$tester = $this->runLoadCommand(
				kernel: $kernel,
				input: [
					'--mode'   => 'external',
					'--tenant' => 'VOT6',
					'--group'  => 'vot',
				],
			);

			self::assertSame(Command::FAILURE, $tester->getStatusCode());
			self::assertStringContainsString('already registered', $tester->getDisplay());
			self::assertSame('internal', $this->fetchString(
				$connection,
				'SELECT tenant_mode FROM vos_catalog.tournaments WHERE name = :name',
				['name' => 'VOT6'],
			));
			self::assertFalse($this->schemaExists(connection: $connection, schema: 'igts_catalog'));

			$tester = $this->runLoadCommand(
				kernel: $kernel,
				input: ['--mode' => 'external'],
			);

			self::assertSame(Command::FAILURE, $tester->getStatusCode());
			self::assertStringContainsString('--tenant option is required', $tester->getDisplay());

			$tester = $this->runLoadCommand(
				kernel: $kernel,
				input: [
					'--mode'   => 'invalid',
					'--tenant' => 'IGTS25',
					'--group'  => 'igts',
				],
			);

			self::assertSame(Command::FAILURE, $tester->getStatusCode());
			self::assertStringContainsString('Invalid tenant mode', $tester->getDisplay());

			$tester = $this->runLoadCommand(
				kernel: $kernel,
				input: [
					'--mode'   => 'external',
					'--tenant' => 'IGTS25',
				],
			);

			self::assertSame(Command::FAILURE, $tester->getStatusCode());
			self::assertStringContainsString('--group option is required', $tester->getDisplay());

			$tester = $this->runLoadCommand(
				kernel: $kernel,
				input: [
					'--tenant' => 'IGTS25',
					'--group'  => 'igts',
				],
			);

			self::assertSame(Command::FAILURE, $tester->getStatusCode());
			self::assertStringContainsString('Invalid tenant mode', $tester->getDisplay());
		} finally {
			$this->cleanup(connection: $connection);
		}
	}

	/**
	 * Asserts the group catalog table shape.
	 * @mago-expect lint:literal-named-argument
	 */
	private function assertGroupCatalogSchema(Connection $connection): void
	{
		$columns = $connection->fetchFirstColumn(
			query: <<<SQL
				SELECT column_name
				FROM information_schema.columns
				WHERE table_schema = 'igts_catalog' AND table_name = 'tournaments'
				ORDER BY ordinal_position
				SQL,
		);
		self::assertSame(['id', 'name', 'description', 'status', 'create_on', 'update_on'], $columns);

		$constraints = $connection->fetchFirstColumn(
			query: <<<SQL
				SELECT con.conname
				FROM pg_constraint con
				JOIN pg_class c ON c.oid = con.conrelid
				JOIN pg_namespace n ON n.oid = c.relnamespace
				WHERE n.nspname = 'igts_catalog' AND c.relname = 'tournaments'
				SQL,
		);
		self::assertContains('pk_tournament_id', $constraints);
		self::assertContains('uk_tournament_name', $constraints);
	}

	/**
	 * Asserts Doctrine's filtered schema keeps only vos_catalog assets.
	 * @mago-expect lint:literal-named-argument
	 */
	private function assertSchemaFilterExcludesDynamicSchemas(Connection $connection): void
	{
		$tableNames = $connection->createSchemaManager()->listTableNames();
		self::assertContains('vos_catalog.tournaments', $tableNames);
		self::assertContains('vos_catalog.roles', $tableNames);
		self::assertNotContains('igts_catalog.tournaments', $tableNames);
		self::assertNotContains('vot6_tenant.roles', $tableNames);
	}

	/** Removes test registrations and the test group catalog schema. */
	private function cleanup(Connection $connection): void
	{
		$connection->executeStatement(
			sql: <<<SQL
				DELETE FROM vos_catalog.tournaments
				WHERE LOWER(name) IN ('igts25', 'igts26', 'igts99')
				SQL,
		);
		$connection->executeStatement(
			sql: <<<SQL
				DROP SCHEMA IF EXISTS igts_catalog CASCADE
				SQL,
		);
	}

	/**
	 * Fetches an integer query value.
	 * @param array<non-decimal-int-string, mixed> $params
	 */
	private function fetchInt(Connection $connection, string $query, array $params = []): int
	{
		$value = $connection->fetchOne(query: $query, params: $params);
		if (is_int($value)) {
			return $value;
		}
		if (is_string($value) && ctype_digit($value)) {
			return (int) $value;
		}

		throw new RuntimeException(message: 'Expected an integer database value.');
	}

	/**
	 * Fetches a string query value.
	 * @param array<non-decimal-int-string, mixed> $params
	 */
	private function fetchString(Connection $connection, string $query, array $params = []): string
	{
		$value = $connection->fetchOne(query: $query, params: $params);
		if (!is_string($value)) {
			throw new RuntimeException(message: 'Expected a string database value.');
		}

		return $value;
	}

	/** Fetches the default DBAL connection. */
	private function getConnection(): Connection
	{
		$manager = self::getContainer()->get(id: EntityManagerInterface::class);
		self::assertInstanceOf(EntityManagerInterface::class, $manager);
		$connection = $manager->getConnection();
		self::assertInstanceOf(Connection::class, $connection);

		return $connection;
	}

	/**
	 * Runs the tenant fixtures load command.
	 * @param array<string, string> $input
	 */
	private function runLoadCommand(KernelInterface $kernel, array $input): CommandTester
	{
		$application = new Application(kernel: $kernel);
		$tester      = new CommandTester(command: $application->find(name: 'tenant:fixtures:load'));
		$tester->execute(input: $input);

		return $tester;
	}

	/** Checks whether a schema exists. */
	private function schemaExists(Connection $connection, string $schema): bool
	{
		return $connection->fetchOne(
			query: 'SELECT 1 FROM information_schema.schemata WHERE schema_name = :schema',
			params: ['schema' => $schema],
		) !== false;
	}
}
