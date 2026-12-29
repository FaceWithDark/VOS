<?php

declare(strict_types=1);

namespace App\Tests\Unit\OpenApi;

// @mago-format-ignore-start


/// --- Main namespaces --- ///
use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\OpenApi\Model\Info;
use ApiPlatform\OpenApi\Model\Paths;
use ApiPlatform\OpenApi\Model\Server;
use ApiPlatform\OpenApi\OpenApi;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;


/// --- Type hint namespaces --- ///
use Override;


/// --- Internal namespaces --- ///
use App\Entity\Abstract\TournamentAbstract;
use App\Entity\Catalog\TournamentEntity;
use App\OpenApi\TenantOpenApiFactory;
use App\Repository\Catalog\TournamentRepository;


// @mago-format-ignore-end
#[CoversClass(TenantOpenApiFactory::class)]
#[UsesClass(TournamentEntity::class)]
#[UsesClass(TournamentAbstract::class)]
final class TenantOpenApiFactoryTest extends TestCase
{
	/** Decorated factory. */
	private OpenApiFactoryInterface&MockObject $decorated;
	/** Repository. */
	private TournamentRepository&MockObject $repository;
	/** Request stack. */
	private RequestStack $requestStack;
	/** Decorator under test. */
	private TenantOpenApiFactory $factory;

	/**
	 * Covers: active tournaments are appended to the base document in repository order.
	 * @mago-expect lint:literal-named-argument(2)
	 */
	#[Test]
	public function testAppendsActiveTenantServersToBaseDocument(): void
	{
		$document = $this->baseDocument();
		$this->requestStack->push(request: Request::create(uri: 'http://vososu.site/api'));
		$this->decorated
			->expects(self::once())
			->method('__invoke')
			->with([])
			->willReturn($document)
			->seal();
		$this->repository
			->expects(self::once())
			->method('findBy')
			->with(['status' => true], ['name' => 'ASC'])
			->willReturn([
				$this->tournament(name: 'VOT6'),
				$this->tournament(name: 'VOT5.5'),
			])
			->seal();

		$result = $this->factory->__invoke();

		self::assertSame(
			[
				'/',
				'http://vot6.vososu.site',
				'http://vot5.5.vososu.site',
			],
			$this->serverUrls(openApi: $result),
		);
		self::assertSame(
			[
				'vososu.site',
				'vot6.vososu.site',
				'vot5.5.vososu.site',
			],
			$this->serverDescriptions(openApi: $result),
		);
	}

	/**
	 * Covers: dev suffix, tenant host stripping, https, and non-default port.
	 * @mago-expect lint:literal-named-argument(2)
	 */
	#[Test]
	public function testDerivesBaseAuthorityFromDevHostAndPort(): void
	{
		$document = $this->baseDocument();
		$this->requestStack->push(request: Request::create(uri: 'https://vot6.dev.vososu.site:8443/api'));
		$this->decorated
			->expects(self::once())
			->method('__invoke')
			->with([])
			->willReturn($document)
			->seal();
		$this->repository
			->expects(self::once())
			->method('findBy')
			->with(['status' => true], ['name' => 'ASC'])
			->willReturn([
				$this->tournament(name: 'VOT6'),
				$this->tournament(name: 'VOT5.5'),
			])
			->seal();

		$result = $this->factory->__invoke();

		self::assertSame(
			[
				'/',
				'https://vot6.dev.vososu.site:8443',
				'https://vot5.5.dev.vososu.site:8443',
			],
			$this->serverUrls(openApi: $result),
		);
		self::assertSame(
			[
				'dev.vososu.site',
				'vot6.dev.vososu.site',
				'vot5.5.dev.vososu.site',
			],
			$this->serverDescriptions(openApi: $result),
		);
	}

	/**
	 * Covers: without an HTTP request the decorated document is returned unchanged.
	 * @mago-expect lint:literal-named-argument(2)
	 */
	#[Test]
	public function testLeavesDocumentUnchangedWithoutRequest(): void
	{
		$document = $this->baseDocument();
		$this->decorated
			->expects(self::once())
			->method('__invoke')
			->with([])
			->willReturn($document)
			->seal();
		$this->repository->expects(self::never())->method('findBy')->seal();

		$result = $this->factory->__invoke();

		self::assertSame($document, $result);
	}

	/**
	 * Covers: non-vososu hosts are used as the base authority.
	 * @mago-expect lint:literal-named-argument(2)
	 */
	#[Test]
	public function testUsesLocalhostAsBaseAuthority(): void
	{
		$document = $this->baseDocument();
		$this->requestStack->push(request: Request::create(uri: 'http://localhost:8001/api'));
		$this->decorated
			->expects(self::once())
			->method('__invoke')
			->with([])
			->willReturn($document)
			->seal();
		$this->repository
			->expects(self::once())
			->method('findBy')
			->with(['status' => true], ['name' => 'ASC'])
			->willReturn([$this->tournament(name: 'VOT6')])
			->seal();

		$result = $this->factory->__invoke();

		self::assertSame(
			[
				'/',
				'http://vot6.localhost:8001',
			],
			$this->serverUrls(openApi: $result),
		);
		self::assertSame(
			[
				'localhost',
				'vot6.localhost',
			],
			$this->serverDescriptions(openApi: $result),
		);
	}

	/** Prepares the test fixtures. */
	#[Override]
	protected function setUp(): void
	{
		parent::setUp();

		$this->decorated    = $this->createMock(OpenApiFactoryInterface::class);
		$this->repository   = $this->createMock(TournamentRepository::class);
		$this->requestStack = new RequestStack();
		$this->factory      = new TenantOpenApiFactory(
			decorated: $this->decorated,
			repository: $this->repository,
			requestStack: $this->requestStack,
		);
	}

	/** Builds a minimal OpenAPI document with the default server. */
	private function baseDocument(): OpenApi
	{
		return new OpenApi(
			info: new Info(title: 'VOS API Platform', version: '1.0.0'),
			servers: [new Server(url: '/')],
			paths: new Paths(),
		);
	}

	/**
	 * Extracts server descriptions from the document.
	 * @return list<string>
	 */
	private function serverDescriptions(OpenApi $openApi): array
	{
		$descriptions = [];
		foreach ($openApi->getServers() as $server) {
			self::assertInstanceOf(Server::class, $server);
			$descriptions[] = $server->getDescription();
		}

		return $descriptions;
	}

	/**
	 * Extracts server URLs from the document.
	 * @return list<string>
	 */
	private function serverUrls(OpenApi $openApi): array
	{
		$urls = [];
		foreach ($openApi->getServers() as $server) {
			self::assertInstanceOf(Server::class, $server);
			$urls[] = $server->getUrl();
		}

		return $urls;
	}

	/** Builds a tournament with the given name. */
	private function tournament(string $name): TournamentEntity
	{
		$tournament = new TournamentEntity();
		$tournament->setName(name: $name);

		return $tournament;
	}
}
