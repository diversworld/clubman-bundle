<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

require_once dirname(__DIR__, 2).'/bin/percona-test-environment.php';

final class PerconaTestEnvironmentTest extends TestCase
{

    public function testExplicitChildEnvironmentSurvivesDotenvReload(): void
    {
        $environment = preparePerconaProcessEnvironment(
            ['SYMFONY_DOTENV_VARS' => 'DEFAULT_URI,OTHER_SETTING'],
            ['APP_ENV' => 'test', 'DEFAULT_URI' => 'https://test-override.invalid'],
        );
        $process = new Process([
            PHP_BINARY,
            '-r',
            'require "vendor/autoload.php"; (new Symfony\Component\Dotenv\Dotenv())->bootEnv(".env"); print $_SERVER["DEFAULT_URI"];',
        ], dirname(__DIR__, 2), $environment);
        $process->mustRun();

        self::assertSame('https://test-override.invalid', $process->getOutput());
        self::assertStringContainsString('OTHER_SETTING', $environment['SYMFONY_DOTENV_VARS']);
    }
}
