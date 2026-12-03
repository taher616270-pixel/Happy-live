<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\OctaneReloader;
use App\Features\PostChangeRefresh;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Concerns\UsesAFixtureFeature;
use Tests\TestCase;

/**
 * After feature:install --apply / upgrade --apply / remove --apply the command refreshes what this server uses, in order:
 * feature:cache, route:cache, octane:reload, queue:restart. A step that is of no use here is not called; a failed one is printed with its command.
 */
final class FeatureCommandsRefreshServerTest extends TestCase
{
    use DatabaseTransactions;
    use UsesAFixtureFeature;

    /** @var list<string> */
    public static array $calls = [];

    private function fakeServer(bool $features, bool $routes, bool $octane, bool $queue, array $failing = [], int $octaneExit = 0, ?int $unreachablePid = null): void
    {
        self::$calls = [];
        $this->app->instance(OctaneReloader::class, new class($octane, $octaneExit, $unreachablePid) extends OctaneReloader {
            public function __construct(private bool $on, private int $exit, private ?int $pid)
            {
            }

            protected function unreachableMasterPid(): ?int
            {
                return $this->pid;
            }

            protected function running(): bool
            {
                return $this->on;
            }

            protected function reload(): int
            {
                FeatureCommandsRefreshServerTest::$calls[] = 'octane:reload';

                return $this->exit;
            }
        });
        $this->app->instance(PostChangeRefresh::class, new class($features, $routes, $queue, $failing) extends PostChangeRefresh {
            public function __construct(private bool $f, private bool $r, private bool $q, private array $failing)
            {
            }

            protected function call(string $artisan, BufferedOutput $out): int
            {
                FeatureCommandsRefreshServerTest::$calls[] = $artisan;
                if (in_array($artisan, $this->failing, true)) {
                    $out->write('boom from ' . $artisan);

                    return 1;
                }

                return 0;
            }

            protected function featuresFrozen(): bool
            {
                return $this->f;
            }

            protected function routesCached(): bool
            {
                return $this->r;
            }

            protected function queueUsesWorkers(): bool
            {
                return $this->q;
            }
        });
    }

    private function install(): string
    {
        $buffer = new BufferedOutput();
        $exit = Artisan::call('feature:install', ['feature' => 'qaref', '--apply' => true, '--force' => true, '--backup-done' => true, '--no-interaction' => true], $buffer);
        $out = $buffer->fetch();
        $this->assertSame(0, $exit, $out);

        return $out;
    }

    public function test_install_refreshes_in_order_when_the_server_uses_every_layer(): void
    {
        $this->fixtureFeature('QaRef', 'qaref');
        $this->fakeServer(true, true, true, true);

        $this->install();

        $this->assertSame(['feature:cache', 'route:cache', 'octane:reload', 'queue:restart'], self::$calls);
    }

    public function test_a_layer_this_server_does_not_use_is_not_called(): void
    {
        $this->fixtureFeature('QaRef', 'qaref');
        $this->fakeServer(false, false, false, false);

        $out = $this->install();

        $this->assertSame([], self::$calls);
        $this->assertStringNotContainsString('NOT refreshed', $out);
    }

    public function test_only_the_used_layers_are_called(): void
    {
        $this->fixtureFeature('QaRef', 'qaref');
        $this->fakeServer(true, false, false, true);

        $this->install();

        $this->assertSame(['feature:cache', 'queue:restart'], self::$calls);
    }

    public function test_a_failed_step_is_printed_with_its_command_and_the_next_steps_still_run(): void
    {
        $this->fixtureFeature('QaRef', 'qaref');
        $this->fakeServer(true, true, true, true, ['route:cache']);

        $out = $this->install();

        $this->assertSame(['feature:cache', 'route:cache', 'octane:reload', 'queue:restart'], self::$calls);
        $this->assertStringContainsString('route:cache failed', $out);
        $this->assertStringContainsString('boom from route:cache', $out);
        $this->assertStringContainsString('NOT refreshed here. Run, in this order, as the user that runs the app: php artisan route:cache', $out);
    }

    public function test_a_failed_octane_reload_is_listed_between_route_cache_and_queue_restart(): void
    {
        $this->fixtureFeature('QaRef', 'qaref');
        $this->fakeServer(true, true, true, true, ['route:cache'], octaneExit: 1);

        $out = $this->install();

        $this->assertStringContainsString('octane:reload failed', $out);
        $this->assertStringContainsString('php artisan route:cache && php artisan octane:reload', $out);
        $this->assertSame(['feature:cache', 'route:cache', 'octane:reload', 'queue:restart'], self::$calls);
    }

    public function test_octane_master_that_this_user_may_not_signal_is_listed_as_not_refreshed(): void
    {
        $this->fixtureFeature('QaRef', 'qaref');
        $this->fakeServer(true, true, false, true, unreachablePid: 4242);

        $out = $this->install();

        $this->assertStringContainsString('4242', $out);
        $this->assertStringContainsString('NOT refreshed here. Run, in this order, as the user that runs the app: php artisan octane:reload', $out);
        $this->assertNotContains('octane:reload', self::$calls, 'it cannot reload what it cannot signal');
        $this->assertSame(['feature:cache', 'route:cache', 'queue:restart'], self::$calls);
    }

    public function test_a_default_test_install_and_upgrade_never_rewrite_the_checkouts_features_cache(): void
    {
        $file = base_path('bootstrap/cache/features.php');
        clearstatcache(true, $file);
        $before = is_file($file) ? [filemtime($file), filesize($file), md5_file($file)] : null;

        $this->fixtureFeature('QaRef', 'qaref');
        $this->install();
        $buffer = new BufferedOutput();
        Artisan::call('feature:upgrade', ['feature' => 'qaref', '--apply' => true], $buffer);

        clearstatcache(true, $file);
        $this->assertSame($before, is_file($file) ? [filemtime($file), filesize($file), md5_file($file)] : null);
    }

    public function test_a_dry_run_install_refreshes_nothing(): void
    {
        $this->fixtureFeature('QaRef', 'qaref');
        $this->fakeServer(true, true, true, true);

        Artisan::call('feature:install', ['feature' => 'qaref', '--no-interaction' => true]);

        $this->assertSame([], self::$calls);
    }

    public function test_remove_apply_refreshes_too(): void
    {
        $this->fixtureFeature('QaRef', 'qaref');
        $this->fakeServer(true, true, true, true);
        $this->install();
        self::$calls = [];

        $buffer = new BufferedOutput();
        $exit = Artisan::call('feature:remove', ['feature' => 'qaref', '--apply' => true, '--force' => true, '--no-interaction' => true], $buffer);

        $this->assertSame(0, $exit, $buffer->fetch());
        $this->assertSame(['feature:cache', 'route:cache', 'octane:reload', 'queue:restart'], self::$calls);
    }
}
