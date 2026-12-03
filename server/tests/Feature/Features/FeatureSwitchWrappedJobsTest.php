<?php

declare(strict_types=1);

namespace Modules\FsWrap\Listeners {
    class QueuedListener implements \Illuminate\Contracts\Queue\ShouldQueue
    {
        public static int $ran = 0;

        public function handle($event = null): void
        {
            self::$ran++;
        }
    }
}

namespace Modules\FsWrap\Mail {
    class QueuedMail extends \Illuminate\Mail\Mailable implements \Illuminate\Contracts\Queue\ShouldQueue
    {
        public static int $ran = 0;

        public function build()
        {
            self::$ran++;

            return $this->subject('fixture')->html('fixture');
        }
    }
}

namespace Modules\FsWrap\Notifications {
    class QueuedNotice extends \Illuminate\Notifications\Notification implements \Illuminate\Contracts\Queue\ShouldQueue
    {
        use \Illuminate\Bus\Queueable;

        public function via($notifiable): array
        {
            return [\Tests\Feature\Features\FsWrapChannel::class];
        }
    }
}

namespace Modules\FsWrap\Events {
    class QueuedBroadcast implements \Illuminate\Contracts\Broadcasting\ShouldBroadcast
    {
        public static int $ran = 0;

        public function broadcastOn(): array
        {
            self::$ran++;

            return [new \Illuminate\Broadcasting\Channel('fs-wrap')];
        }
    }
}

namespace Tests\Feature\Features {
    use App\Models\AppFeature;
    use App\Support\FeatureSwitch;
    use Illuminate\Foundation\Testing\DatabaseTransactions;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Event;
    use Illuminate\Support\Facades\Mail;
    use Illuminate\Support\Facades\Notification;
    use Modules\FsWrap\Events\QueuedBroadcast;
    use Modules\FsWrap\Listeners\QueuedListener;
    use Modules\FsWrap\Mail\QueuedMail;
    use Modules\FsWrap\Notifications\QueuedNotice;
    use Tests\TestCase;

    class FsWrapChannel
    {
        public static int $ran = 0;

        public function send($notifiable, $notification): void
        {
            self::$ran++;
        }
    }

    /**
     * A queued listener, mailable, notification and broadcast of a feature travel inside a framework wrapper, so the bus sees a class of the
     * base. The pipe opens the wrapper: what was queued while the feature was on is not run by a worker after the feature was switched off.
     */
    final class FeatureSwitchWrappedJobsTest extends TestCase
    {
        use DatabaseTransactions;

        private const OWNER = 'fs_wrap';

        protected function setUp(): void
        {
            parent::setUp();
            FeatureSwitch::useManifests(fn (): array => [self::OWNER => ['slug' => self::OWNER, 'module' => 'FsWrap', 'app_switch' => self::OWNER]]);
            AppFeature::updateOrCreate(['slug' => self::OWNER], ['name' => self::OWNER, 'status' => 1]);
            config(['queue.default' => 'database', 'mail.default' => 'array', 'broadcasting.default' => 'null']);
            DB::table('jobs')->delete();
            QueuedListener::$ran = QueuedMail::$ran = FsWrapChannel::$ran = QueuedBroadcast::$ran = 0;
        }

        protected function tearDown(): void
        {
            FeatureSwitch::useManifests(null);
            parent::tearDown();
        }

        private function switchTo(int $status): void
        {
            AppFeature::where('slug', self::OWNER)->first()->update(['status' => $status]);
        }

        /** a worker: fires every queued job once */
        private function work(): void
        {
            foreach (DB::table('jobs')->orderBy('id')->get() as $row) {
                (new \Illuminate\Queue\Jobs\DatabaseJob($this->app, $this->app['queue']->connection('database'), $row, 'database', 'default'))->fire();
            }
            DB::table('jobs')->delete();
        }

        /** @return array<string,array{0:callable,1:callable}> how to queue it, and how many times it ran */
        public static function wrapped(): array
        {
            return [
                'listener' => [
                    function (): void {
                        Event::listen('fs.wrap.event', [QueuedListener::class, 'handle']);
                        Event::dispatch('fs.wrap.event');
                    },
                    fn (): int => QueuedListener::$ran,
                ],
                'mailable' => [
                    function (): void {
                        Mail::to('a@example.test')->queue(new QueuedMail());
                    },
                    fn (): int => QueuedMail::$ran,
                ],
                'notification' => [
                    function (): void {
                        Notification::route('mail', 'a@example.test')->notify(new QueuedNotice());
                    },
                    fn (): int => FsWrapChannel::$ran,
                ],
                'broadcast' => [
                    function (): void {
                        Event::dispatch(new QueuedBroadcast());
                    },
                    fn (): int => QueuedBroadcast::$ran,
                ],
            ];
        }

        /** @dataProvider wrapped */
        public function test_queued_while_on_runs_while_on_and_not_after_the_switch_is_closed(callable $queue, callable $ran): void
        {
            $queue();
            $this->assertGreaterThan(0, DB::table('jobs')->count(), 'it was queued');
            $this->work();
            $this->assertSame(1, $ran(), 'the control: with the switch on the worker runs it');

            $queue();
            $this->assertGreaterThan(0, DB::table('jobs')->count());
            $this->switchTo(0);
            $this->work();
            $this->assertSame(1, $ran(), 'queued while on, run after the switch was closed: not run');
        }
    }
}
