<?php

declare(strict_types=1);

namespace App\Middleware\Multitenancy;

// @mago-format-ignore-start


/// --- Main namespaces --- ///
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;


/// --- Type hint namespaces --- ///
use Override;


/// --- Internal namespaces --- ///


// @mago-format-ignore-end
final readonly class TenantConnectionMiddleware implements Middleware
{
	/** Initialises the instance. */
	public function __construct(
		private TenantContext $context,
	) {}

	/** Wraps the driver so new connections inherit the tenant search path. */
	#[Override]
	public function wrap(Driver $driver): Driver
	{
		return new TenantDriver(
			wrappedDriver: $driver,
			context: $this->context,
		);
	}
}
