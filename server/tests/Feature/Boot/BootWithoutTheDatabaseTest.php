<?php

declare(strict_types=1);

namespace Tests\Feature\Boot;

use Tests\TestCase;

/**
 * The image build runs `php artisan config:clear` with no database to talk to (the Dockerfiles do, the buyer's `docker compose build` does): a service provider
 * that asks the database while it boots, with no try/catch, stops the build with "Connection refused" (12-03: payment_gateways, ChargingAgents::available() in
 * ChargingAgentsServiceProvider::boot, on every server that builds with the modules in the context). The application boots in a child process against a
 * port nobody listens on, with every module of this tree; it must start.
 */
final class BootWithoutTheDatabaseTest extends TestCase
{
    /** @return array{0: int, 1: string} exit code and the output of an artisan command run against a database that refuses the connection */
    private function artisanWithNoDatabase(string $command, string ...$options): array
    {
        $env = array_merge(getenv() ?: [], [
            'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '1', 'DB_DATABASE' => 'nobody_listens',
            'DB_USERNAME' => 'nobody', 'DB_PASSWORD' => 'nobody',
            'CACHE_DRIVER' => 'file', 'CACHE_STORE' => 'file', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
        ]);
        $process = proc_open(
            [PHP_BINARY, base_path('artisan'), $command, ...$options],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            base_path(),
            $env,
        );
        $this->assertIsResource($process, 'the child process did not start');
        $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $out];
    }

    public function test_the_application_boots_when_the_database_refuses_the_connection(): void
    {
        [$code, $out] = $this->artisanWithNoDatabase('config:clear', '-vvv');

        $asked = array_slice(preg_grep('#Modules/|app/(Providers|Services|Support)/#', explode(PHP_EOL, str_replace('\\', '/', $out))) ?: [], 0, 6);
        $this->assertStringNotContainsString('SQLSTATE', $out, 'a provider asked the database while it booted: ' . implode(PHP_EOL, $asked));
        $this->assertSame(0, $code, $out);
    }

    public function test_the_database_of_the_child_really_refuses_the_connection(): void
    {
        // the control of the test above: a command that does ask the database fails in the same child, so a boot that passes was not a boot that had one to ask
        [$code, $out] = $this->artisanWithNoDatabase('migrate:status');

        $this->assertNotSame(0, $code, 'the child reached a database: the test above proves nothing (exit ' . $code . '): ' . substr($out, 0, 600));
        $this->assertStringContainsString('SQLSTATE', $out);
    }
}
