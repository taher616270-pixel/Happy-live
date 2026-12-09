<?php

namespace Modules\AgencyApp\Tests\Feature\Console;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * #1279: IncreaseDiamondJob is a plain increment with no dispatch-key claim, so re-queuing a failed one adds the diamonds a second
 * time. `queue:retry-safe` must refuse it however it is named and whatever the flags say, and leave its row where it is (the row is
 * the evidence the compensation is built from).
 */
class RetrySafeRefusesIncreaseDiamondJobTest extends TestCase
{
    use DatabaseTransactions;

    private function failed(string $class): string
    {
        $uuid = (string) Str::uuid();
        DB::table('failed_jobs')->insert([
            'uuid' => $uuid,
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => $class, 'job' => 'Illuminate\Queue\CallQueuedHandler@call', 'data' => ['commandName' => $class]]),
            'exception' => 'x',
            'failed_at' => now(),
        ]);

        return $uuid;
    }

    private function stillThere(string $uuid): bool
    {
        return DB::table('failed_jobs')->where('uuid', $uuid)->exists();
    }

    public function test_it_is_refused_by_class_even_with_force(): void
    {
        Queue::fake();
        $uuid = $this->failed('Modules\AgencyApp\Jobs\IncreaseDiamondJob');

        $code = Artisan::call('queue:retry-safe', ['--class' => ['IncreaseDiamondJob'], '--force' => true]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('never re-queued', Artisan::output());
        $this->assertTrue($this->stillThere($uuid), 'the evidence row is kept');
    }

    public function test_it_is_refused_by_uuid_even_with_force(): void
    {
        Queue::fake();
        $uuid = $this->failed('Modules\AgencyApp\Jobs\IncreaseDiamondJob');

        $code = Artisan::call('queue:retry-safe', ['--uuid' => [$uuid], '--force' => true]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('never re-queued', Artisan::output());
        $this->assertTrue($this->stillThere($uuid));
    }

    public function test_a_harmless_job_is_still_re_queued(): void
    {
        Queue::fake();
        $uuid = $this->failed('App\Jobs\SomeHarmlessJob');

        $code = Artisan::call('queue:retry-safe', ['--uuid' => [$uuid], '--force' => true]);

        $this->assertSame(0, $code, Artisan::output());
        $this->assertFalse($this->stillThere($uuid), 'queue:retry took the row back onto the queue');
    }
}
