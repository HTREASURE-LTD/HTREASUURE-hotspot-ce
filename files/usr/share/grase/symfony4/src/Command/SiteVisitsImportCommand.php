<?php

namespace App\Command;

use App\Network\SiteVisits;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Read dnsmasq query log lines on stdin and record them as site visits, then
 * delete visits older than the retention period. Run every minute by
 * /usr/local/sbin/ht-hotspot-site-visits (cron), which feeds only new lines.
 */
#[AsCommand(name: 'grase:site-visits:import', description: 'Record site visits from dnsmasq log lines on stdin')]
class SiteVisitsImportCommand extends Command
{
    public function __construct(private readonly SiteVisits $visits)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $stdin = fopen('php://stdin', 'r');
        $lines = (static function () use ($stdin): \Generator {
            while (false !== ($line = fgets($stdin))) {
                yield $line;
            }
        })();
        $stats = $this->visits->import($lines);
        $purged = $this->visits->purge();
        $output->writeln(sprintf(
            'site visits: %d lines, %d recorded, %d not logged in, %d expired rows deleted',
            $stats['lines'], $stats['recorded'], $stats['anonymous'], $purged
        ), OutputInterface::VERBOSITY_VERBOSE);

        return Command::SUCCESS;
    }
}
