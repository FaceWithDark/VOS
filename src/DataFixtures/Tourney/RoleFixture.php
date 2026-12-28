<?php

declare(strict_types=1);

namespace App\DataFixtures\Tourney;

// @mago-format-ignore-start


/// --- Main namespaces --- ///
use Doctrine\Common\DataFixtures\FixtureInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectManager;


/// --- Type hint namespaces --- ///
use DateTimeImmutable;
use DateTimeZone;
use Override;


/// --- Internal namespaces --- ///
use App\Entity\Tourney\Role;


// @mago-format-ignore-end
class RoleFixture implements FixtureInterface
{
	/** @var array<string, string> */
	private array $roles = [
		'Organiser'   => 'can manage their tournament page after register with the org.',
		'Mappooler'   => 'can add/delete beatmaps from a mappool within assigned tournaments.',
		'Customiser'  => 'can add/delete their custom beatmaps in any mappool within assigned tournaments.',
		'Playtester'  => 'can perform the same level of permission as the regular user role. This role created mainly for viewing on staff page.',
		'Referee'     => 'can use our tournament management tools to take control of picked match within assigned tournaments.',
		'Streamer'    => 'can perform the same level of permission as the regular user role. This role created mainly for viewing on staff page.',
		'Commentator' => 'can perform the same level of permission as the regular user role. This role created mainly for viewing on staff page.',
		'Player'      => 'can enrol to any registered tournaments and use tools that are within the level of permission for this role.',
	];

	/** Load. */
	#[Override]
	public function load(ObjectManager $manager): void
	{
		if (!$manager instanceof EntityManagerInterface) {
			return;
		}

		$connection = $manager->getConnection();

		$connection->executeStatement(
			sql: <<<SQL
				TRUNCATE TABLE roles RESTART IDENTITY CASCADE
				SQL,
		);

		foreach ($this->roles as $tourneyRole => $tourneyDescription) {
			$role = new Role();

			$role->setName(name: $tourneyRole);
			$role->setDescription(description: $tourneyDescription);
			$role->setCreateOn(
				createOn: new DateTimeImmutable(
					datetime: 'now',
					timezone: new DateTimeZone(timezone: 'UTC'),
				),
			);

			$manager->persist(object: $role);
		}

		$manager->flush();
		$manager->clear();
	}
}
