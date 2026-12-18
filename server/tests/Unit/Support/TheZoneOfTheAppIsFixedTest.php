<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use PHPUnit\Framework\TestCase;

/**
 * The product has no time zone of its own: a day starts at 00:00 GMT on every server, so config/app.php fixes the zone and an
 * APP_TIMEZONE in an .env or in the environment of the container is not read. Reads the config file itself (not the booted application, which
 * the test environment may already have bent), with the variable set to a zone that is not GMT.
 */
final class TheZoneOfTheAppIsFixedTest extends TestCase
{
    private ?string $kept = null;

    protected function setUp(): void
    {
        parent::setUp();
        $env = getenv('APP_TIMEZONE');
        $this->kept = $env === false ? null : $env;
    }

    protected function tearDown(): void
    {
        $this->kept === null ? putenv('APP_TIMEZONE') : putenv('APP_TIMEZONE=' . $this->kept);
        unset($_ENV['APP_TIMEZONE'], $_SERVER['APP_TIMEZONE']);
        parent::tearDown();
    }

    private function zone(): string
    {
        $config = require dirname(__DIR__, 3) . '/config/app.php';

        return (string) $config['timezone'];
    }

    public function test_the_zone_is_utc_whatever_the_environment_says(): void
    {
        foreach (['Asia/Dubai', 'America/New_York', 'Asia/Riyadh', 'not a zone', ''] as $zone) {
            putenv('APP_TIMEZONE=' . $zone);
            $_ENV['APP_TIMEZONE'] = $zone;
            $_SERVER['APP_TIMEZONE'] = $zone;

            $this->assertSame('UTC', $this->zone(), "APP_TIMEZONE={$zone} must not move the zone");
        }
    }

    public function test_no_file_of_the_application_reads_the_variable(): void
    {
        $hits = [];
        foreach (['app', 'config', 'bootstrap', 'routes'] as $top) {
            $dir = dirname(__DIR__, 3) . '/' . $top;
            if (! is_dir($dir)) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (str_ends_with($file->getPathname(), '.php') && preg_match('/env\(\s*[\'"]APP_TIMEZONE[\'"]/', (string) file_get_contents($file->getPathname())) === 1) {
                    $hits[] = substr(str_replace('\\', '/', $file->getPathname()), strlen(dirname(__DIR__, 3)) + 1);
                }
            }
        }

        $this->assertSame([], $hits, 'a file reads APP_TIMEZONE: the zone is fixed in config/app.php');
    }
}
