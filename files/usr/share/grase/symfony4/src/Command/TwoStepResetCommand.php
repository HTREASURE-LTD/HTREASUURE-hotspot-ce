<?php

namespace App\Command;

use App\Security\TwoStep;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Last resort when nobody can pass two-step login any more (lost phones and
 * recovery codes): run on the server, which already needs root access.
 */
#[AsCommand(name: 'grase:two-step:reset', description: 'Turn off two-step login for a staff account')]
class TwoStepResetCommand extends Command
{
    public function __construct(private readonly TwoStep $twoStep)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('username', InputArgument::REQUIRED, 'Staff account');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $username = (string) $input->getArgument('username');
        if (!$this->twoStep->isEnabled($username)) {
            $io->warning("Two-step login is not on for '$username'.");

            return Command::FAILURE;
        }
        $this->twoStep->disable($username, 'console');
        $io->success("Two-step login turned off for '$username'. They can log in with their password and set it up again.");

        return Command::SUCCESS;
    }
}
