<?php

declare(strict_types=1);

namespace Modules\FsPipe\Jobs {
    class PlainJob
    {
        use \Illuminate\Queue\InteractsWithQueue;
    }

    class FinishingJob implements \App\Contracts\RunsEvenWhenFeatureIsOff
    {
        use \Illuminate\Queue\InteractsWithQueue;
    }

    class FinishingListener implements \App\Contracts\RunsEvenWhenFeatureIsOff
    {
        public static int $ran = 0;

        public function handle($event = null): void
        {
            self::$ran++;
        }
    }
}

namespace Tests\Feature\Features {
    use App\Models\AppFeature;
    use App\Services\FeatureJobPipe;
    use App\Support\FeatureSwitch;
    use Illuminate\Events\CallQueuedListener;
    use Illuminate\Foundation\Testing\DatabaseTransactions;
    use Illuminate\Support\Facades\Cache;
    use Modules\FsPipe\Jobs\FinishingJob;
    use Modules\FsPipe\Jobs\FinishingListener;
    use Modules\FsPipe\Jobs\PlainJob;
    use Tests\TestCase;

    /**
     * A job that finishes something already started (a lucky box that closes, coins taken from a person who left) implements
     * RunsEvenWhenFeatureIsOff and runs while its feature is off. Any other job of a closed feature is dropped. A switch that cannot
     * be READ is not "off": the job goes back to the queue, whoever it is.
     */
    final class FeatureJobPipeKeepsMoneyJobsTest extends TestCase
    {
        use DatabaseTransactions;

        private const OWNER = 'fs_pipe';

        protected function setUp(): void
        {
            parent::setUp();
            FeatureSwitch::useManifests(fn (): array => [self::OWNER => ['slug' => self::OWNER, 'module' => 'FsPipe', 'app_switch' => self::OWNER]]);
            AppFeature::updateOrCreate(['slug' => self::OWNER], ['name' => self::OWNER, 'status' => 1]);
            Cache::forget('app_feature_status_' . self::OWNER);
            FinishingListener::$ran = 0;
        }

        protected function tearDown(): void
        {
            FeatureSwitch::useManifests(null);
            parent::tearDown();
        }

        private function close(): void
        {
            AppFeature::where('slug', self::OWNER)->first()->update(['status' => 0]);
            Cache::forget('app_feature_status_' . self::OWNER);
            FeatureSwitch::flush();
        }

        /** @return int how many times the pipe let the job through */
        private function pass(object $job): int
        {
            $ran = 0;
            app(FeatureJobPipe::class)->handle($job, function () use (&$ran) {
                $ran++;
            });

            return $ran;
        }

        private function queued(object $job, bool $expectRelease): object
        {
            $queued = \Mockery::mock(\Illuminate\Contracts\Queue\Job::class);
            $queued->shouldReceive('resolveName')->andReturn('fixture');
            $expectRelease ? $queued->shouldReceive('release')->once()->with(FeatureJobPipe::RELEASE_SECONDS) : $queued->shouldReceive('release')->never();
            $job->setJob($queued);

            return $job;
        }

        public function test_a_plain_job_of_a_closed_feature_is_dropped_and_a_marked_one_runs(): void
        {
            $this->assertSame(1, $this->pass(new PlainJob()), 'the control: on, it runs');
            $this->close();

            $this->assertSame(0, $this->pass($this->queued(new PlainJob(), false)), 'closed, no marker: dropped as before');
            $this->assertSame(1, $this->pass($this->queued(new FinishingJob(), false)), 'closed, marked: runs');
        }

        public function test_a_marked_queued_listener_runs_while_closed_and_an_unmarked_one_does_not(): void
        {
            $this->close();

            $marked = new CallQueuedListener(FinishingListener::class, 'handle', [new \stdClass()]);
            $this->assertSame(1, $this->pass($marked));

            $unmarked = new CallQueuedListener(PlainJob::class, 'handle', [new \stdClass()]);
            $this->assertSame(0, $this->pass($unmarked));
        }

        public function test_a_marked_listener_runs_through_the_event_dispatcher_while_closed(): void
        {
            $this->close();
            \Illuminate\Support\Facades\Event::listen('fs.pipe.event', [FinishingListener::class, 'handle']);
            \Illuminate\Support\Facades\Event::dispatch('fs.pipe.event');

            $this->assertSame(1, FinishingListener::$ran);
        }

        public function test_a_switch_that_cannot_be_read_puts_the_job_back_instead_of_deleting_it(): void
        {
            Cache::partialMock()->shouldReceive('rememberForever')->andThrow(new \RuntimeException('cache down'));
            FeatureSwitch::flush();

            $this->assertSame(0, $this->pass($this->queued(new PlainJob(), true)), 'not run, and released');
        }

        public function test_a_closed_read_that_was_only_a_stale_failure_runs_once_the_store_answers(): void
        {
            $this->assertSame(1, $this->pass(new PlainJob()));
            FeatureSwitch::flush();

            // the store failed once (the job was seen as closed) and answers on the second ask: the pipe asks again and runs it
            $first = true;
            Cache::partialMock()->shouldReceive('rememberForever')->andReturnUsing(function () use (&$first) {
                if ($first) {
                    $first = false;
                    throw new \RuntimeException('blip');
                }

                return true;
            });

            $this->assertSame(1, $this->pass($this->queued(new PlainJob(), false)));
        }
    }
}
