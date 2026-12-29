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


/// --- Type hint namespaces --- ///
use function ctype_digit;
use function is_int;
use function is_string;
use function sprintf;


/// --- Internal namespaces --- ///
use App\Entity\Tourney\Role;


// @mago-format-ignore-end
/**
 * NOTE:
 *
 * Coverage for the multitenancy schema, catalog fixtures, and tenant seeding.
 *
 * @mago-expect lint:kan-defect
 */
#[CoversNothing]
class SchemaAdaptationTest extends KernelTestCase
{
	/** @var list<string> */
	private array $schemas = [
		'vos_catalog',
		'vot_catalog',
		'vtc_catalog',
		'vot1_tenant',
		'vot2_tenant',
		'vot3_tenant',
		'vot4_tenant',
		'vot5_tenant',
		'vot5_5_tenant',
		'vot6_tenant',
		'vtc1_tenant',
		'vtc2_tenant',
		'vtc3_tenant',
	];

	/** @var list<string> */
	private array $tenantSchemas = [
		'vot1_tenant',
		'vot2_tenant',
		'vot3_tenant',
		'vot4_tenant',
		'vot5_tenant',
		'vot5_5_tenant',
		'vot6_tenant',
		'vtc1_tenant',
		'vtc2_tenant',
		'vtc3_tenant',
	];

	/** Covers: fresh migrations produce the target schemas, tables, columns and constraints. */
	#[Test]
	public function freshDatabaseMatchesTargetSchema(): void
	{
		self::bootKernel();
		[$connection] = $this->getDoctrineServices();

		$actualSchemas = $connection->fetchFirstColumn(query: 'SELECT schema_name FROM information_schema.schemata');
		foreach ($this->schemas as $schema) {
			self::assertContains(
				$schema,
				$actualSchemas,
				sprintf(
					'Schema [%s] must exist.',
					$schema,
				),
			);
		}

		$this->assertTables($connection);
		$this->assertColumns($connection);
		$this->assertConstraints($connection);
	}

	/**
	 * Covers: global fixtures populate the catalog schemas.
	 * @mago-expect lint:literal-named-argument(3)
	 */
	#[Test]
	public function globalFixturesPopulateCatalogTables(): void
	{
		self::bootKernel();
		[$connection] = $this->getDoctrineServices();

		self::assertSame(
			10,
			$this->fetchInt(
				connection: $connection,
				query: <<<SQL
					SELECT COUNT(*)
					FROM vos_catalog.tournaments
					SQL,
			),
		);
		self::assertSame(
			2,
			$this->fetchInt(
				connection: $connection,
				query: <<<SQL
					SELECT COUNT(*)
					FROM vos_catalog.roles
					SQL,
			),
		);
		self::assertSame(
			10,
			$this->fetchInt(
				connection: $connection,
				query: <<<SQL
					SELECT COUNT(*)
					FROM vos_catalog.tournaments
					WHERE tenant_mode = 'internal' AND status = TRUE
					SQL,
			),
		);
	}

	/**
	 * Covers: parent catalogs mirror the vos_catalog tournament rows.
	 */
	#[Test]
	public function parentCatalogsMirrorVosTournaments(): void
	{
		self::bootKernel();
		[$connection] = $this->getDoctrineServices();

		$prefixes = [
			'vot_catalog' => 'VOT%',
			'vtc_catalog' => 'VTC%',
		];
		foreach ($prefixes as $schema => $prefix) {
			$expected = $connection->fetchAllAssociative(
				query: <<<SQL
					SELECT name, description, status::text AS status
					FROM vos_catalog.tournaments
					WHERE name LIKE :prefix
					ORDER BY name
					SQL,
				params: ['prefix' => $prefix],
			);
			$actual = $connection->fetchAllAssociative(
				query: <<<SQL
					SELECT name, description, status::text AS status
					FROM {$schema}.tournaments
					ORDER BY name
					SQL,
			);
			self::assertSame($expected, $actual);
		}
	}

	/**
	 * Covers: tenant fixture command loads roles and honours search_path.
	 * @mago-expect lint:literal-named-argument(5)
	 */
	#[Test]
	public function tenantFixtureCommandLoadsOnlySelectedTenant(): void
	{
		$kernel      = self::bootKernel();
		$application = new Application(kernel: $kernel);
		$tester      = new CommandTester(command: $application->find(name: 'tenant:fixtures:load'));

		$exitCode = $tester->execute(input: [
			'--mode'   => 'internal',
			'--tenant' => 'vot6',
			'--group'  => 'vot',
		]);

		self::assertSame(Command::SUCCESS, $exitCode);
		self::assertStringContainsString('vot6_tenant', $tester->getDisplay());

		[$connection, $manager] = $this->getDoctrineServices();

		self::assertSame(
			8,
			$this->fetchInt(
				connection: $connection,
				query: <<<SQL
					SELECT COUNT(*)
					FROM vot6_tenant.roles
					SQL,
			),
		);
		self::assertSame(
			'Player',
			$this->fetchString(
				connection: $connection,
				query: <<<SQL
					SELECT name
					FROM vot6_tenant.roles
					WHERE name = 'Player'
					SQL,
			),
		);
		self::assertSame(
			0,
			$this->fetchInt(
				connection: $connection,
				query: <<<SQL
					SELECT COUNT(*)
					FROM vot5_tenant.roles
					SQL,
			),
		);

		$connection->fetchOne(
			query: <<<SQL
				SELECT set_config('search_path', ?, false)
				SQL,
			params: ['vot6_tenant'],
		);

		try {
			$manager->clear();
			$role = $manager->getRepository(className: Role::class)->findOneBy(criteria: ['name' => 'Player']);

			self::assertInstanceOf(Role::class, $role);
			self::assertSame('Player', $role->getName());
			self::assertTrue($role->getStatus());
			self::assertNull($role->getUpdateOn());
		} finally {
			$connection->fetchOne(
				query: <<<SQL
					SELECT set_config('search_path', ?, false)
					SQL,
				params: ['public'],
			);
		}
	}

	/**
	 * Covers: tenant fixture command rejects an unknown tenant.
	 * @mago-expect lint:literal-named-argument(1)
	 */
	#[Test]
	public function tenantFixtureCommandRejectsUnknownTenant(): void
	{
		$kernel      = self::bootKernel();
		$application = new Application(kernel: $kernel);
		$tester      = new CommandTester(command: $application->find(name: 'tenant:fixtures:load'));

		$exitCode = $tester->execute(input: [
			'--mode'   => 'internal',
			'--tenant' => 'doesnotexist',
			'--group'  => 'vot',
		]);

		self::assertSame(Command::FAILURE, $exitCode);
		self::assertStringContainsString('doesnotexist_tenant', $tester->getDisplay());
	}

	/**
	 * @param array<array-key, array<array-key, array<array-key, array<array-key, mixed>>>> $columns
	 * @mago-expect lint:literal-named-argument(7)
	 */
	private function assertBeatmapColumns(
		array  $columns,
		string $schema,
	): void {
		$tableColumns = $columns[$schema]['beatmaps'];
		foreach (['id', 'mod_id', 'round_id', 'details', 'status', 'create_on', 'update_on'] as $name) {
			self::assertArrayHasKey(
				$name,
				$tableColumns,
				sprintf(
					'Column [%s.beatmaps.%s] must exist.',
					$schema,
					$name,
				),
			);
		}

		self::assertSame('NO', $tableColumns['id']['is_identity']);
		self::assertSame('jsonb', $tableColumns['details']['data_type']);
		self::assertSame('NO', $tableColumns['details']['is_nullable']);
		self::assertSame('boolean', $tableColumns['status']['data_type']);
		self::assertSame('true', $tableColumns['status']['column_default']);
		self::assertSame('now()', $tableColumns['create_on']['column_default']);
		self::assertSame('YES', $tableColumns['update_on']['is_nullable']);
	}

	/**
	 * Asserts every target table column matches the SQL schema.
	 *
	 * @mago-expect lint:literal-named-argument(12)
	 */
	private function assertColumns(Connection $connection): void
	{
		$rows = $connection->fetchAllAssociative(
			query: <<<SQL
				SELECT
					table_schema, table_name, column_name, 
					data_type, character_maximum_length, is_nullable,
					column_default, is_identity, identity_generation
				FROM information_schema.columns
				WHERE table_schema NOT IN ('pg_catalog', 'information_schema')
				SQL,
		);

		/** @var array<array-key, array<array-key, array<array-key, array<array-key, mixed>>>> $columns */
		$columns = [];
		foreach ($rows as $row) {
			$schema                            = $this->stringValue(value: $row['table_schema'] ?? null);
			$table                             = $this->stringValue(value: $row['table_name'] ?? null);
			$column                            = $this->stringValue(value: $row['column_name'] ?? null);
			$columns[$schema][$table][$column] = $row;
		}

		$this->assertCommonTableColumns($columns, 'vos_catalog', 'tournaments', ['tenant_mode']);
		$this->assertCommonTableColumns($columns, 'vot_catalog', 'tournaments', []);
		$this->assertCommonTableColumns($columns, 'vtc_catalog', 'tournaments', []);
		$this->assertRoleColumns($columns, 'vos_catalog', 'User');
		$this->assertUserColumns($columns, 'vos_catalog');

		foreach ($this->tenantSchemas as $schema) {
			$this->assertRoleColumns($columns, $schema, 'Player');
			$this->assertUserColumns($columns, $schema);
			$this->assertCommonTableColumns($columns, $schema, 'mods', []);
			$this->assertCommonTableColumns($columns, $schema, 'rounds', []);
			$this->assertBeatmapColumns($columns, $schema);
		}
	}

	/**
	 * @param array<array-key, array<array-key, array<array-key, array<array-key, mixed>>>> $columns
	 * @param list<string>                                                       $extraColumns
	 * @mago-expect lint:literal-named-argument(17)
	 */
	private function assertCommonTableColumns(
		array  $columns,
		string $schema,
		string $table,
		array  $extraColumns,
	): void {
		foreach (['id', 'name', 'description', 'status', 'create_on', 'update_on', ...$extraColumns] as $name) {
			self::assertArrayHasKey(
				$name,
				$columns[$schema][$table],
				sprintf(
					'Column [%s.%s.%s] must exist.',
					$schema,
					$table,
					$name,
				),
			);
		}

		$tableColumns = $columns[$schema][$table];
		self::assertSame('text', $tableColumns['name']['data_type']);
		self::assertSame('text', $tableColumns['description']['data_type']);
		self::assertSame('YES', $tableColumns['description']['is_nullable']);
		self::assertSame('boolean', $tableColumns['status']['data_type']);
		self::assertSame('NO', $tableColumns['status']['is_nullable']);
		self::assertSame('true', $tableColumns['status']['column_default']);
		self::assertSame('timestamp with time zone', $tableColumns['create_on']['data_type']);
		self::assertSame('NO', $tableColumns['create_on']['is_nullable']);
		self::assertSame('now()', $tableColumns['create_on']['column_default']);
		self::assertSame('timestamp with time zone', $tableColumns['update_on']['data_type']);
		self::assertSame('YES', $tableColumns['update_on']['is_nullable']);
		self::assertSame('NULL::timestamp with time zone', $tableColumns['update_on']['column_default']);

		self::assertSame('YES', $tableColumns['id']['is_identity']);
		self::assertSame('ALWAYS', $tableColumns['id']['identity_generation']);

		if ($table === 'tournaments' && $schema === 'vos_catalog') {
			self::assertSame('character varying', $tableColumns['tenant_mode']['data_type']);
			self::assertSame(20, $this->intValue(value: $tableColumns['tenant_mode']['character_maximum_length']));
			self::assertSame("'internal'::character varying", $tableColumns['tenant_mode']['column_default']);
		}
	}

	/**
	 * @param array<array-key, array<array-key, array<array-key, mixed>>> $constraints
	 * @return array<array-key, mixed>
	 */
	private function assertConstraint(
		array  $constraints,
		string $schema,
		string $name,
		string $type,
	): array {
		self::assertArrayHasKey(
			$name,
			$constraints[$schema] ?? [],
			sprintf(
				'Constraint [%s.%s] must exist.',
				$schema,
				$name,
			),
		);
		self::assertSame($type, $constraints[$schema][$name]['contype']);

		return $constraints[$schema][$name];
	}

	/**
	 * Asserts primary, unique, foreign-key and check constraints match the SQL schema.
	 *
	 * @mago-expect lint:literal-named-argument(41)
	 */
	private function assertConstraints(Connection $connection): void
	{
		$constraints = $this->fetchConstraintsBySchema(connection: $connection);
		$indexes     = $this->fetchIndexesBySchema(connection: $connection);

		$roleSchemas = ['vos_catalog', ...$this->tenantSchemas];
		foreach ($roleSchemas as $schema) {
			$this->assertConstraint($constraints, $schema, 'pk_role_id', 'p');
			$this->assertConstraint($constraints, $schema, 'uk_role_name', 'u');
		}

		foreach (['vos_catalog', ...$this->tenantSchemas] as $schema) {
			$this->assertConstraint($constraints, $schema, 'pk_user_id', 'p');
			$this->assertConstraint($constraints, $schema, 'uk_user_name', 'u');
			$this->assertConstraint($constraints, $schema, 'uk_user_rank', 'u');
			$fk = $this->assertConstraint($constraints, $schema, 'fk_user_role_id', 'f');
			self::assertSame('c', $fk['confupdtype']);
			self::assertSame('r', $fk['confdeltype']);
			self::assertSame('f', $fk['confmatchtype']);
			self::assertSame('users', $indexes[$schema]['fki_user_role_id']);
		}

		foreach ($this->tenantSchemas as $schema) {
			$this->assertConstraint($constraints, $schema, 'pk_mod_id', 'p');
			$this->assertConstraint($constraints, $schema, 'uk_mod_name', 'u');
			$this->assertConstraint($constraints, $schema, 'pk_round_id', 'p');
			$this->assertConstraint($constraints, $schema, 'uk_round_name', 'u');
			$this->assertConstraint($constraints, $schema, 'pk_beatmap_id', 'p');
			$modFk   = $this->assertConstraint($constraints, $schema, 'fk_beatmap_mod_id', 'f');
			$roundFk = $this->assertConstraint($constraints, $schema, 'fk_beatmap_round_id', 'f');
			self::assertSame('r', $modFk['confdeltype']);
			self::assertSame('r', $roundFk['confdeltype']);
			self::assertSame('beatmaps', $indexes[$schema]['fki_beatmap_mod_id']);
			self::assertSame('beatmaps', $indexes[$schema]['fki_beatmap_round_id']);
		}

		foreach (['vos_catalog', 'vot_catalog', 'vtc_catalog'] as $schema) {
			$this->assertConstraint($constraints, $schema, 'pk_tournament_id', 'p');
			$this->assertConstraint($constraints, $schema, 'uk_tournament_name', 'u');
		}
		$this->assertConstraint($constraints, 'vos_catalog', 'ck_tournament_tenant_mode', 'c');
	}

	/**
	 * @param array<array-key, array<array-key, array<array-key, array<array-key, mixed>>>> $columns
	 * @mago-expect lint:literal-named-argument(1)
	 */
	private function assertRoleColumns(
		array  $columns,
		string $schema,
		string $defaultName,
	): void {
		$this->assertCommonTableColumns($columns, $schema, 'roles', []);
		self::assertSame(sprintf("'%s'::text", $defaultName), $columns[$schema]['roles']['name']['column_default']);
	}

	/** Asserts every target schema and table exists. */
	private function assertTables(Connection $connection): void
	{
		$rows = $connection->fetchAllAssociative(
			query: <<<SQL
				SELECT table_schema, table_name
				FROM information_schema.tables
				WHERE table_schema NOT IN ('pg_catalog', 'information_schema')
				SQL,
		);

		/** @var array<array-key, list<string>> $tables */
		$tables = [];
		foreach ($rows as $row) {
			$schema            = $this->stringValue(value: $row['table_schema'] ?? null);
			$tables[$schema][] = $this->stringValue(value: $row['table_name'] ?? null);
		}

		$expected = [
			'vos_catalog' => ['roles', 'tournaments', 'users', 'messenger_messages'],
			'vot_catalog' => ['tournaments', 'messenger_messages'],
			'vtc_catalog' => ['tournaments', 'messenger_messages'],
		];
		foreach ($this->tenantSchemas as $schema) {
			$expected[$schema] = ['roles', 'users', 'mods', 'rounds', 'beatmaps', 'messenger_messages'];
		}

		foreach ($expected as $schema => $expectedTables) {
			self::assertArrayHasKey($schema, $tables);
			foreach ($expectedTables as $table) {
				self::assertContains($table, $tables[$schema], sprintf('Table [%s.%s] must exist.', $schema, $table));
			}
		}
	}

	/**
	 * @param array<array-key, array<array-key, array<array-key, array<array-key, mixed>>>> $columns
	 * @mago-expect lint:literal-named-argument(11)
	 */
	private function assertUserColumns(
		array  $columns,
		string $schema,
	): void {
		$tableColumns = $columns[$schema]['users'];
		foreach ([
			'id',
			'role_id',
			'name',
			'avatar',
			'rank',
			'country_flag',
			'status',
			'create_on',
			'update_on',
		] as $name) {
			self::assertArrayHasKey($name, $tableColumns, sprintf('Column [%s.users.%s] must exist.', $schema, $name));
		}

		self::assertSame('NO', $tableColumns['id']['is_identity']);
		self::assertSame('NO', $tableColumns['id']['is_nullable']);
		self::assertSame('text', $tableColumns['name']['data_type']);
		self::assertSame('text', $tableColumns['avatar']['data_type']);
		self::assertSame('smallint', $tableColumns['rank']['data_type']);
		self::assertSame('character varying', $tableColumns['country_flag']['data_type']);
		self::assertSame(2, $this->intValue(value: $tableColumns['country_flag']['character_maximum_length']));
		self::assertSame('boolean', $tableColumns['status']['data_type']);
		self::assertSame('true', $tableColumns['status']['column_default']);
		self::assertSame('now()', $tableColumns['create_on']['column_default']);
		self::assertSame('YES', $tableColumns['update_on']['is_nullable']);
	}

	/** @return array<array-key, array<array-key, array<array-key, mixed>>> */
	private function fetchConstraintsBySchema(Connection $connection): array
	{
		/** @var array<array-key, array<array-key, array<array-key, mixed>>> $constraints */
		$constraints = [];
		$rows        = $connection->fetchAllAssociative(
			query: <<<SQL
				SELECT n.nspname AS schema_name, c.relname AS table_name, con.conname AS constraint_name,
				       con.contype, con.confupdtype, con.confdeltype, con.confmatchtype
				FROM pg_constraint con
				JOIN pg_class c ON c.oid = con.conrelid
				JOIN pg_namespace n ON n.oid = c.relnamespace
				WHERE n.nspname NOT IN ('pg_catalog', 'information_schema')
				SQL,
		);
		foreach ($rows as $row) {
			$schema                            = $this->stringValue(value: $row['schema_name'] ?? null);
			$constraint                        = $this->stringValue(value: $row['constraint_name'] ?? null);
			$constraints[$schema][$constraint] = $row;
		}

		return $constraints;
	}

	/** @return array<array-key, array<array-key, string>> */
	private function fetchIndexesBySchema(Connection $connection): array
	{
		/** @var array<array-key, array<array-key, string>> $indexes */
		$indexes = [];
		$rows    = $connection->fetchAllAssociative(
			query: <<<SQL
				SELECT schemaname, indexname, tablename
				FROM pg_indexes
				WHERE schemaname NOT IN ('pg_catalog', 'information_schema')
				SQL,
		);
		foreach ($rows as $row) {
			$schema                   = $this->stringValue(value: $row['schemaname'] ?? null);
			$index                    = $this->stringValue(value: $row['indexname'] ?? null);
			$indexes[$schema][$index] = $this->stringValue(value: $row['tablename'] ?? null);
		}

		return $indexes;
	}

	/** Fetches a single integer value from a query. */
	private function fetchInt(
		Connection $connection,
		string     $query,
	): int {
		return $this->intValue(value: $connection->fetchOne(query: $query));
	}

	/** Fetches a single string value from a query. */
	private function fetchString(
		Connection $connection,
		string     $query,
	): string {
		return $this->stringValue(value: $connection->fetchOne(query: $query));
	}

	/** @return array{Connection, EntityManagerInterface} */
	private function getDoctrineServices(): array
	{
		$manager = self::getContainer()->get(id: EntityManagerInterface::class);
		self::assertInstanceOf(EntityManagerInterface::class, $manager);

		$connection = $manager->getConnection();
		self::assertInstanceOf(Connection::class, $connection);

		return [$connection, $manager];
	}

	/** Converts a database value to an integer. */
	private function intValue(mixed $value): int
	{
		if (is_int($value)) {
			return $value;
		}

		if (is_string($value) && ctype_digit($value)) {
			return (int) $value;
		}

		throw new RuntimeException(message: 'Expected an integer database value.');
	}

	/** Converts a database value to a string. */
	private function stringValue(mixed $value): string
	{
		if (!is_string($value)) {
			throw new RuntimeException(message: 'Expected a string database value.');
		}

		return $value;
	}
}
