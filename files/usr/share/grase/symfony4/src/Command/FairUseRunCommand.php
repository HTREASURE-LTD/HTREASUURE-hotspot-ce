<?php

namespace App\Command;

use App\Network\FairUse;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Fair use, once a minute from cron: sample usage, slow heavy users, restore speeds
 */
#[AsCommand(name: 'grase:fair-use:run', description: 'Slow customers over the fair-use allowance and restore speeds when the time is up')]
class FairUseRunCommand extends Command
{
    public function __construct(private readonly FairUse $fairUse)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $stats = $this->fairUse->run();
        if (null === $stats) {
            $output->writeln('<error>Could not read the sessions from CoovaChilli (sudo chilli_query)</error>');

            return Command::FAILURE;
        }
        $output->writeln(sprintf('%d sessions, %d slowed, %d restored%s', $stats['sessions'], $stats['slowed'], $stats['restored'],
            null === $stats['busy'] ? '' : ($stats['busy'] ? ', line busy' : ', line not busy')), OutputInterface::VERBOSITY_VERBOSE);

        return Command::SUCCESS;
    }
}
