<?php

declare(strict_types=1);

namespace App\Shared\Outbox\Infrastructure\Console;

use App\Shared\Outbox\Application\OutboxRelay;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:outbox:relay', description: 'Relay due tenant-bound outbox jobs to Messenger.')]
final class OutboxRelayCommand extends Command
{
    public function __construct(private readonly OutboxRelay $relay)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum number of jobs to relay', '100');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $limit = filter_var($input->getOption('limit'), FILTER_VALIDATE_INT);
        if (!is_int($limit) || $limit < 1 || $limit > 1000) {
            (new SymfonyStyle($input, $output))->error('The limit must be an integer between 1 and 1000.');

            return Command::INVALID;
        }

        $count = $this->relay->relay($limit);
        (new SymfonyStyle($input, $output))->success(sprintf('%d outbox job(s) relayed.', $count));

        return Command::SUCCESS;
    }
}
