<?php

declare(strict_types=1);

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Process\Process;

require dirname(__DIR__) . '/vendor/autoload.php';

if (getenv('APP_ENV') !== 'test' || getenv('DDEV_PROJECT') !== 'clubman') {
    throw new RuntimeException('Run this test in the clubman DDEV web container with APP_ENV=test.');
}

$schema = $argv[1] ?? '';
if (!preg_match('/\Atest_ev002_upgrade(?:_[a-z0-9]{1,40})?\z/', $schema)) {
    throw new RuntimeException('Provide a dedicated test_ev002_upgrade schema name, optionally with an alphanumeric suffix.');
}

(new Dotenv())->bootEnv(dirname(__DIR__) . '/.env');
$url = $_SERVER['TEST_DATABASE_URL'] ?? '';
if (!is_string($url) || parse_url($url, PHP_URL_HOST) !== 'db' || parse_url($url, PHP_URL_PATH) !== '/test') {
    throw new RuntimeException('The configured test URL must point to the DDEV test schema.');
}

$upgradeUrl = preg_replace('~/test(?=[?#]|$)~', '/' . $schema, $url, 1, $replacements);
if (!is_string($upgradeUrl) || $replacements !== 1) {
    throw new RuntimeException('Unable to construct the dedicated upgrade-test URL.');
}

$params = (new DsnParser(['mysql' => 'pdo_mysql']))->parse($upgradeUrl);
$connection = DriverManager::getConnection($params);
if ($connection->fetchOne('SELECT DATABASE()') !== $schema
    || (!str_contains((string) $connection->fetchOne('SELECT VERSION()'), 'MariaDB')
        && !str_starts_with((string) $connection->fetchOne('SELECT VERSION()'), '8.4.'))
    || (int) $connection->fetchOne('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()') !== 0
) {
    throw new RuntimeException('The dedicated MariaDB upgrade-test schema must exist and be empty.');
}

$run = static function (array $arguments) use ($upgradeUrl): string {
    $process = new Process(
        [PHP_BINARY, 'bin/console', ...$arguments, '--env=test', '--no-ansi'],
        dirname(__DIR__),
        ['APP_ENV' => 'test', 'TEST_DATABASE_URL' => $upgradeUrl],
        timeout: 120,
    );
    $process->mustRun();

    return $process->getOutput() . $process->getErrorOutput();
};

$target = $run(['doctrine:query:sql', "SELECT IF(DATABASE() = '$schema' AND (VERSION() LIKE '%MariaDB%' OR VERSION() LIKE '8.4.%'), 'verified_upgrade_target', 'wrong_target') AS target"]);
if (!str_contains($target, 'verified_upgrade_target')) {
    throw new RuntimeException('The Symfony migration connection does not target the upgrade-test schema.');
}

$run(['doctrine:migrations:migrate', 'DoctrineMigrations\\Version20261228173000', '--no-interaction']);

$timestamp = '2025-01-02 03:04:05.123456';
$accountId = hex2bin('00000000000000000000000000000001');
$connection->insert('identity_account', [
    'id' => $accountId,
    'issuer' => 'https://identity.example.test',
    'subject' => 'synthetic-upgrade-test',
    'created_at' => $timestamp,
    'updated_at' => $timestamp,
]);

foreach ([1, 2] as $index) {
    $tenantId = hex2bin(sprintf('%032x', 10 + $index));
    $connection->insert('tenant', [
        'id' => $tenantId,
        'slug' => 'synthetic-upgrade-' . $index,
        'name' => 'Synthetic upgrade club ' . $index,
        'created_at' => $timestamp,
        'updated_at' => $timestamp,
    ]);
    $connection->insert('tenant_account', [
        'id' => hex2bin(sprintf('%032x', 20 + $index)),
        'tenant_id' => $tenantId,
        'account_id' => $accountId,
        'status' => 'active',
        'valid_from' => '2025-01-01',
        'created_at' => $timestamp,
        'updated_at' => $timestamp,
    ]);
    $connection->insert('tenant_account_role', [
        'id' => hex2bin(sprintf('%032x', 30 + $index)),
        'tenant_id' => $tenantId,
        'account_id' => $accountId,
        'role_code' => 'club_admin',
        'valid_from' => '2025-01-01',
        'created_at' => $timestamp,
        'updated_at' => $timestamp,
    ]);
    $connection->insert('organization_unit', [
        'id' => hex2bin(sprintf('%032x', 40 + $index)),
        'tenant_id' => $tenantId,
        'name' => 'Synthetic unit ' . $index,
        'created_at' => $timestamp,
        'updated_at' => $timestamp,
    ]);
}

$snapshots = [];
foreach (['tenant', 'identity_account', 'tenant_account', 'tenant_account_role', 'organization_unit'] as $table) {
    $snapshots[$table] = $connection->fetchAllAssociative('SELECT * FROM ' . $table . ' ORDER BY id');
}

$run(['doctrine:migrations:migrate', 'DoctrineMigrations\\Version20261229170600', '--no-interaction']);

foreach ($snapshots as $table => $before) {
    if ($before !== $connection->fetchAllAssociative('SELECT * FROM ' . $table . ' ORDER BY id')) {
        throw new RuntimeException('Existing synthetic data changed in ' . $table . '.');
    }
}

$settings = $connection->fetchAllAssociative(<<<'SQL'
    SELECT HEX(settings.id) AS settings_id, HEX(tenant.id) AS tenant_id,
        settings.time_zone, settings.currency, settings.fiscal_year_start_month,
        settings.fiscal_year_start_day, settings.created_at, settings.updated_at, settings.row_version
    FROM tenant
    LEFT JOIN tenant_settings AS settings ON settings.tenant_id = tenant.id
    ORDER BY tenant.id
    SQL);

if (count($settings) !== 2 || count(array_unique(array_column($settings, 'settings_id'))) !== 2) {
    throw new RuntimeException('Expected one uniquely identified settings row for each of the two clubs.');
}
foreach ($settings as $row) {
    if ($row['settings_id'] === null || $row['time_zone'] !== null || $row['currency'] !== null
        || $row['fiscal_year_start_month'] !== null || $row['fiscal_year_start_day'] !== null
        || $row['created_at'] !== $timestamp || $row['updated_at'] !== $timestamp || (int) $row['row_version'] !== 1
    ) {
        throw new RuntimeException('A backfilled settings row does not preserve the expected defaults and timestamps.');
    }
}

fwrite(STDOUT, "EV-002 upgrade rehearsal passed: two existing clubs, related records and settings backfill verified.\n");