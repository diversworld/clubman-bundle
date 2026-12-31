<?php

declare(strict_types=1);

namespace App\Shared\Outbox\Infrastructure\Console;

use DateTimeZone;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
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
        $counts = $this->connection->fetchAllKeyValue('SELECT status, COUNT(*) FROM async_job GROUP BY status');
        $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
        $expiredLeases = (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM async_job WHERE status = 'processing' AND lease_until <= ?",
            [$now],
        );
        $stalePending = (int) $this->connection->fetchOne(<<<'SQL'
            SELECT COUNT(*)
            FROM async_job AS job
            INNER JOIN async_outbox AS outbox ON outbox.tenant_id = job.tenant_id AND outbox.job_id = job.id
            WHERE job.status = 'pending' AND job.available_at <= ?
                AND outbox.dispatched_at IS NOT NULL
                AND outbox.dispatched_at <= DATE_SUB(?, INTERVAL 5 MINUTE)
            SQL, [$now, $now]);

        $io->table(['Kennzahl', 'Wert'], [
            ['Ausstehend', (int) ($counts['pending'] ?? 0)],
            ['In Bearbeitung', (int) ($counts['processing'] ?? 0)],
            ['Abgeschlossen', (int) ($counts['completed'] ?? 0)],
            ['Fehlgeschlagen', (int) ($counts['failed'] ?? 0)],
            ['Abgelaufene Leases', $expiredLeases],
            ['Erneut zuzustellende Aufträge', $stalePending],
        ]);

        return Command::SUCCESS;
    }
}
