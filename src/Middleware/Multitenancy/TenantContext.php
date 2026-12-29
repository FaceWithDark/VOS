<?php

declare(strict_types=1);

namespace App\Middleware\Multitenancy;

// @mago-format-ignore-start


/// --- Main namespaces --- ///
use LogicException;
use Symfony\Contracts\Service\ResetInterface;


/// --- Type hint namespaces --- ///
use function preg_match;
use function sprintf;
use function str_replace;
use function strtolower;
use Override;


/// --- Internal namespaces --- ///
use App\Entity\Catalog\TournamentEntity;


// @mago-format-ignore-end
final class TenantContext implements ResetInterface
{
	/** Tournament metadata. */
	private ?TournamentEntity $tournament = null;
	/** Resolved schema name. */
	private ?string $schemaName = null;

	/** Clears the resolved tenant. */
	public function clear(): void
	{
		$this->tournament = null;
		$this->schemaName = null;
	}

	/** Gets the resolved schema name. */
	public function getSchemaName(): ?string
	{
		return $this->schemaName;
	}

	/** Gets the resolved tournament metadata. */
	public function getTournament(): ?TournamentEntity
	{
		return $this->tournament;
	}

	/** Checks whether a tenant is resolved. */
	public function hasTenant(): bool
	{
		return $this->schemaName !== null;
	}

	/** Resets the context between requests. */
	#[Override]
	public function reset(): void
	{
		$this->clear();
	}

	/** Resolves a tenant and returns its schema name. */
	public function setTenant(TournamentEntity $tournament): string
	{
		$schema =
			strtolower(
				str_replace(
					search: '.',
					replace: '_',
					subject: $tournament->getName(),
				),
			) . '_tenant';

		if (
			preg_match(
				pattern: '/^[a-z0-9_]+_tenant$/',
				subject: $schema,
			) !== 1
		) {
			throw new LogicException(
				message: sprintf(
					'Invalid tenant schema [%s].',
					$schema,
				),
			);
		}

		$this->tournament = $tournament;
		$this->schemaName = $schema;

		return $schema;
	}
}
