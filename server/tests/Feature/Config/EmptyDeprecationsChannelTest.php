<?php

declare(strict_types=1);

namespace Tests\Feature\Config;

use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Log\LogManager;
use Monolog\Handler\NullHandler;
use Tests\TestCase;

/**
 * appgo-test, 11-04: a PHP deprecation wrote an EMERGENCY line to laravel.log ("Unable to create configured logger. Using emergency logger.",
 * "Log [deprecations] is not defined"). config/logging.php read LOG_DEPRECATIONS_CHANNEL with env()'s default, and that default stands in only
 * for a variable that is NOT SET: a server .env that has the line with nothing after the = (docs/CONFIGURATION.md lists the variable as "empty")
 * gives '', Laravel looks for a channel with that name, finds none and falls back to its emergency logger. An empty value now means what no value means.
 */
final class EmptyDeprecationsChannelTest extends TestCase
{
    /** @var array<string, array{0: mixed, 1: mixed}> what $_ENV and $_SERVER held before the test, by variable */
    private array $held = [];

    protected function setUp(): void
    {
        parent::setUp();

        // the deprecation handler is silent under tests unless the second variable is set
        foreach (['LOG_DEPRECATIONS_CHANNEL' => '', 'LOG_DEPRECATIONS_WHILE_TESTING' => 'true'] as $name => $value) {
            $this->held[$name] = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null];
            $_ENV[$name] = $_SERVER[$name] = $value;
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->held as $name => [$env, $server]) {
            $env === null ? $this->forget($_ENV, $name) : $_ENV[$name] = $env;
            $server === null ? $this->forget($_SERVER, $name) : $_SERVER[$name] = $server;
        }
        parent::tearDown();
    }

    /** @param array<string, mixed> $bag */
    private function forget(array &$bag, string $name): void
    {
        unset($bag[$name]);
    }

    public function test_a_deprecations_variable_that_is_there_but_empty_still_names_a_logger_that_exists(): void
    {
        $this->assertSame('', env('LOG_DEPRECATIONS_CHANNEL'), 'the shape of the server .env: the variable is there, nothing after the =');

        // the configuration the application starts with when it reads that environment
        config(['logging' => require config_path('logging.php')]);
        $logs = $this->app->make(LogManager::class);
        $logs->forgetChannel('deprecations');

        (new HandleExceptions())->handleDeprecationError('a deprecation the application raised', __FILE__, __LINE__);

        $this->assertNotNull(
            config('logging.channels.deprecations'),
            'no channel was found for the deprecation: Laravel wrote it to its emergency logger (Log [deprecations] is not defined)'
        );
        $handlers = $logs->channel('deprecations')->getLogger()->getHandlers();
        $this->assertInstanceOf(NullHandler::class, $handlers[0], 'a deprecation is dropped; it does not write to the log');
    }

    public function test_a_channel_the_environment_names_is_still_used(): void
    {
        $_ENV['LOG_DEPRECATIONS_CHANNEL'] = $_SERVER['LOG_DEPRECATIONS_CHANNEL'] = 'single';

        $this->assertSame('single', (require config_path('logging.php'))['deprecations'], 'a name the operator set is not replaced');
    }
}
