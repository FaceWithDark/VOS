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
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;


/// --- Type hint namespaces --- ///
use function ctype_digit;
use function getenv;
use function is_int;
use function is_string;


/// --- Internal namespaces --- ///
use App\Middleware\Multitenancy\TenantContext;


// @mago-format-ignore-end
/**
 * NOTE:
 *
 * Covers the tenant resolver against the real test database: host validation,
 * search_path switching, tenant isolation, 404s, fallback and reconnects.
 */
#[CoversNothing]
final class TenantResolutionTest extends WebTestCase
{
	/** Marker role used to prove tenant isolation. */
	private const MARKER_ROLE = 'TenantResolutionMarker';

	/**
	 * Covers: an active external tournament resolves with the primary user and tenant search_path.
	 * @mago-expect lint:literal-named-argument
	 */
	#[Test]
	public function activeExternalTenantResolvesWithPrimaryUser(): void
	{
		$client = static::createClient();
		$client->disableReboot();
		$connection = $this->getConnection();

		try {
			$connection->executeStatement(
				sql: <<<SQL
					UPDATE vos_catalog.tournaments
					SET status = TRUE, tenant_mode = 'external'
					WHERE name = 'VOT6'
					SQL,
			);
			$this->getEntityManager()->clear();

			$client->request(method: 'GET', uri: 'http://vot6.vososu.site/home');
			self::assertResponseIsSuccessful();
			self::assertSame('vot6_tenant', $this->getContext()->getSchemaName());
			self::assertSame('external', $this->getContext()->getTournament()?->getTenantMode());
			self::assertSame('vot6_tenant', $this->currentSearchPath(connection: $connection));
			self::assertSame($this->primaryUser(), $this->fetchCurrentUser(connection: $connection));
		} finally {
			$connection->executeStatement(
				sql: <<<SQL
					UPDATE vos_catalog.tournaments
					SET status = TRUE, tenant_mode = 'internal'
					WHERE name = 'VOT6'
					SQL,
			);
			$connection->executeStatement(
				sql: <<<SQL
					SET search_path TO public
					SQL,
			);
			$this->getEntityManager()->clear();
		}
	}

	/**
	 * Covers: inactive tournaments return 404.
	 * @mago-expect lint:literal-named-argument(1)
	 */
	#[Test]
	public function inactiveSubdomainsReturnNotFound(): void
	{
		$client = static::createClient();
		$client->disableReboot();
		$connection = $this->getConnection();

		try {
			$connection->executeStatement(
				sql: <<<SQL
					UPDATE vos_catalog.tournaments
					SET status = FALSE
					WHERE name = 'VOT6'
					SQL,
			);
			$this->getEntityManager()->clear();

			$client->request(method: 'GET', uri: 'http://vot6.vososu.site/home');
			self::assertResponseStatusCodeSame(404);
			self::assertNull($this->getContext()->getSchemaName());
		} finally {
			$connection->executeStatement(
				sql: <<<SQL
					UPDATE vos_catalog.tournaments
					SET status = TRUE, tenant_mode = 'internal'
					WHERE name = 'VOT6'
					SQL,
			);
			$this->getEntityManager()->clear();
		}
	}

	/**
	 * Covers: reconnecting restores the resolved tenant search_path through the middleware.
	 * @mago-expect lint:literal-named-argument(2)
	 */
	#[Test]
	public function reconnectRestoresTenantSearchPath(): void
	{
		$client = static::createClient();
		$client->disableReboot();

		$client->request(method: 'GET', uri: 'http://vot6.vososu.site/home');
		self::assertResponseIsSuccessful();

		$connection = $this->getConnection();
		self::assertSame('vot6_tenant', $this->currentSearchPath(connection: $connection));

		$connection->close();
		self::assertSame('vot6_tenant', $this->currentSearchPath(connection: $connection));

		$connection->executeStatement(
			sql: <<<SQL
				SET search_path TO public
				SQL,
		);
	}

	/**
	 * Covers: resolved hosts switch schemas, isolate queries, and fall back on base hosts.
	 * @mago-expect lint:literal-named-argument(10)
	 */
	#[Test]
	public function resolvedTenantSwitchesSchemasAndResetsOnBaseHosts(): void
	{
		$client = static::createClient();
		$client->disableReboot();
		$connection = $this->getConnection();
		$this->removeMarkerRole(connection: $connection);
		$this->seedMarkerRole(connection: $connection);

		try {
			$client->request(method: 'GET', uri: 'http://vot6.vososu.site/home');
			self::assertResponseIsSuccessful();
			self::assertSame('vot6_tenant', $this->currentSearchPath(connection: $connection));
			self::assertSame(1, $this->countMarkerRole(connection: $connection));
			self::assertSame('vot6_tenant', $this->getContext()->getSchemaName());
			self::assertSame('VOT6', $this->getContext()->getTournament()?->getName());

			$client->request(method: 'GET', uri: 'http://vot6.dev.vososu.site/home');
			self::assertResponseIsSuccessful();
			self::assertSame('vot6_tenant', $this->currentSearchPath(connection: $connection));

			$client->request(method: 'GET', uri: 'http://vot5.vososu.site/home');
			self::assertResponseIsSuccessful();
			self::assertSame('vot5_tenant', $this->currentSearchPath(connection: $connection));
			self::assertSame(0, $this->countMarkerRole(connection: $connection));

			$client->request(method: 'GET', uri: 'http://vot5.5.vososu.site/home');
			self::assertResponseIsSuccessful();
			self::assertSame('vot5_5_tenant', $this->currentSearchPath(connection: $connection));

			$client->request(method: 'GET', uri: 'http://vososu.site/home');
			self::assertResponseIsSuccessful();
			self::assertSame('public', $this->currentSearchPath(connection: $connection));
			self::assertNull($this->getContext()->getSchemaName());

			$client->request(method: 'GET', uri: 'http://dev.vososu.site/home');
			self::assertResponseIsSuccessful();
			self::assertSame('public', $this->currentSearchPath(connection: $connection));
		} finally {
			$this->removeMarkerRole(connection: $connection);
			$connection->executeStatement(
				sql: <<<SQL
					SET search_path TO public
					SQL,
			);
		}
	}

	/**
	 * Covers: unknown subdomains return 404 and leave the context cleared.
	 * @mago-expect lint:literal-named-argument(3)
	 */
	#[Test]
	public function unknownSubdomainReturnsNotFound(): void
	{
		$client = static::createClient();

		$client->request(method: 'GET', uri: 'http://missing.vososu.site/home');

		self::assertResponseStatusCodeSame(404);
		self::assertNull($this->getContext()->getSchemaName());

		$searchPath = $this->currentSearchPath(connection: $this->getConnection());
		self::assertStringContainsString('public', $searchPath);
		self::assertStringNotContainsString('_tenant', $searchPath);
	}

	/** Counts the marker role through the current search_path. */
	private function countMarkerRole(Connection $connection): int
	{
		$value = $connection->fetchOne(
			query: <<<SQL
				SELECT COUNT(*)
				FROM roles
				WHERE name = :name
				SQL,
			params: ['name' => self::MARKER_ROLE],
		);

		if (is_int($value)) {
			return $value;
		}

		if (is_string($value) && ctype_digit($value)) {
			return (int) $value;
		}

		throw new RuntimeException(message: 'Expected an integer role count.');
	}

	/** Fetches the current database search_path. */
	private function currentSearchPath(Connection $connection): string
	{
		$value = $connection->fetchOne(
			query: <<<SQL
				SHOW search_path
				SQL,
		);

		if (!is_string($value)) {
			throw new RuntimeException(message: 'Expected a string search_path.');
		}

		return $value;
	}

	/** Fetches the current database user. */
	private function fetchCurrentUser(Connection $connection): string
	{
		$value = $connection->fetchOne(
			query: <<<SQL
				SELECT current_user
				SQL,
		);

		if (!is_string($value)) {
			throw new RuntimeException(message: 'Expected a string database user.');
		}

		return $value;
	}

	/** Fetches the default DBAL connection. */
	private function getConnection(): Connection
	{
		$connection = $this->getEntityManager()->getConnection();
		self::assertInstanceOf(Connection::class, $connection);

		return $connection;
	}

	/** Fetches the tenant context service. */
	private function getContext(): TenantContext
	{
		$context = self::getContainer()->get(id: TenantContext::class);
		self::assertInstanceOf(TenantContext::class, $context);

		return $context;
	}

	/** Fetches the default entity manager. */
	private function getEntityManager(): EntityManagerInterface
	{
		$manager = self::getContainer()->get(id: EntityManagerInterface::class);
		self::assertInstanceOf(EntityManagerInterface::class, $manager);

		return $manager;
	}

	/** Reads the primary application database user. */
	private function primaryUser(): string
	{
		$value = $_ENV['DB_USER'] ?? $_SERVER['DB_USER'] ?? getenv(name: 'DB_USER');
		if (!is_string($value) || $value === '') {
			return 'vos';
		}

		return $value;
	}

	/** Removes the marker role from the tested tenant schemas. */
	private function removeMarkerRole(Connection $connection): void
	{
		$connection->executeStatement(
			sql: <<<SQL
				DELETE FROM vot6_tenant.roles
				WHERE name = :name
				SQL,
			params: ['name' => self::MARKER_ROLE],
		);
		$connection->executeStatement(
			sql: <<<SQL
				DELETE FROM vot5_tenant.roles
				WHERE name = :name
				SQL,
			params: ['name' => self::MARKER_ROLE],
		);
	}

	/** Inserts the marker role into vot6_tenant only. */
	private function seedMarkerRole(Connection $connection): void
	{
		$connection->executeStatement(
			sql: <<<SQL
				INSERT INTO vot6_tenant.roles (name, description)
				VALUES (:name, :description)
				SQL,
			params: [
				'name'        => self::MARKER_ROLE,
				'description' => 'Marker role proving tenant isolation.',
			],
		);
	}
}
