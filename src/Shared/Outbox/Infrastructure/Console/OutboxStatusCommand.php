<?php

declare(strict_types=1);

namespace App\Shared\Outbox\Infrastructure\Console;

use DateTimeZone;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:outbox:status', description: 'Show aggregate outbox job and lease health without tenant data.')]
final class OutboxStatusCommand extends Command
{
    public function __construct(private readonly Connection $connection, private readonly ClockInterface $clock)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
        $nowSql = $now->format('Y-m-d H:i:s.u');
        try {
            $counts = $this->connection->fetchAllKeyValue('SELECT status, COUNT(*) FROM async_job GROUP BY status');
            $expiredLeases = (int) $this->connection->fetchOne(
                "SELECT COUNT(*) FROM async_job WHERE status = 'processing' AND lease_until <= ?",
                [$nowSql],
            );
            $stalePending = (int) $this->connection->fetchOne(<<<'SQL'
                SELECT COUNT(*)
                FROM async_job AS job
                INNER JOIN async_outbox AS outbox ON outbox.tenant_id = job.tenant_id AND outbox.job_id = job.id
                WHERE job.status = 'pending' AND job.available_at <= ?
                    AND outbox.dispatched_at IS NOT NULL
                    AND outbox.dispatched_at <= DATE_SUB(?, INTERVAL 5 MINUTE)
                SQL, [$nowSql, $nowSql]);
        } catch (\Doctrine\DBAL\Exception) {
            if ($input->getOption('format') === 'json') {
                $output->writeln(json_encode([
                    'status' => 'degraded',
                    'checkedAt' => $now->format('Y-m-d\\TH:i:s.u\\Z'),
                    'error' => 'database_unavailable',
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            } else {
                $io->error('Der Outbox-Status ist derzeit nicht verfügbar.');
            }

            return Command::FAILURE;
        }

        $jobCounts = [
            'pending' => (int) ($counts['pending'] ?? 0),
            'processing' => (int) ($counts['processing'] ?? 0),
            'completed' => (int) ($counts['completed'] ?? 0),
            'failed' => (int) ($counts['failed'] ?? 0),
        ];
        $healthy = $jobCounts['failed'] === 0 && $expiredLeases === 0 && $stalePending === 0;

        if ($input->getOption('format') === 'json') {
            $output->writeln(json_encode([
                'status' => $healthy ? 'ok' : 'degraded',
                'checkedAt' => $now->format('Y-m-d\\TH:i:s.u\\Z'),
                'jobs' => $jobCounts,
                'expiredLeases' => $expiredLeases,
                'stalePending' => $stalePending,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

            return $healthy ? Command::SUCCESS : Command::FAILURE;
        }

        $io->table(['Kennzahl', 'Wert'], [
            ['Ausstehend', $jobCounts['pending']],
            ['In Bearbeitung', $jobCounts['processing']],
            ['Abgeschlossen', $jobCounts['completed']],
            ['Fehlgeschlagen', $jobCounts['failed']],
            ['Abgelaufene Leases', $expiredLeases],
            ['Erneut zuzustellende Aufträge', $stalePending],
        ]);

        return $healthy ? Command::SUCCESS : Command::FAILURE;
    }

    protected function configure(): void
    {
        $this->addOption('format', null, InputOption::VALUE_REQUIRED, 'Output format: table or json.', 'table');
    }
}
