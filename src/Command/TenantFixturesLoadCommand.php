<?php

declare(strict_types=1);

namespace App\Command;

// @mago-format-ignore-start


/// --- Main namespaces --- ///
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;


/// --- Type hint namespaces --- ///
use function in_array;
use function is_string;
use function preg_match;
use function sprintf;
use function str_replace;
use function strtolower;
use function strtoupper;
use function trim;
use Override;


/// --- Internal namespaces --- ///
use App\DataFixtures\Tourney\RoleFixture;
use App\Service\Multitenancy\TenantExternalRegistrar;


// @mago-format-ignore-end
#[AsCommand(
	name: 'tenant:fixtures:load',
	description: 'Load default tenant fixtures or register an external tenant catalog.',
)]
final class TenantFixturesLoadCommand extends Command
{
	/** Initialises the instance. */
	public function __construct(
		private readonly EntityManagerInterface  $entityManager,
		private readonly RoleFixture             $roleFixture,
		private readonly TenantExternalRegistrar $externalRegistrar,
	) {
		parent::__construct();
	}

	/** Configures the command. */
	#[Override]
	protected function configure(): void
	{
		$this->addOption(
			name: 'mode',
			shortcut: null,
			mode: InputOption::VALUE_REQUIRED,
			description: 'Tenant mode: internal or external',
		);
		$this->addOption(
			name: 'tenant',
			shortcut: null,
			mode: InputOption::VALUE_REQUIRED,
			description: 'Tenant name, e.g. vot6 or IGTS25',
		);
		$this->addOption(
			name: 'group',
			shortcut: null,
			mode: InputOption::VALUE_REQUIRED,
			description: 'Group catalog, e.g. igts',
		);
		$this->addOption(
			name: 'description',
			shortcut: null,
			mode: InputOption::VALUE_REQUIRED,
			description: 'Optional external tournament description',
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
		$mode = $input->getOption(name: 'mode');
		if (!is_string($mode) || !in_array($mode, ['internal', 'external'], strict: true)) {
			$io->error(
				message: sprintf(
					'Invalid tenant mode [%s]; expected internal or external.',
					is_string($mode) ? $mode : '',
				),
			);

			return Command::FAILURE;
		}

		$tenant = $input->getOption(name: 'tenant');
		if (!is_string($tenant) || trim($tenant) === '') {
			$io->error(message: 'The --tenant option is required, e.g. --tenant=vot6.');

			return Command::FAILURE;
		}

		$group = $input->getOption(name: 'group');
		if (!is_string($group) || trim($group) === '') {
			$io->error(message: 'The --group option is required, e.g. --group=igts.');

			return Command::FAILURE;
		}

		$tenant = trim($tenant);
		$group  = trim($group);
		if ($mode === 'external') {
			try {
				$groupCatalogSchema = $this->externalRegistrar->register(
					tenant: $tenant,
					group: $group,
					descriptionOption: $input->getOption(name: 'description'),
				);
			} catch (LogicException $exception) {
				$io->error(message: $exception->getMessage());

				return Command::FAILURE;
			}

			$io->success(
				message: sprintf(
					'Registered external tenant [%s] in group catalog [%s].',
					strtoupper($tenant),
					$groupCatalogSchema,
				),
			);

			return Command::SUCCESS;
		}

		return $this->loadInternalFixtures(io: $io, tenant: $tenant);
	}

	/** Seeds the default tenant fixtures into an internal tenant schema. */
	private function loadInternalFixtures(SymfonyStyle $io, string $tenant): int
	{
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
			$io->error(message: sprintf('Invalid tenant [%s].', $tenant));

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
