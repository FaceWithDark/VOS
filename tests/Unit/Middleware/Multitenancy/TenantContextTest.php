<?php

declare(strict_types=1);

namespace App\Tests\Unit\Middleware\Multitenancy;

// @mago-format-ignore-start


/// --- Main namespaces --- ///
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;


/// --- Type hint namespaces --- ///


/// --- Internal namespaces --- ///
use App\Entity\Abstract\TournamentAbstract;
use App\Entity\Catalog\TournamentEntity;
use App\Middleware\Multitenancy\TenantContext;


// @mago-format-ignore-end
#[CoversClass(TenantContext::class)]
#[UsesClass(TournamentEntity::class)]
#[UsesClass(TournamentAbstract::class)]
final class TenantContextTest extends TestCase
{
	/** Covers: test clears and resets tenant state. */
	#[Test]
	public function testClearsAndResetsTenantState(): void
	{
		$context    = new TenantContext();
		$tournament = new TournamentEntity();
		$tournament->setName(name: 'VOT6');
		$context->setTenant(tournament: $tournament);

		$context->clear();

		self::assertFalse($context->hasTenant());
		self::assertNull($context->getSchemaName());
		self::assertNull($context->getTournament());

		$context->setTenant(tournament: $tournament);
		$context->reset();

		self::assertFalse($context->hasTenant());
		self::assertNull($context->getSchemaName());
	}

	/**
	 * Covers: test set tenant derives schema and stores metadata.
	 * @mago-expect lint:literal-named-argument
	 */
	#[Test]
	public function testSetTenantDerivesSchemaAndStoresMetadata(): void
	{
		$context    = new TenantContext();
		$tournament = new TournamentEntity();
		$tournament->setName(name: 'VOT6');

		$schema = $context->setTenant(tournament: $tournament);

		self::assertSame('vot6_tenant', $schema);
		self::assertTrue($context->hasTenant());
		self::assertSame('vot6_tenant', $context->getSchemaName());
		self::assertSame($tournament, $context->getTournament());
	}

	/**
	 * Covers: test set tenant normalises dotted tournament names.
	 * @mago-expect lint:literal-named-argument
	 */
	#[Test]
	public function testSetTenantNormalisesDottedTournamentNames(): void
	{
		$context    = new TenantContext();
		$tournament = new TournamentEntity();
		$tournament->setName(name: 'VOT5.5');

		self::assertSame(
			'vot5_5_tenant',
			$context->setTenant(tournament: $tournament),
		);
	}

	/**
	 * Covers: test set tenant rejects invalid schema names.
	 * @mago-expect lint:literal-named-argument
	 */
	#[Test]
	public function testSetTenantRejectsInvalidSchemaNames(): void
	{
		$context    = new TenantContext();
		$tournament = new TournamentEntity();
		$tournament->setName(name: 'bad-name');

		$this->expectException(LogicException::class);
		$this->expectExceptionMessageIs('Invalid tenant schema [bad-name_tenant].');

		$context->setTenant(tournament: $tournament);
	}

	/** Covers: test starts empty. */
	#[Test]
	public function testStartsEmpty(): void
	{
		$context = new TenantContext();

		self::assertFalse($context->hasTenant());
		self::assertNull($context->getSchemaName());
		self::assertNull($context->getTournament());
	}
}
