<?php

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * One-off, idempotent upgrade of the migrations metadata table from
 * doctrine/migrations 1.x/2.x format (bare "20191004103642" versions, one
 * column) to the 3.x format ("DoctrineMigrations\Version20191004103642",
 * executed_at, execution_time).
 *
 * Without this, an upgraded install would believe no migration had run and
 * would try to re-run every migration against a live database.
 */
#[AsCommand(name: 'grase:db:upgrade-migration-metadata', description: 'Upgrade migration metadata from doctrine/migrations 1.x/2.x format (safe to run repeatedly)')]
class UpgradeMigrationMetadataCommand extends Command
{
    private const TABLE = 'migration_versions';
    private const PREFIX = 'DoctrineMigrations\\Version';

    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $schemaManager = $this->connection->createSchemaManager();

        if (!$schemaManager->tablesExist([self::TABLE])) {
            $io->note('No ' . self::TABLE . ' table: nothing to upgrade.');

            return Command::SUCCESS;
        }

        $legacy = $this->connection->fetchFirstColumn(
            'SELECT version FROM ' . self::TABLE . ' WHERE version NOT LIKE ?',
            ['%\\\\%']
        );
        if ($legacy) {
            $this->connection->transactional(function (Connection $connection) use ($legacy): void {
                foreach ($legacy as $version) {
                    if (!preg_match('/^\d{14}$/', (string) $version)) {
                        throw new \RuntimeException(sprintf('Unexpected migration version "%s"', $version));
                    }
                    $connection->update(self::TABLE, ['version' => self::PREFIX . $version], ['version' => $version]);
                }
            });
            $io->success(sprintf('Converted %d migration version(s) to doctrine/migrations 3 format.', \count($legacy)));
        } else {
            $io->note('Migration versions already in doctrine/migrations 3 format.');
        }

        // Add executed_at / execution_time columns if missing
        return $this->getApplication()->find('doctrine:migrations:sync-metadata-storage')
            ->run(new ArrayInput([]), $output);
    }
}
