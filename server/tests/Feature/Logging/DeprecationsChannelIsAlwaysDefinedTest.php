<?php

declare(strict_types=1);

namespace Tests\Feature\Logging;

use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Log\LogManager;
use Tests\TestCase;

/**
 * Laravel writes every PHP deprecation to the channel "deprecations". When a server's .env names a channel the file does not define
 * (LOG_DEPRECATIONS_CHANNEL=whatever), the framework found none and answered EACH deprecation with an EMERGENCY line
 * "Log [deprecations] is not defined": two panel pages made 10 000 lines in laravel.log. config/logging.php defines the channel itself now.
 */
final class DeprecationsChannelIsAlwaysDefinedTest extends TestCase
{
    private string $emergency;

    protected function setUp(): void
    {
        parent::setUp();
        $this->emergency = sys_get_temp_dir() . '/deprecations-emergency-' . bin2hex(random_bytes(5)) . '.log';
    }

    protected function tearDown(): void
    {
        @unlink($this->emergency);
        @unlink($this->emergency . '.single');
        putenv('LOG_DEPRECATIONS_CHANNEL');
        unset($_ENV['LOG_DEPRECATIONS_CHANNEL'], $_SERVER['LOG_DEPRECATIONS_CHANNEL']);
        parent::tearDown();
    }

    /** what the framework does for one deprecation, with config/logging.php read under the given LOG_DEPRECATIONS_CHANNEL; returns the emergency log */
    private function deprecationWith(?string $env): string
    {
        if ($env === null) {
            putenv('LOG_DEPRECATIONS_CHANNEL');
            unset($_ENV['LOG_DEPRECATIONS_CHANNEL'], $_SERVER['LOG_DEPRECATIONS_CHANNEL']);
        } else {
            putenv('LOG_DEPRECATIONS_CHANNEL=' . $env);
            $_ENV['LOG_DEPRECATIONS_CHANNEL'] = $_SERVER['LOG_DEPRECATIONS_CHANNEL'] = $env;
        }
        $logging = (static fn () => require base_path('config/logging.php'))();
        $logging['channels']['emergency']['path'] = $this->emergency;
        $logging['channels']['single']['path'] = $this->emergency . '.single';
        config(['logging' => $logging]);

        $ensure = new \ReflectionMethod(HandleExceptions::class, 'ensureDeprecationLoggerIsConfigured');
        $ensure->invoke(new HandleExceptions());
        (new LogManager($this->app))->channel('deprecations')->warning('preg_match(): Passing null to parameter #2 ($subject) of type string is deprecated in vendor/x.php on line 1');

        return is_file($this->emergency) ? (string) file_get_contents($this->emergency) : '';
    }

    /** @return array<string, array{0: ?string}> */
    public static function envs(): array
    {
        return [
            'not set' => [null],
            'set to nothing' => [''],
            'a channel the file does not define' => ['deprecations'],
            'any other unknown name' => ['somewhere-else'],
            'a channel the file defines' => ['single'],
        ];
    }

    /** @dataProvider envs */
    public function test_a_deprecation_never_writes_an_emergency_line(?string $env): void
    {
        $this->assertSame('', $this->deprecationWith($env));
    }
}
