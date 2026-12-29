<?php

declare(strict_types=1);

namespace App\Middleware\Multitenancy;

// @mago-format-ignore-start


/// --- Main namespaces --- ///
use Doctrine\DBAL\Connection;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;


/// --- Type hint namespaces --- ///
use function preg_match;
use function sprintf;
use function str_ends_with;
use function strlen;
use function strtolower;
use function substr;


/// --- Internal namespaces --- ///
use App\Repository\Catalog\TournamentRepository;


// @mago-format-ignore-end
final readonly class TenantResolverListener
{
	/** Initialises the instance. */
	public function __construct(
		private TenantContext        $context,
		private TournamentRepository $repository,
		private Connection           $connection,
	) {}

	/** Resets an already-open connection to the public schema. */
	private function resetSearchPath(): void
	{
		if (!$this->connection->isConnected()) {
			return;
		}

		$this->connection->executeStatement(
			sql: <<<SQL
				SET search_path TO public
				SQL,
		);
	}

	/** Resolves the tenant for the current request. */
	#[AsEventListener(event: KernelEvents::REQUEST, priority: 4096)]
	public function __invoke(RequestEvent $event): void
	{
		if (!$event->isMainRequest()) {
			return;
		}

		$this->context->clear();
		$this->resetSearchPath();

		$host = strtolower($event->getRequest()->getHost());
		if ($host === 'vososu.site' || $host === 'dev.vososu.site') {
			return;
		}

		$suffix = match (true) {
			str_ends_with($host, '.dev.vososu.site') => '.dev.vososu.site',
			str_ends_with($host, '.vososu.site')     => '.vososu.site',
			default                                  => null,
		};

		if ($suffix === null) {
			return;
		}

		$subdomain = substr(
			string: $host,
			offset: 0,
			length: -strlen($suffix),
		);
		if (
			preg_match(
				pattern: '/^[a-z0-9_.-]+$/',
				subject: $subdomain,
			) !== 1
		) {
			throw new NotFoundHttpException(
				message: sprintf(
					'Tenant [%s] was not found.',
					$subdomain,
				),
			);
		}

		$tournament = $this->repository->findActiveInternalForSubdomain(subdomain: $subdomain);
		if ($tournament === null) {
			throw new NotFoundHttpException(
				message: sprintf(
					'Tenant [%s] was not found.',
					$subdomain,
				),
			);
		}

		$schema = $this->context->setTenant(tournament: $tournament);
		$this->connection->executeStatement(
			sql: sprintf(
				'SET search_path TO "%s"',
				$schema,
			),
		);
	}
}
