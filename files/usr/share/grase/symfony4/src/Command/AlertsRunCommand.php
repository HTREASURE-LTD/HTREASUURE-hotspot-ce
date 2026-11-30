<?php

namespace App\Command;

use App\Alert\EmailAlerts;
use App\Util\OpeningHours;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Email what has gone wrong (or been fixed) since the last run (cron, every 5 minutes)
 */
#[AsCommand(name: 'grase:alerts:run', description: 'Check for problems and email alerts (Settings > Email alerts)')]
class AlertsRunCommand extends Command
{
    public function __construct(private readonly EmailAlerts $alerts)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = $this->alerts->run(OpeningHours::serverNow());
        $output->writeln(sprintf('new %d, reminders %d, fixed %d', $result['new'], $result['reminders'], $result['fixed']), OutputInterface::VERBOSITY_VERBOSE);
        if (null !== $result['error']) {
            $output->writeln('<error>Alert email not sent: ' . $result['error'] . '</error>');

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
