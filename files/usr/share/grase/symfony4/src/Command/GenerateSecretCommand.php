<?php

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Writes a unique APP_SECRET to .env.local (used for CSRF tokens, signed URLs,
 * remember-me). Idempotent: an existing secret is kept unless --force is given.
 */
#[AsCommand(name: 'grase:generate-secret', description: 'Generate a unique APP_SECRET in .env.local (run once per install)')]
class GenerateSecretCommand extends Command
{
    public function __construct(private readonly string $projectDir)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('force', null, InputOption::VALUE_NONE, 'Replace an existing secret (logs out all admins)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $file = $this->projectDir . '/.env.local';
        $contents = is_file($file) ? (string) file_get_contents($file) : '';

        if (preg_match('/^APP_SECRET=\S+/m', $contents) && !$input->getOption('force')) {
            $io->note('APP_SECRET already set in .env.local; use --force to rotate it.');

            return Command::SUCCESS;
        }

        $line = 'APP_SECRET=' . bin2hex(random_bytes(32));
        $contents = preg_match('/^APP_SECRET=.*$/m', $contents)
            ? preg_replace('/^APP_SECRET=.*$/m', $line, $contents)
            : rtrim($contents) . ($contents === '' ? '' : "\n") . $line . "\n";

        if (false === file_put_contents($file, $contents, LOCK_EX)) {
            $io->error("Could not write $file");

            return Command::FAILURE;
        }
        @chmod($file, 0640);
        $io->success("Wrote a new APP_SECRET to $file");

        return Command::SUCCESS;
    }
}
