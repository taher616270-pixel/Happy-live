<?php

declare(strict_types=1);

namespace Modules\FsFixture\Http {
    class FixtureController
    {
        public function index()
        {
            return response()->json(['ok' => true]);
        }
    }
}

namespace Modules\FsFixture\Listeners {
    class CountsEvents
    {
        public static int $ran = 0;

        public function handle(): void
        {
            self::$ran++;
        }
    }
}

namespace Modules\FsFixture\Jobs {
    class CountsRuns
    {
        use \Illuminate\Foundation\Bus\Dispatchable;

        public static int $ran = 0;

        public function handle(): void
        {
            self::$ran++;
        }
    }
}

namespace Modules\FsFixture\Console {
    class FixtureCommand extends \Illuminate\Console\Command
    {
        public static int $ran = 0;

        protected $signature = 'fsfixture:run';

        protected $description = 'fixture';

        public function handle(): int
        {
            self::$ran++;
            $this->line('ran');

            return 0;
        }
    }
}
namespace Tests\Feature\Features {
    use App\Admin\Support\PanelSlots;
    use App\Admin\Support\ProfileTabs;
    use App\Admin\Support\UserGridColumns;
    use App\Admin\Support\UserRowActions;
    use App\Features\FeatureScreens;
    use App\Features\PanelMenuGate;
    use App\Models\AppFeature;
    use App\Support\FeatureCalls;
    use App\Support\FeatureSwitch;
    use App\Support\UserPayload;
    use App\Support\VersionPayload;
    use Illuminate\Foundation\Testing\DatabaseTransactions;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Event;
    use Illuminate\Support\Facades\Route;
    use Modules\FsFixture\Http\FixtureController;
    use Modules\FsFixture\Console\FixtureCommand;
    use Modules\FsFixture\Jobs\CountsRuns;
    use Modules\FsFixture\Listeners\CountsEvents;
    use Tests\TestCase;

    /**
     * Closing a feature's switch in /admin/app-features makes it, for everyone, as if its code were not there: what it registered in the panel
     * (slot, grid column, tab, row action, menu row, screen), in the API (user payload, version payload), its calls, routes, listeners and
     * jobs. The module stays and the data stays stored. One throw-away feature registers one of each; the switch is flipped both ways.
     */
    final class FeatureSwitchHidesTheFeatureTest extends TestCase
    {
        use DatabaseTransactions;

        private const OWNER = 'fs_fixture';

        private string $root;

        protected function setUp(): void
        {
            parent::setUp();
            FeatureSwitch::useManifests(fn (): array => [self::OWNER => ['slug' => self::OWNER, 'module' => 'FsFixture', 'app_switch' => self::OWNER]]);
            AppFeature::updateOrCreate(['slug' => self::OWNER], ['name' => self::OWNER, 'status' => 1]);

            PanelSlots::register('profile.meta', 'fs_fixture_line', self::OWNER, ['icon' => 'fa fa-x', 'value' => fn () => 'fixture']);
            UserGridColumns::register('fs_fixture_col', self::OWNER, 'Fixture', fn () => 'x');
            ProfileTabs::register('fs_fixture_tab', self::OWNER, 'Fixture', fn () => 'tab');
            UserRowActions::register('fs_fixture_action', self::OWNER, fn () => null);
            UserPayload::register('fs_fixture_key', self::OWNER, fn () => 'payload');
            VersionPayload::register('fs_fixture_flag', self::OWNER, fn () => true, public: true);
            FeatureCalls::register('fsfixture.answer', self::OWNER, fn () => 'from the feature');
            Event::listen('fs.fixture.event', [CountsEvents::class, 'handle']);
            Route::get('/fs-fixture-route', [FixtureController::class, 'index']);
            Route::get('/api/fs-fixture-route', [FixtureController::class, 'index']);
            config(['feature_screens.features.' . self::OWNER => ['app_feature' => self::OWNER, 'screens' => ['fs-fixture']]]);
            CountsEvents::$ran = 0;
            CountsRuns::$ran = 0;
            FixtureCommand::$ran = 0;
            $this->app[\Illuminate\Contracts\Console\Kernel::class]->registerCommand(new FixtureCommand());

            $this->root = sys_get_temp_dir() . '/fs-hides-' . bin2hex(random_bytes(5));
            mkdir($this->root . '/Modules/FsFixture', 0777, true);
            file_put_contents($this->root . '/Modules/FsFixture/feature.json', json_encode(['slug' => self::OWNER]));
            file_put_contents($this->root . '/statuses.json', json_encode(['FsFixture' => true]));
            DB::table('feature_panel_rows')->insert(['feature_slug' => self::OWNER, 'kind' => 'menu', 'ref_id' => 987654, 'ref_key' => 'fs-fixture', 'created_at' => now()]);
            DB::statement('create temporary table fs_fixture_data (id int primary key)');
            DB::table('fs_fixture_data')->insert(['id' => 1]);
        }

        protected function tearDown(): void
        {
            PanelSlots::forget('profile.meta', 'fs_fixture_line');
            FeatureSwitch::useManifests(null);
            if (isset($this->root) && str_starts_with($this->root, sys_get_temp_dir() . '/fs-hides-')) {
                @unlink($this->root . '/Modules/FsFixture/feature.json');
                @unlink($this->root . '/statuses.json');
                @rmdir($this->root . '/Modules/FsFixture');
                @rmdir($this->root . '/Modules');
                @rmdir($this->root);
            }
            parent::tearDown();
        }

        private function switchTo(int $status): void
        {
            AppFeature::where('slug', self::OWNER)->first()->update(['status' => $status]);
        }

        /** @return array<string,bool> what is visible of the feature, place by place */
        private function visible(): array
        {
            $grid = new class {
                public array $columns = [];

                /** a feature's column may ask the grid's model for the page it is drawing (the achievements column does, since 10-26) */
                public function model(): object
                {
                    return new class {
                        public function __call($n, $a)
                        {
                            return $this;
                        }
                    };
                }

                public function column(string $key, string $label): object
                {
                    $this->columns[] = $key;

                    return new class {
                        public function __call($n, $a)
                        {
                            return $this;
                        }
                    };
                }
            };
            UserGridColumns::apply($grid, 'users', null);
            $actions = new class {
                public int $added = 0;

                public function add($b): void
                {
                    $this->added++;
                }
            };
            UserRowActions::apply($actions, new \stdClass(), 'users', null);
            $gate = new PanelMenuGate($this->root . '/Modules', $this->root . '/statuses.json');
            $gate->forget();
            $menuHidden = $gate->hides(['id' => 987654, 'uri' => 'fs-fixture']);
            $tabs = array_column(ProfileTabs::forSurface(ProfileTabs::SURFACE_PROFILE, null), 'key');

            return [
                'slot' => isset(PanelSlots::all('profile.meta')['fs_fixture_line']),
                'column' => in_array('fs_fixture_col', $grid->columns, true),
                'tab' => in_array('fs_fixture_tab', $tabs, true),
                'menu' => ! $menuHidden,
                'screen' => (new FeatureScreens())->closedFeatureForPath('/admin/fs-fixture') === null,
                'user_payload' => UserPayload::value(null, 'fs_fixture_key', null, 'default') === 'payload',
                'version_payload' => VersionPayload::value('fs_fixture_flag', false) === true,
                'call' => FeatureCalls::call('fsfixture.answer', 'default') === 'from the feature',
            ];
        }

        public function test_open_switch_shows_everything_of_the_feature(): void
        {
            $this->assertSame(array_fill_keys(['slot', 'column', 'tab', 'menu', 'screen', 'user_payload', 'version_payload', 'call'], true), $this->visible());
            $this->getJson('/api/fs-fixture-route')->assertOk();
            Event::dispatch('fs.fixture.event');
            CountsRuns::dispatchSync();
            $this->assertSame([1, 1], [CountsEvents::$ran, CountsRuns::$ran]);
        }

        public function test_closed_switch_hides_the_feature_everywhere_and_keeps_its_data(): void
        {
            $this->switchTo(0);

            $this->assertSame(array_fill_keys(['slot', 'column', 'tab', 'menu', 'screen', 'user_payload', 'version_payload', 'call'], false), $this->visible());
            $this->getJson('/api/fs-fixture-route')->assertNotFound();
            $this->get('/fs-fixture-route')->assertNotFound();
            Event::dispatch('fs.fixture.event');
            CountsRuns::dispatchSync();
            $this->assertSame([0, 0], [CountsEvents::$ran, CountsRuns::$ran]);
            $this->assertSame('default', UserPayload::value(null, 'fs_fixture_key', null, 'default'));
            $this->assertSame('default', FeatureCalls::call('fsfixture.answer', 'default'));
            $this->assertSame(1, DB::table('fs_fixture_data')->count(), 'the data stays stored');
            $this->assertNotNull(AppFeature::where('slug', self::OWNER)->first(), 'the switch row stays');
        }

        public function test_opening_the_switch_again_brings_everything_back(): void
        {
            $this->switchTo(0);
            $this->visible();
            $this->switchTo(1);

            $this->assertSame(array_fill_keys(['slot', 'column', 'tab', 'menu', 'screen', 'user_payload', 'version_payload', 'call'], true), $this->visible());
            $this->getJson('/api/fs-fixture-route')->assertOk();
            Event::dispatch('fs.fixture.event');
            $this->assertSame(1, CountsEvents::$ran);
        }

        private function dueTasksOfTheFeature(): array
        {
            $schedule = $this->app->make(\Illuminate\Console\Scheduling\Schedule::class);
            $schedule->command('fsfixture:run')->everyMinute();
            $schedule->job(new CountsRuns())->everyMinute();

            return $schedule->dueEvents($this->app)
                ->map(fn ($event) => str_contains((string) $event->command, 'fsfixture:run') ? 'command' : ($event->description === CountsRuns::class ? 'job' : null))
                ->filter()->unique()->sort()->values()->all();
        }

        public function test_scheduled_tasks_of_the_feature_are_due_only_while_it_is_on(): void
        {
            $this->assertSame(['command', 'job'], $this->dueTasksOfTheFeature());

            $this->switchTo(0);
            $this->assertSame([], $this->dueTasksOfTheFeature());

            $this->switchTo(1);
            $this->assertSame(['command', 'job'], $this->dueTasksOfTheFeature());
        }

        public function test_artisan_command_of_a_closed_feature_says_so_and_exits_zero_without_running(): void
        {
            $out = new \Symfony\Component\Console\Output\BufferedOutput();
            $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('fsfixture:run', [], $out));
            $this->assertSame([1, 'ran'], [FixtureCommand::$ran, trim($out->fetch())]);

            $this->switchTo(0);
            $out = new \Symfony\Component\Console\Output\BufferedOutput();
            $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('fsfixture:run', [], $out));
            $this->assertSame(1, FixtureCommand::$ran, 'it did not run');
            $this->assertStringContainsString('fs_fixture', $out->fetch());
            $this->assertArrayHasKey('fsfixture:run', $this->app[\Illuminate\Contracts\Console\Kernel::class]->all(), 'the command is still there');
        }

        public function test_an_addon_is_off_while_its_parent_is_off(): void
        {
            FeatureSwitch::useManifests(fn (): array => [
                'fs_parent' => ['slug' => 'fs_parent', 'module' => 'FsParent'],
                'fs_child' => ['slug' => 'fs_child', 'module' => 'FsChild', 'parent' => 'fs_parent'],
            ]);
            AppFeature::updateOrCreate(['slug' => 'fs_parent'], ['name' => 'p', 'status' => 0]);

            $this->assertFalse(FeatureSwitch::isOn('fs_child'));
            $this->assertTrue(FeatureSwitch::isOn('not_a_feature_of_anyone'), 'an owner that is not a feature (the base) is always on');
        }
    }
}
