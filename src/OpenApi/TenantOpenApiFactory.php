<?php

declare(strict_types=1);

namespace App\OpenApi;

// @mago-format-ignore-start


/// --- Main namespaces --- ///
use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\OpenApi\Model\Server;
use ApiPlatform\OpenApi\OpenApi;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;


/// --- Type hint namespaces --- ///
use function sprintf;
use function str_ends_with;
use function strtolower;
use Override;


/// --- Internal namespaces --- ///
use App\Repository\Catalog\TournamentRepository;


// @mago-format-ignore-end
#[AsDecorator(
	decorates: 'api_platform.openapi.factory',
	onInvalid: ContainerInterface::IGNORE_ON_INVALID_REFERENCE,
)]
final readonly class TenantOpenApiFactory implements OpenApiFactoryInterface
{
	/** Initialises the instance. */
	public function __construct(
		private OpenApiFactoryInterface $decorated,
		private TournamentRepository    $repository,
		private RequestStack            $requestStack,
	) {}

	/** Builds the base host used for tenant URLs and labels. */
	private function baseHost(Request $request): string
	{
		$host = strtolower($request->getHost());

		return match (true) {
			$host === 'dev.vososu.site',
			str_ends_with(haystack: $host, needle: '.dev.vososu.site'),
				=> 'dev.vososu.site',
			$host === 'vososu.site', str_ends_with(haystack: $host, needle: '.vososu.site') => 'vososu.site',
			default                                                                         => $host,
		};
	}

	/** Builds the non-default port suffix for tenant URLs. */
	private function portSuffix(Request $request): string
	{
		$port        = $request->getPort();
		$defaultPort = $request->getScheme() === 'https' ? 443 : 80;
		if ($port === $defaultPort) {
			return '';
		}

		return sprintf(
			':%d',
			$port,
		);
	}

	/**
	 * Appends active tenant servers to the generated document.
	 * @param array<string, mixed> $context
	 */
	#[Override]
	public function __invoke(array $context = []): OpenApi
	{
		$openApi = $this->decorated->__invoke(context: $context);
		$request = $this->requestStack->getCurrentRequest();
		if ($request === null) {
			return $openApi;
		}

		$scheme      = $request->getScheme();
		$baseHost    = $this->baseHost(request: $request);
		$portSuffix  = $this->portSuffix(request: $request);
		$servers     = [];
		$tournaments = $this->repository->findBy(
			criteria: ['status' => true],
			orderBy: ['name' => 'ASC'],
		);

		foreach ($openApi->getServers() as $server) {
			if (!$server instanceof Server) {
				continue;
			}
			$servers[] = $server->withDescription(description: $baseHost);
		}

		foreach ($tournaments as $tournament) {
			$host = sprintf(
				'%s.%s',
				strtolower($tournament->getName()),
				$baseHost,
			);
			$servers[] = new Server(
				url: sprintf(
					'%s://%s%s',
					$scheme,
					$host,
					$portSuffix,
				),
				description: $host,
			);
		}

		return $openApi->withServers(servers: $servers);
	}
}
