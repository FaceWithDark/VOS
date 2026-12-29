<?php

declare(strict_types=1);

namespace App\Tests\Multitenancy;

// @mago-format-ignore-start


/// --- Main namespaces --- ///
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use JsonException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;


/// --- Type hint namespaces --- ///
use const JSON_THROW_ON_ERROR;
use function is_array;
use function is_string;
use function json_decode;
use function sprintf;


/// --- Internal namespaces --- ///


// @mago-format-ignore-end
/**
 * NOTE:
 *
 * Covers the OpenAPI server list against the real test database: active
 * tournaments are listed on the base document, the /api page embeds them,
 * inactive tournaments are hidden, and tenant hosts derive the base domain.
 */
#[CoversNothing]
final class OpenApiServersTest extends WebTestCase
{
	/** Active fixture tournament subdomains. */
	private const TOURNAMENT_SUBDOMAINS = [
		'vot1',
		'vot2',
		'vot3',
		'vot4',
		'vot5',
		'vot5.5',
		'vot6',
		'vtc1',
		'vtc2',
		'vtc3',
	];

	/**
	 * Covers: the spec and /api page list every active tournament plus the default server.
	 * @mago-expect lint:literal-named-argument(4)
	 */
	#[Test]
	public function activeTournamentsAppearInOpenApiServers(): void
	{
		$client = static::createClient();
		$client->request(method: 'GET', uri: 'http://vososu.site/api/docs.jsonopenapi');
		self::assertResponseIsSuccessful();

		$expected = ['/'];
		foreach (self::TOURNAMENT_SUBDOMAINS as $subdomain) {
			$expected[] = sprintf('http://%s.vososu.site', $subdomain);
		}

		self::assertSame($expected, $this->serverUrls(client: $client));

		$expectedDescriptions = ['vososu.site'];
		foreach (self::TOURNAMENT_SUBDOMAINS as $subdomain) {
			$expectedDescriptions[] = sprintf('%s.vososu.site', $subdomain);
		}

		self::assertSame($expectedDescriptions, $this->serverDescriptions(client: $client));

		$client->request(
			method: 'GET',
			uri: 'http://vososu.site/api',
			server: ['HTTP_ACCEPT' => 'text/html'],
		);
		self::assertResponseIsSuccessful();

		$page = $this->responseContent(client: $client);
		self::assertStringContainsString('<title>VOS | API Platform</title>', $page);
		self::assertStringContainsString('"description":"vot6.vososu.site"', $page);
		self::assertStringContainsString('"description":"vot5.5.vososu.site"', $page);
		self::assertStringNotContainsString('"description":"http', $page);
	}

	/**
	 * Covers: inactive tournaments are hidden and active external tournaments stay listed.
	 * @mago-expect lint:literal-named-argument(4)
	 */
	#[Test]
	public function filtersInactiveTournamentsAndKeepsActiveExternalOnes(): void
	{
		$client     = static::createClient();
		$connection = $this->getConnection();

		try {
			$connection->executeStatement(
				sql: <<<SQL
					UPDATE vos_catalog.tournaments
					SET status = FALSE
					WHERE name = 'VOT6'
					SQL,
			);

			$client->request(method: 'GET', uri: 'http://vososu.site/api/docs.jsonopenapi');
			self::assertResponseIsSuccessful();
			$urls = $this->serverUrls(client: $client);
			self::assertNotContains('http://vot6.vososu.site', $urls);
			self::assertContains('http://vot5.vososu.site', $urls);
			self::assertContains('http://vtc3.vososu.site', $urls);

			$connection->executeStatement(
				sql: <<<SQL
					UPDATE vos_catalog.tournaments
					SET status = TRUE, tenant_mode = 'external'
					WHERE name = 'VOT6'
					SQL,
			);

			$client->request(method: 'GET', uri: 'http://vososu.site/api/docs.jsonopenapi');
			self::assertResponseIsSuccessful();
			self::assertContains('http://vot6.vososu.site', $this->serverUrls(client: $client));
		} finally {
			$connection->executeStatement(
				sql: <<<SQL
					UPDATE vos_catalog.tournaments
					SET status = TRUE, tenant_mode = 'internal'
					WHERE name = 'VOT6'
					SQL,
			);
		}
	}

	/**
	 * Covers: a request on a tenant subdomain derives the base domain for sibling servers.
	 * @mago-expect lint:literal-named-argument(8)
	 */
	#[Test]
	public function tenantHostRequestsDeriveBaseDomain(): void
	{
		$client = static::createClient();
		$client->request(method: 'GET', uri: 'http://vot6.dev.vososu.site/api/docs.jsonopenapi');
		self::assertResponseIsSuccessful();

		$urls = $this->serverUrls(client: $client);
		self::assertContains('http://vot1.dev.vososu.site', $urls);
		self::assertContains('http://vot5.5.dev.vososu.site', $urls);
		self::assertContains('http://vot6.dev.vososu.site', $urls);
		self::assertNotContains('http://vot1.vot6.dev.vososu.site', $urls);

		$descriptions = $this->serverDescriptions(client: $client);
		self::assertContains('dev.vososu.site', $descriptions);
		self::assertContains('vot1.dev.vososu.site', $descriptions);
		self::assertNotContains('http://vot1.dev.vososu.site', $descriptions);

		$client->request(
			method: 'GET',
			uri: 'http://vot6.dev.vososu.site/api',
			server: ['HTTP_ACCEPT' => 'text/html'],
		);
		self::assertResponseIsSuccessful();
		self::assertStringContainsString('<title>VOT6 | API Platform</title>', $this->responseContent(client: $client));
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

	/** Returns the current response body as a string. */
	private function responseContent(KernelBrowser $client): string
	{
		$content = $client->getResponse()->getContent();
		if (!is_string($content)) {
			throw new RuntimeException(message: 'Expected a string response body.');
		}

		return $content;
	}

	/**
	 * Decodes the OpenAPI server descriptions from the current JSON response.
	 * @return list<string>
	 */
	private function serverDescriptions(KernelBrowser $client): array
	{
		return $this->serverField(client: $client, key: 'description');
	}

	/**
	 * Decodes one string field from every OpenAPI server in the current JSON response.
	 * @return list<string>
	 */
	private function serverField(KernelBrowser $client, string $key): array
	{
		try {
			$document = json_decode(
				json: $this->responseContent(client: $client),
				associative: true,
				flags: JSON_THROW_ON_ERROR,
			);
		} catch (JsonException $exception) {
			throw new RuntimeException(
				message: 'Expected a valid OpenAPI JSON document.',
				previous: $exception,
			);
		}
		if (!is_array($document)) {
			throw new RuntimeException(message: 'Expected an OpenAPI document object.');
		}

		$servers = $document['servers'] ?? null;
		if (!is_array($servers)) {
			throw new RuntimeException(message: 'Expected the OpenAPI document to list servers.');
		}

		$values = [];
		foreach ($servers as $server) {
			if (!is_array($server)) {
				throw new RuntimeException(message: 'Expected every OpenAPI server to be an object.');
			}
			$value = $server[$key] ?? null;
			if (!is_string($value)) {
				throw new RuntimeException(message: 'Expected every OpenAPI server to have a string field.');
			}
			$values[] = $value;
		}

		return $values;
	}

	/**
	 * Decodes the OpenAPI server URLs from the current JSON response.
	 * @return list<string>
	 */
	private function serverUrls(KernelBrowser $client): array
	{
		return $this->serverField(client: $client, key: 'url');
	}
}
