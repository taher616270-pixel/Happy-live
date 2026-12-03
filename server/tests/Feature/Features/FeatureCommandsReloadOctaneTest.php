<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\OctaneReloader;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesAFixtureFeature;
use Tests\TestCase;

/**
 * A running Octane keeps the module list and the switch states it booted with, so after feature:open / close (and install / remove) the command
 * itself reloads it and says so; with no Octane running it does nothing and prints nothing about it.
 */
final class FeatureCommandsReloadOctaneTest extends TestCase
{
    use DatabaseTransactions;
    use UsesAFixtureFeature;

    private function fake(bool $running, int $exit = 0): object
    {
        $fake = new class($running, $exit) extends OctaneReloader {
            public int $reloads = 0;

            public function __construct(private bool $isRunning, private int $exit)
            {
            }

            protected function running(): bool
            {
                return $this->isRunning;
            }

            protected function reload(): int
            {
                $this->reloads++;

                return $this->exit;
            }
        };
        $this->app->instance(OctaneReloader::class, $fake);

        return $fake;
    }

    public function test_open_and_close_reload_a_running_octane_and_say_so(): void
    {
        $fake = $this->fake(true);

        $this->assertSame(0, Artisan::call('feature:open', ['slugs' => ['jtreload']]));
        $this->assertStringContainsString('octane reloaded', Artisan::output());
        $this->assertSame(1, DB::table('app_features')->where('slug', 'jtreload')->value('status'));

        Artisan::call('feature:close', ['slugs' => ['jtreload']]);
        $this->assertStringContainsString('octane reloaded', Artisan::output());
        $this->assertSame(2, $fake->reloads);
    }

    public function test_nothing_happens_when_octane_is_not_running(): void
    {
        $fake = $this->fake(false);

        Artisan::call('feature:open', ['slugs' => ['jtreload']]);

        $this->assertSame(0, $fake->reloads);
        $this->assertStringNotContainsString('octane', Artisan::output());
    }

    public function test_a_failed_reload_is_a_warning_the_change_stays(): void
    {
        $this->fake(true, 1);

        $this->assertSame(0, Artisan::call('feature:open', ['slugs' => ['jtreload']]));
        $this->assertStringContainsString('octane:reload failed', Artisan::output());
        $this->assertSame(1, DB::table('app_features')->where('slug', 'jtreload')->value('status'));
    }

    public function test_the_real_reloader_does_nothing_here_where_no_octane_server_runs(): void
    {
        $out = new \Symfony\Component\Console\Output\BufferedOutput();
        $cmd = new \App\Console\Commands\OpenStatusAppFeature();
        $cmd->setLaravel($this->app);
        $cmd->setOutput(new \Illuminate\Console\OutputStyle(new \Symfony\Component\Console\Input\ArrayInput([]), $out));

        (new OctaneReloader())->afterChange($cmd);

        $this->assertSame('', $out->fetch());
    }

    public function test_a_dry_run_install_changes_nothing_so_it_reloads_nothing(): void
    {
        $this->fixtureFeature('QaOct', 'qaoct');
        $fake = $this->fake(true);

        Artisan::call('feature:install', ['feature' => 'qaoct', '--no-interaction' => true]);

        $this->assertSame(0, $fake->reloads);
    }

    public function test_upgrade_reloads_only_when_it_applied_to_an_installed_feature(): void
    {
        $this->fixtureFeature('QaOct', 'qaoct', on: true);
        DB::table('app_features')->insert(['name' => 'qaoct', 'slug' => 'qaoct', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $fake = $this->fake(true);

        {
            Artisan::call('feature:upgrade', ['feature' => 'qaoct']);
            $this->assertSame(0, $fake->reloads, 'a dry-run changes nothing');

            $buffer = new \Symfony\Component\Console\Output\BufferedOutput();   // the refresh runs feature:cache through Artisan::call, which replaces Artisan::output()
            $exit = Artisan::call('feature:upgrade', ['feature' => 'qaoct', '--apply' => true], $buffer);
            $out = $buffer->fetch();
            $this->assertSame(0, $exit, $out);
            $this->assertSame(1, $fake->reloads);
            $this->assertStringContainsString('octane reloaded', $out);
        }
    }

    public function test_install_and_remove_with_apply_reload_a_running_octane(): void
    {
        $this->fixtureFeature('QaOct', 'qaoct');
        $fake = $this->fake(true);

        {
            $buffer = new \Symfony\Component\Console\Output\BufferedOutput();   // the install seeds through Artisan::call, which replaces Artisan::output()
            $exit = Artisan::call('feature:install', ['feature' => 'qaoct', '--apply' => true, '--force' => true, '--backup-done' => true, '--no-interaction' => true], $buffer);
            $out = $buffer->fetch();
            $this->assertSame(0, $exit, $out);
            $this->assertSame(1, $fake->reloads, 'install --apply reloads once');
            $this->assertStringContainsString('octane reloaded', $out);

            $exit = Artisan::call('feature:remove', ['feature' => 'qaoct', '--apply' => true, '--force' => true, '--no-interaction' => true], $buffer);
            $out = $buffer->fetch();
            $this->assertSame(0, $exit, $out);
            $this->assertSame(2, $fake->reloads, 'remove --apply reloads once');
            $this->assertStringContainsString('octane reloaded', $out);
        }
    }

    public function test_octane_running_but_not_reachable_by_this_user_is_a_loud_warning_with_the_command(): void
    {
        $fake = new class extends OctaneReloader {
            public int $reloads = 0;

            protected function running(): bool
            {
                return false;   // octane:status says no when this user cannot signal the master process
            }

            protected function unreachableMasterPid(): ?int
            {
                return 4242;
            }

            protected function reload(): int
            {
                $this->reloads++;

                return 0;
            }
        };
        $this->app->instance(OctaneReloader::class, $fake);

        Artisan::call('feature:open', ['slugs' => ['jtreload']]);
        $out = Artisan::output();

        $this->assertSame(0, $fake->reloads, 'it cannot reload what it cannot signal');
        $this->assertStringContainsString('4242', $out);
        $this->assertStringContainsString('php artisan octane:reload', $out);
        $this->assertStringContainsString('root', $out);
    }
}
