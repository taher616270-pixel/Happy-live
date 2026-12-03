<?php

declare(strict_types=1);

namespace Modules\FsHard\Listeners {
    class OnUserDeleting
    {
        public static int $ran = 0;

        public function handle(\App\Events\Users\UserDeleting $event): void
        {
            self::$ran++;
        }
    }

    class OnAdminUserDeleting
    {
        public static int $ran = 0;

        public function handle(\App\Events\Admin\AdminUserDeleting $event): void
        {
            self::$ran++;
        }
    }

    class QueuedOnUserDeleting implements \Illuminate\Contracts\Queue\ShouldQueue
    {
        public static int $ran = 0;

        public function handle(\App\Events\Users\UserDeleting $event): void
        {
            self::$ran++;
        }
    }

    class QueuedOnUserCreated implements \Illuminate\Contracts\Queue\ShouldQueue
    {
        public static int $ran = 0;

        public function handle(\App\Events\Users\UserCreated $event): void
        {
            self::$ran++;
        }
    }

    class OnUserCreated
    {
        public static int $ran = 0;

        public function handle(\App\Events\Users\UserCreated $event): void
        {
            self::$ran++;
        }
    }
}

namespace Modules\FsHard\Jobs {
    class LateJob implements \Illuminate\Contracts\Queue\ShouldQueue
    {
        use \Illuminate\Foundation\Bus\Dispatchable;
        use \Illuminate\Queue\InteractsWithQueue;
        use \Illuminate\Bus\Queueable;

        public static int $ran = 0;

        public function handle(): void
        {
            self::$ran++;
        }
    }
}

namespace Modules\FsHard\Console {
    class HardCommand extends \Illuminate\Console\Command
    {
        public static int $ran = 0;

        protected $signature = 'fshard:run';

        protected $description = 'fixture';

        public function handle(): int
        {
            self::$ran++;

            return 0;
        }
    }
}

namespace Tests\Feature\Features {
    use App\Events\Admin\AdminUserDeleting;
    use App\Events\Users\UserCreated;
    use App\Events\Users\UserDeleting;
    use App\Models\AppFeature;
    use App\Support\FeatureSwitch;
    use Illuminate\Foundation\Testing\DatabaseTransactions;
    use Illuminate\Support\Facades\Artisan;
    use Illuminate\Support\Facades\Cache;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Event;
    use Illuminate\Support\Facades\Log;
    use Illuminate\Support\Facades\Route;
    use Modules\FsHard\Jobs\LateJob;
    use Modules\FsHard\Listeners\OnAdminUserDeleting;
    use Modules\FsHard\Listeners\OnUserCreated;
    use Modules\FsHard\Listeners\OnUserDeleting;
    use Tests\Concerns\ReadsTheLogOfAClient;
    use Tests\TestCase;

    /**
     * The hardening of the feature switch (the review of the closed-feature rule): what still runs, what is logged, what fails closed.
     */
    final class FeatureSwitchHardeningTest extends TestCase
    {
        use DatabaseTransactions;
        use ReadsTheLogOfAClient;

        private const OWNER = 'fs_hard';

        protected function setUp(): void
        {
            parent::setUp();
            FeatureSwitch::useManifests(fn (): array => [self::OWNER => ['slug' => self::OWNER, 'module' => 'FsHard', 'app_switch' => self::OWNER]]);
            AppFeature::updateOrCreate(['slug' => self::OWNER], ['name' => self::OWNER, 'status' => 1]);
            OnUserDeleting::$ran = OnAdminUserDeleting::$ran = OnUserCreated::$ran = 0;
        }

        protected function tearDown(): void
        {
            FeatureSwitch::useManifests(null);
            parent::tearDown();
        }

        /** UserCreated runs the base's CreateProfileRowOfNewUser, whose profiles.user_id has a foreign key: the user must exist */
        private function realUserId(): int
        {
            return (int) DB::table('users')->insertGetId(['name' => 'qa-fs-hard', 'email' => 'qa-fs-hard-' . bin2hex(random_bytes(4)) . '@example.test', 'password' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        }

        private function switchTo(int $status): void
        {
            AppFeature::where('slug', self::OWNER)->first()->update(['status' => $status]);
        }

        public function test_a_queued_user_deletion_listener_queued_while_on_still_runs_after_the_close_but_another_queued_listener_does_not(): void
        {
            config(['queue.default' => 'database']);
            DB::table('jobs')->delete();
            \Modules\FsHard\Listeners\QueuedOnUserDeleting::$ran = \Modules\FsHard\Listeners\QueuedOnUserCreated::$ran = 0;
            Event::listen(UserDeleting::class, \Modules\FsHard\Listeners\QueuedOnUserDeleting::class);
            Event::listen(UserCreated::class, \Modules\FsHard\Listeners\QueuedOnUserCreated::class);
            Event::dispatch(new UserDeleting(1, false));
            Event::dispatch(new UserCreated($this->realUserId()));
            $this->assertSame(2, DB::table('jobs')->count());
            $this->switchTo(0);

            foreach (DB::table('jobs')->orderBy('id')->get() as $row) {
                (new \Illuminate\Queue\Jobs\DatabaseJob($this->app, $this->app['queue']->connection('database'), $row, 'database', 'default'))->fire();
            }

            $this->assertSame(1, \Modules\FsHard\Listeners\QueuedOnUserDeleting::$ran, 'a person is removed with their data');
            $this->assertSame(0, \Modules\FsHard\Listeners\QueuedOnUserCreated::$ran);
        }

        public function test_user_deletion_listeners_of_a_closed_feature_still_run_but_other_events_do_not(): void
        {
            Event::listen(UserDeleting::class, OnUserDeleting::class);
            Event::listen(AdminUserDeleting::class, OnAdminUserDeleting::class);
            Event::listen(UserCreated::class, OnUserCreated::class);
            $this->switchTo(0);

            Event::dispatch(new UserDeleting(1, false));
            Event::dispatch(new AdminUserDeleting(1, []));
            Event::dispatch(new UserCreated($this->realUserId()));

            $this->assertSame(1, OnUserDeleting::$ran, 'a person is removed with their data, whatever the switch says');
            $this->assertSame(1, OnAdminUserDeleting::$ran);
            $this->assertSame(0, OnUserCreated::$ran, 'every other event of a closed feature stays silent');
        }

        public function test_a_job_queued_while_on_and_picked_up_after_the_close_is_deleted_and_the_log_says_which_and_why(): void
        {
            config(['queue.default' => 'database']);
            DB::table('jobs')->delete();
            LateJob::$ran = 0;
            LateJob::dispatch();
            $row = DB::table('jobs')->first();
            $this->switchTo(0);

            $this->theLogOfAClient();
            $job = new \Illuminate\Queue\Jobs\DatabaseJob($this->app, $this->app['queue']->connection('database'), $row, 'database', 'default');
            $job->fire();

            $this->assertSame(0, LateJob::$ran);
            $this->assertTrue($job->isDeleted(), 'dropped, as if the code were not there');
            $this->assertTheClientLogHasOneErrorLine('A job of a switched-off feature was dropped without running.', ['"job":' . json_encode(LateJob::class, JSON_UNESCAPED_SLASHES), '"feature":"' . self::OWNER . '"']);
        }

        /** a module folder in a temp root whose route file declares a route answered by a class of the BASE (the legacy redirect) */
        private function declareLegacyRouteInAModuleFile(): string
        {
            $root = sys_get_temp_dir() . '/fs-hard-modules-' . bin2hex(random_bytes(5));
            mkdir($root . '/FsHard', 0777, true);
            file_put_contents($root . '/FsHard/routes.php', '<?php
use Illuminate\Support\Facades\Route;
Route::get("/fs-hard-legacy", [\App\Admin\Controllers\LegacyPanelRedirectController::class, "__invoke"])->defaults("to", "/fs-hard-target");
');
            \App\Services\FeatureAwareRouter::$modulesRoot = $root;
            require $root . '/FsHard/routes.php';
            $this->beforeApplicationDestroyed(function () use ($root): void {
                \App\Services\FeatureAwareRouter::$modulesRoot = null;
                @unlink($root . '/FsHard/routes.php');
                @rmdir($root . '/FsHard');
                @rmdir($root);
            });

            return $root;
        }

        public function test_a_route_declared_in_a_module_file_follows_its_switch_even_when_a_class_of_the_base_answers_it(): void
        {
            $this->declareLegacyRouteInAModuleFile();

            $this->get('/fs-hard-legacy')->assertRedirect();
            $this->switchTo(0);
            $this->get('/fs-hard-legacy')->assertNotFound();
            $this->switchTo(1);
            $this->get('/fs-hard-legacy')->assertRedirect();
        }

        public function test_a_route_declared_in_a_file_of_the_base_is_not_touched_by_any_switch(): void
        {
            Route::get('/fs-hard-base-legacy', [\App\Admin\Controllers\LegacyPanelRedirectController::class, '__invoke'])->defaults('to', '/fs-hard-target');
            $this->switchTo(0);

            $this->get('/fs-hard-base-legacy')->assertRedirect();
        }

        public function test_a_command_of_a_closed_feature_exits_zero_and_leaves_a_log_line_naming_it(): void
        {
            \Modules\FsHard\Console\HardCommand::$ran = 0;
            $this->app[\Illuminate\Contracts\Console\Kernel::class]->registerCommand(new \Modules\FsHard\Console\HardCommand());
            $this->switchTo(0);

            Log::spy();
            $this->assertSame(0, Artisan::call('fshard:run'));

            $this->assertSame(0, \Modules\FsHard\Console\HardCommand::$ran);
            Log::shouldHaveReceived('info')->once()->withArgs(
                fn (string $message, array $context): bool => ($context['command'] ?? null) === 'fshard:run' && ($context['feature'] ?? null) === self::OWNER,
            );
        }

        public function test_the_commands_that_install_and_migrate_belong_to_no_feature_so_no_switch_can_stop_them(): void
        {
            $this->app[\Illuminate\Contracts\Console\Kernel::class]->registerCommand(new \Modules\FsHard\Console\HardCommand());
            $this->switchTo(0);

            foreach (['migrate', 'feature:install', 'feature:catalogue'] as $name) {
                $this->assertNull(FeatureSwitch::ownerOfCommand($name), $name);
            }
            $this->assertSame(self::OWNER, FeatureSwitch::ownerOfCommand('fshard:run'), 'control: a module command does have an owner');
        }

        public function test_when_the_switch_cannot_be_read_a_feature_is_closed_and_the_base_stays_open(): void
        {
            $this->assertTrue(FeatureSwitch::isOn(self::OWNER), 'control: readable and open');

            FeatureSwitch::flush();
            Cache::partialMock()->shouldReceive('rememberForever')->andThrow(new \RuntimeException('cache and database are down'));

            $this->assertFalse(FeatureSwitch::isOn(self::OWNER), 'a feature nobody can ask about is closed');
            $this->assertFalse(FeatureSwitch::ownerOn(self::OWNER));
            $this->assertTrue(FeatureSwitch::isOn('the_base_is_no_feature'), 'an owner that is no feature has no switch to lose');
        }

        public function test_a_feature_route_is_a_404_while_the_switch_cannot_be_read(): void
        {
            $this->declareLegacyRouteInAModuleFile();
            $this->get('/fs-hard-legacy')->assertRedirect();

            FeatureSwitch::flush();
            Cache::partialMock()->shouldReceive('rememberForever')->andThrow(new \RuntimeException('cache and database are down'));

            $this->get('/fs-hard-legacy')->assertNotFound();
        }

        public function test_an_open_feature_job_runs_and_logs_nothing(): void
        {
            LateJob::$ran = 0;
            $this->theLogOfAClient();
            LateJob::dispatchSync();

            $this->assertSame(1, LateJob::$ran);
            $this->assertSame([], $this->theClientLogEntries(), 'nothing reached the log of a client');
        }
    }
}
