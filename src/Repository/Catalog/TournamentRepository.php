<?php

declare(strict_types=1);

namespace App\Repository\Catalog;

// @mago-format-ignore-start


/// --- Main namespaces --- ///
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;


/// --- Type hint namespaces --- ///
use function str_replace;
use function strtolower;


/// --- Internal namespaces --- ///
use App\Entity\Catalog\TournamentEntity;


// @mago-format-ignore-end
/**
 * @extends ServiceEntityRepository<TournamentEntity>
 */
class TournamentRepository extends ServiceEntityRepository
{
	/** Initialises the instance. */
	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct(
			registry: $registry,
			entityClass: TournamentEntity::class,
		);
	}

	/** Finds an active internal tournament by its subdomain name. */
	public function findActiveInternalForSubdomain(string $subdomain): ?TournamentEntity
	{
		$normalised = strtolower($subdomain);
		$candidates = [$normalised];
		$dotted     = str_replace(
			search: '_',
			replace: '.',
			subject: $normalised,
		);

		if ($dotted !== $normalised) {
			$candidates[] = $dotted;
		}

		$nameCondition = <<<SQL
			LOWER(tournament.name) IN (:names)
			SQL;
		$statusCondition = <<<SQL
			tournament.status = :status
			SQL;
		$tenantModeCondition = <<<SQL
			tournament.tenantMode = :tenantMode
			SQL;

		$result = $this->createQueryBuilder(alias: 'tournament')
			->andWhere($nameCondition)
			->andWhere($statusCondition)
			->andWhere($tenantModeCondition)
			->setParameter(key: 'names', value: $candidates)
			->setParameter(key: 'status', value: true)
			->setParameter(key: 'tenantMode', value: 'internal')
			->setMaxResults(maxResults: 1)
			->getQuery()
			->getOneOrNullResult();

		return $result instanceof TournamentEntity ? $result : null;
	}

	/** Remove. */
	public function remove(TournamentEntity $entity): void
	{
		$this->getEntityManager()->remove(object: $entity);
		$this->getEntityManager()->flush();
	}

	/** Save. */
	public function save(TournamentEntity $entity): void
	{
		$this->getEntityManager()->persist(object: $entity);
		$this->getEntityManager()->flush();
	}
}
