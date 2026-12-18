<?php

declare(strict_types=1);

namespace Tests\Unit\Deploy;

use PHPUnit\Framework\TestCase;

/**
 * The app container publishes the features' public files when it STARTS (docker/app-entrypoint.sh), because /app/public is neither the
 * image nor a volume: a recreated container started without them (the VIP deploy of 2026-11-30, the events answered 404). A failure to publish
 * is a clear line in the log and the app starts anyway (decision 2026-11-30).
 */
final class AppEntrypointPublishesFeatureAssetsTest extends TestCase
{
    private string $root;

    private string $script;

    protected function setUp(): void
    {
        $this->script = dirname(__DIR__, 3) . '/docker/app-entrypoint.sh';
        $this->root = sys_get_temp_dir() . '/app-entrypoint-' . bin2hex(random_bytes(4));
        mkdir($this->root, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->root . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->root);
    }

    /** a stand-in for artisan: records that it ran and how, then succeeds or fails */
    private function artisan(int $exit, string $says): void
    {
        file_put_contents($this->root . '/artisan', '<?php file_put_contents(__DIR__ . "/ran", implode(" ", array_slice($argv, 1)) . "|" . (getenv("MODULES_STATUSES_FILE") === false ? "unset" : getenv("MODULES_STATUSES_FILE"))); echo ' . var_export($says, true) . '; exit(' . $exit . ');');
    }

    /**
     * @return array{0:int,1:string,2:string,3:int} exit code, stdout, stderr of the script running `echo started` as the container command, and the
     *                                             pid of the script's process
     */
    private function start(array $env = []): array
    {
        $command = 'echo started; echo "$0" > ' . escapeshellarg($this->root . '/command') . '; echo $$ > ' . escapeshellarg($this->root . '/pid')
            . '; echo "${MODULES_STATUSES_FILE-unset}" > ' . escapeshellarg($this->root . '/statuses');
        $proc = proc_open(['sh', $this->script, 'sh', '-c', $command, 'cmd'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env + ['APP_ROOT' => $this->root, 'PATH' => (string) getenv('PATH')]);
        $pid = (int) proc_get_status($proc)['pid'];
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);

        return [proc_close($proc), (string) $out, (string) $err, $pid];
    }

    public function test_it_publishes_the_features_files_then_runs_the_container_command(): void
    {
        $this->assertFileExists($this->script, 'docker/app-entrypoint.sh');
        $this->artisan(0, 'Feature assets published: 3 file(s) written.');

        [$code, $out, $err] = $this->start(['MODULES_STATUSES_FILE' => '/data/statuses.json']);

        $this->assertSame(0, $code, $err);
        $this->assertSame('feature:assets --no-interaction|/data/statuses.json', file_get_contents($this->root . '/ran'), 'feature:assets ran, with the switch file of the storage volume');
        $this->assertStringContainsString('Feature assets published: 3 file(s) written.', $out);
        $this->assertLessThan(strpos($out, 'started'), strpos($out, 'published'), 'published BEFORE the app starts');
        $this->assertFileExists($this->root . '/command', 'the container command still runs (exec "$@")');
        $this->assertSame('/data/statuses.json', trim((string) file_get_contents($this->root . '/statuses')), 'the variable the container sets reaches supervisord as it is');
    }

    public function test_the_container_command_replaces_the_script_so_it_gets_the_signals(): void
    {
        $this->artisan(0, 'ok');

        [$code, , $err, $pid] = $this->start();

        $this->assertSame(0, $code, $err);
        // exec: supervisord takes the script's process (PID 1 in the container) and receives docker stop's SIGTERM; a child would not
        $this->assertSame((string) $pid, trim((string) file_get_contents($this->root . '/pid')), 'the command runs in the process of the script (exec "$@")');
    }

    public function test_a_container_without_the_variable_gets_none(): void
    {
        // some servers set no MODULES_STATUSES_FILE and keep the switches in /app/modules_statuses.json (config/modules.php's default): a default
        // put here would point feature:assets AND Octane at a file that is not there, every feature off
        $this->artisan(0, 'ok');
        [$code, , $err] = $this->start();

        $this->assertSame(0, $code, $err);
        $this->assertSame('feature:assets --no-interaction|unset', file_get_contents($this->root . '/ran'), 'feature:assets reads the switch file from the config, like the app');
        $this->assertSame('unset', trim((string) file_get_contents($this->root . '/statuses')), 'supervisord and Octane start with no MODULES_STATUSES_FILE either');
    }

    public function test_a_failure_to_publish_is_a_clear_error_line_and_the_app_starts_anyway(): void
    {
        $this->artisan(1, 'cannot publish public/events/a.png');

        [$code, $out, $err] = $this->start();

        $this->assertSame(0, $code, 'the app starts anyway');
        $this->assertStringContainsString('started', $out);
        $this->assertStringContainsString('ERROR feature:assets failed', $err);
        $this->assertStringContainsString('cannot publish public/events/a.png', $err, 'the reason is in the log');
    }

    public function test_a_publish_that_times_out_is_an_error_line_and_the_app_starts_anyway(): void
    {
        $this->artisan(124, 'still hashing');

        [$code, $out, $err] = $this->start();

        $this->assertSame(0, $code, 'the app starts anyway');
        $this->assertStringContainsString('started', $out);
        $this->assertStringContainsString('ERROR feature:assets timed out after 120s', $err);
        $this->assertMatchesRegularExpression('~^out=\$\(timeout 120 php "\$APP_ROOT/artisan" feature:assets~m', (string) file_get_contents($this->script), 'a hanging publish is cut after 120 s');
    }

    public function test_the_app_image_starts_through_the_entrypoint(): void
    {
        $docker = (string) file_get_contents(dirname(__DIR__, 3) . '/Dockerfile-octana');

        $this->assertMatchesRegularExpression('~^ENTRYPOINT \["/app/docker/app-entrypoint\.sh"\]$~m', $docker);
        $this->assertMatchesRegularExpression('~^CMD \["/usr/bin/supervisord", "-n", "-c", "/etc/supervisor/conf\.d/supervisord\.conf"\]$~m', $docker, 'supervisord stays the command the entrypoint runs');
        $this->assertStringNotContainsString("\r", (string) file_get_contents($this->script), 'LF only: sh runs it in the container');
    }
}
