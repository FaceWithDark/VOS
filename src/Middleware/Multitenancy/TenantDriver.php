<?php

declare(strict_types=1);

namespace App\Middleware\Multitenancy;

// @mago-format-ignore-start


/// --- Main namespaces --- ///
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use SensitiveParameter;


/// --- Type hint namespaces --- ///
use function sprintf;
use Override;


/// --- Internal namespaces --- ///


// @mago-format-ignore-end
final class TenantDriver extends AbstractDriverMiddleware
{
	/** Initialises the instance. */
	public function __construct(
		Driver                         $wrappedDriver,
		private readonly TenantContext $context,
	) {
		parent::__construct(wrappedDriver: $wrappedDriver);
	}

	/** Applies the resolved tenant schema when a connection is opened. */
	#[Override]
	public function connect(#[SensitiveParameter] array $params): DriverConnection
	{
		$connection = parent::connect(params: $params);
		$schema     = $this->context->getSchemaName();

		if ($schema !== null) {
			$connection->exec(sql: sprintf(
				'SET search_path TO "%s"',
				$schema,
			));
		}

		return $connection;
	}
}
