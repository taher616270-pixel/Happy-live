<?php

declare(strict_types=1);

namespace Modules\FsCmd\Console {
    class AlwaysCommand extends \Illuminate\Console\Command implements \App\Contracts\RunsEvenWhenFeatureIsOff
    {
        public static int $ran = 0;

        protected $signature = 'fs_cmd:always';

        public function handle(): int
        {
            self::$ran++;

            return 0;
        }
    }

    class AlwaysInvokable implements \App\Contracts\RunsEvenWhenFeatureIsOff
    {
        public function __invoke(): void
        {
        }
    }

    class PlainInvokable
    {
        public function __invoke(): void
        {
        }
    }

    class PlainCommand extends \Illuminate\Console\Command
    {
        public static int $ran = 0;

        protected $signature = 'fs_cmd:plain';

        public function handle(): int
        {
            self::$ran++;

            return 0;
        }
    }
}

namespace Tests\Feature\Features {
    use App\Models\AppFeature;
    use App\Services\FeatureAwareSchedule;
    use App\Support\FeatureSwitch;
    use Illuminate\Foundation\Testing\DatabaseTransactions;
    use Illuminate\Support\Facades\Artisan;
    use Illuminate\Support\Facades\Cache;
    use Modules\FsCmd\Console\AlwaysCommand;
    use Modules\FsCmd\Console\AlwaysInvokable;
    use Modules\FsCmd\Console\PlainCommand;
    use Modules\FsCmd\Console\PlainInvokable;
    use Tests\TestCase;

    /** a command that finishes what was started (RunsEvenWhenFeatureIsOff) runs from Kernel::call and stays due on the schedule while its feature is off */
    final class FeatureCommandsRunWhenOffTest extends TestCase
    {
        use DatabaseTransactions;

        private const OWNER = 'fs_cmd';

        protected function setUp(): void
        {
            parent::setUp();
            FeatureSwitch::useManifests(fn (): array => [self::OWNER => ['slug' => self::OWNER, 'module' => 'FsCmd', 'app_switch' => self::OWNER]]);
            AppFeature::updateOrCreate(['slug' => self::OWNER], ['name' => self::OWNER, 'status' => 0]);
            Cache::forget('app_feature_status_' . self::OWNER);
            FeatureSwitch::flush();
            Artisan::registerCommand(new AlwaysCommand());
            Artisan::registerCommand(new PlainCommand());
            AlwaysCommand::$ran = PlainCommand::$ran = 0;
        }

        protected function tearDown(): void
        {
            FeatureSwitch::useManifests(null);
            parent::tearDown();
        }

        public function test_a_marked_command_runs_from_the_kernel_while_off_and_a_plain_one_does_not(): void
        {
            $this->assertSame(0, Artisan::call('fs_cmd:plain'));
            $this->assertSame(0, PlainCommand::$ran, 'closed, no marker: not run, exit 0, as before');

            $this->assertSame(0, Artisan::call('fs_cmd:always'));
            $this->assertSame(1, AlwaysCommand::$ran, 'closed, marked: runs');
        }

        public function test_the_schedule_keeps_the_marked_command_due_and_drops_the_plain_one(): void
        {
            $schedule = new FeatureAwareSchedule();
            $schedule->command('fs_cmd:always')->everyMinute();
            $schedule->command('fs_cmd:plain')->everyMinute();

            $due = $schedule->dueEvents($this->app)->map(fn ($e) => $e->command)->implode(' | ');

            $this->assertStringContainsString('fs_cmd:always', $due);
            $this->assertStringNotContainsString('fs_cmd:plain', $due);
        }

        public function test_the_schedule_keeps_a_marked_callable_due_and_drops_a_plain_one(): void
        {
            $schedule = new FeatureAwareSchedule();
            $schedule->call(new AlwaysInvokable())->everyMinute();
            $schedule->call(new PlainInvokable())->everyMinute();

            $due = $schedule->dueEvents($this->app)->map(fn ($e) => get_class((new \ReflectionProperty(\Illuminate\Console\Scheduling\CallbackEvent::class, 'callback'))->getValue($e)))->all();

            $this->assertSame([AlwaysInvokable::class], $due);
        }
    }
}
