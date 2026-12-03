<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Jobs\SendNotificationEmail;
use App\Models\Setting;
use App\Models\User;
use App\Services\Mail\RuntimeMailer;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use App\Services\Notifications\Notifier;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

/**
 * A burst bigger than the global mail limit (120 a minute) on the real `database` queue and a real `queue:work`: a job the limit puts back
 * is DELAYED, never counted against its tries, so every email goes out and none lands in failed_jobs (a mass ban notice is a `system` email).
 */
class NotificationEmailBurstTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (! \Illuminate\Support\Facades\Schema::hasTable('jobs') || ! \Illuminate\Support\Facades\Schema::hasTable('failed_jobs')) {
            $this->markTestSkipped('The jobs tables are not in this database.');
        }
        Cache::flush();
        NotificationTypes::flush();
        NotificationTemplates::plantBase();
        $values = ['mail_driver' => 'smtp', 'smtp_host' => 'mail.example.test', 'mail_from_address' => 'noreply@example.test'];
        \App\Helpers\Common::withGuardedKeyWrite(function () use ($values): void {
            foreach ($values as $key => $value) {
                Setting::updateOrCreate(['key' => $key], ['value' => $value]);
                SettingsService::forgetSettingCaches($key);
            }
        });
        config(['mail.mailers.smtp.host' => 'mail.example.test', 'mail.from.address' => 'noreply@example.test', 'queue.default' => 'database']);
        DB::table('jobs')->delete();
        DB::table('failed_jobs')->delete();
    }

    public function test_a_burst_over_the_global_limit_loses_no_email_and_fails_no_job(): void
    {
        $ids = [];
        for ($i = 0; $i < 400; $i++) {
            $ids[] = User::factory()->create(['lan' => 'en', 'notification_id' => null, 'is_logout' => 0, 'email' => 'burst' . $i . uniqid() . '@example.test', 'email_verified_at' => now()])->id;
        }
        $sent = 0;
        $mailer = Mockery::mock(RuntimeMailer::class)->makePartial();
        $mailer->shouldReceive('configured')->andReturn(true);
        $mailer->shouldReceive('send')->andReturnUsing(function () use (&$sent) {
            $sent++;
        });
        $this->app->instance(RuntimeMailer::class, $mailer);

        Notifier::send('password_changed', $ids);
        $queued = DB::table('jobs')->count();
        $this->assertSame(400, $queued);

        for ($minute = 1; $minute <= 6 && DB::table('jobs')->count() > 0; $minute++) {
            Artisan::call('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 4096]); // the worker quits after one job once the process holds 128 MB, which a long suite run does
            DB::table('jobs')->update(['available_at' => 0, 'reserved_at' => null]); // a minute passes: what the limit delayed is due
            Cache::flush();
        }

        $this->assertSame(0, DB::table('failed_jobs')->count(), 'a job the rate limit delayed is not a failed job');
        $this->assertSame(400, $sent, 'every email of the burst is sent');
    }

    public function test_the_job_waits_for_the_limit_instead_of_using_up_its_tries(): void
    {
        $job = new SendNotificationEmail(1, 'support', 'T', 'B', 'App');

        $this->assertSame(0, $job->tries, 'a delay by the limit must not count as an attempt');
        $this->assertGreaterThan(now()->addHours(5)->getTimestamp(), $job->retryUntil()->getTimestamp());
        $this->assertSame(3, $job->maxExceptions, 'a real failure still stops after three');
    }
}
