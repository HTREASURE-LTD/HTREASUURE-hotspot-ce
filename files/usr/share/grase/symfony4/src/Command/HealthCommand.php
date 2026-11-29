<?php

namespace App\Command;

use App\Health\HealthChecks;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Print the health checks; exit code 1 when something needs attention (for
 * monitoring or a cron job that mails its output)
 */
#[AsCommand(name: 'grase:health', description: 'Check services, disk space, backups and payments')]
class HealthCommand extends Command
{
    public function __construct(private readonly HealthChecks $checks, private readonly TranslatorInterface $translator)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $problems = 0;
        foreach ($this->checks->run(false) as $check) {
            $text = $this->translator->trans($check['key'], $check['params']);
            $mark = ['ok' => '<info>OK</info>     ', 'warning' => '<comment>WARNING</comment>', 'danger' => '<error>PROBLEM</error>'][$check['level']];
            $io->writeln("$mark $text");
            $problems += HealthChecks::OK !== $check['level'] ? 1 : 0;
        }

        return 0 === $problems ? Command::SUCCESS : Command::FAILURE;
    }
}
