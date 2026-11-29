<?php

namespace App\Command;

use App\Report\DailyEmail;
use App\Util\OpeningHours;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Send the daily sales email when it is due (cron, every few minutes), or now
 */
#[AsCommand(name: 'grase:daily-email:send', description: 'Send the daily sales email when it is due (or now with --now)')]
class DailyEmailSendCommand extends Command
{
    public function __construct(private readonly DailyEmail $dailyEmail)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('now', null, InputOption::VALUE_NONE, 'Send now, whatever the time (does not count as today\'s email)')
            ->addOption('date', null, InputOption::VALUE_REQUIRED, 'With --now: the day to report on (YYYY-MM-DD), default today');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $now = OpeningHours::serverNow();
        if ($input->getOption('now')) {
            $day = $now;
            if (null !== $input->getOption('date')) {
                $day = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $input->getOption('date'), $now->getTimezone());
                if (false === $day) {
                    $output->writeln('<error>--date must be YYYY-MM-DD</error>');

                    return Command::INVALID;
                }
            }
            $error = $this->dailyEmail->send($day);
        } elseif ($this->dailyEmail->isDue($now)) {
            $error = $this->dailyEmail->send($now, null, true);
        } else {
            $output->writeln('Not due', OutputInterface::VERBOSITY_VERBOSE);

            return Command::SUCCESS;
        }
        if (null !== $error) {
            $output->writeln('<error>Not sent: ' . $error . '</error>');

            return Command::FAILURE;
        }
        $output->writeln('Sent');

        return Command::SUCCESS;
    }
}
