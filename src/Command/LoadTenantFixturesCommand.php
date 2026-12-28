<?php

declare(strict_types=1);

namespace App\Command;

// @mago-format-ignore-start


/// --- Main namespaces --- ///
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;


/// --- Type hint namespaces --- ///
use Override;
use function is_string;
use function preg_match;
use function sprintf;
use function str_replace;
use function strtolower;


/// --- Internal namespaces --- ///
use App\DataFixtures\Tourney\RoleFixture;


// @mago-format-ignore-end
#[AsCommand(
	name: 'tenant:fixtures:load',
	description: 'Load default tenant fixtures into the schema selected by --tenant.',
)]
final class LoadTenantFixturesCommand extends Command
{
	/** Initialises the instance. */
	public function __construct(
		private readonly EntityManagerInterface $entityManager,
		private readonly RoleFixture            $roleFixture,
	) {
		parent::__construct();
	}

	/** Configures the command. */
	#[Override]
	protected function configure(): void
	{
		$this->addOption(
			name: 'tenant',
			shortcut: null,
			mode: InputOption::VALUE_REQUIRED,
			description: 'Tenant to seed, e.g. vot6',
		);
	}

	/** Executes the command. */
	#[Override]
	protected function execute(
		InputInterface  $input,
		OutputInterface $output,
	): int {
		$io = new SymfonyStyle(
			input: $input,
			output: $output,
		);
		$tenant = $input->getOption(name: 'tenant');

		if (!is_string($tenant) || $tenant === '') {
			$io->error(message: 'The --tenant option is required, e.g. --tenant=vot6.');

			return Command::FAILURE;
		}

		$schema = sprintf(
			'%s_tenant',
			str_replace(
				search: '.',
				replace: '_',
				subject: strtolower($tenant),
			),
		);

		if (
			preg_match(
				pattern: '/^[a-z0-9_]+_tenant$/',
				subject: $schema,
			) !== 1
		) {
			$io->error(
				message: sprintf('Invalid tenant [%s].', $tenant),
			);

			return Command::FAILURE;
		}

		$connection = $this->entityManager->getConnection();
		$exists     = $connection->fetchOne(
			query: <<<SQL
				SELECT 1 FROM information_schema.schemata WHERE schema_name = ?
				SQL,
			params: [$schema],
		);

		if ($exists === false || $exists === null) {
			$io->error(
				message: sprintf(
					'Tenant schema [%s] does not exist.',
					$schema,
				),
			);

			return Command::FAILURE;
		}

		$connection->fetchOne(
			query: <<<SQL
				SELECT set_config('search_path', ?, false)
				SQL,
			params: [$schema],
		);

		try {
			$this->roleFixture->load(manager: $this->entityManager);
		} finally {
			$connection->fetchOne(
				query: <<<SQL
					SELECT set_config('search_path', ?, false)
					SQL,
				params: ['public'],
			);
		}

		$io->success(
			message: sprintf(
				'Loaded default roles into [%s].',
				$schema,
			),
		);

		return Command::SUCCESS;
	}
}
