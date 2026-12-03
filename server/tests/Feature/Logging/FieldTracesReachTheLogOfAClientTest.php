<?php

declare(strict_types=1);

namespace Tests\Feature\Logging;

use App\Admin\Controllers\MailSettingsController;
use App\Admin\Controllers\MainController;
use App\Admin\Controllers\PortalHandleController;
use App\Domain\Services\BanEnforcer;
use App\Events\Users\UserActivity;
use App\Features\AppCheckFeatures;
use App\Helpers\Common;
use App\Http\Middleware\AdminAccessControl;
use App\Http\Middleware\AdminRbacGuard;
use App\Jobs\OptimizeMediaJob;
use App\Models\Admin;
use App\Models\Setting;
use App\Models\User;
use App\Services\BanGuard;
use App\Services\Mail\RuntimeMailer;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\PushProviders;
use App\Services\RealtimeGate;
use App\Services\SettingsService;
use App\Support\FcmResponseLog;
use App\Support\I18n\DbBackedLoader;
use App\Support\Rewards\NullPrizeKind;
use Encore\Admin\Layout\Content;
use Illuminate\Cache\RateLimiter;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Translation\FileLoader;
use Mockery;
use Pusher\Pusher;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\LogsInPanelAdministrator;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Concerns\ReadsTheLogOfAClient;
use Tests\TestCase;

/**
 * Every client runs LOG_LEVEL=error (.env.example, Dockerfile-octana), which drops every level below it: a `warning` is written to nothing. Some lines of
 * the base are a TRACE - the only record of a failure the code swallowed, or of a refusal an operator is asked to explain ("the manager was told permission
 * denied") - and a trace that is not written is no trace. Each case below makes the code leave one of them and reads what the log of a client received.
 * Log::spy() would show the call and not the line, which is how they stayed warnings.
 *
 * The lines that stay `warning` are listed one by one, with the reason, in _ops/certificate/base-log-warning-inventory-2026-11-04.md.
 */
final class FieldTracesReachTheLogOfAClientTest extends TestCase
{
    use DatabaseTransactions;
    use LogsInPanelAdministrator;
    use ProvisionsAdminRbac;
    use ReadsTheLogOfAClient;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->theLogOfAClient();
    }

    protected function tearDown(): void
    {
        RealtimeGate::useClient(null);
        parent::tearDown();
    }

    /** a panel account that holds no permission at all */
    private function employee(): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-trace-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA trace',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    // ------------------------------------------------------------ what a line may say of an exception

    private const SECRET = 'victim.person@example.test';

    /**
     * An exception the way the framework builds it: a QueryException carries the SQL with the bound values put in, and the driver's own text (a duplicate entry
     * names the value, a refused login names the account). Its message is where the values are, and a line at `error` is written in the log of every client.
     */
    public static function aQueryThatCarriesAValue(): \Illuminate\Database\QueryException
    {
        return new \Illuminate\Database\QueryException(
            'mysql',
            'insert into `users` (`email`) values (?)',
            [self::SECRET],
            new \PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '" . self::SECRET . "' for key 'users_email_unique'", 23000)
        );
    }

    /** the line holds the class and the code of the exception and none of what its message said */
    private function assertTheLineHoldsNoValue(string $line, string $class, string ...$values): void
    {
        $this->assertStringContainsString('"error":' . json_encode($class), $line);
        $this->assertStringContainsString('"code":', $line);
        foreach ($values as $value) {
            $this->assertStringNotContainsString($value, $line);
        }
        $this->assertStringNotContainsString('SQLSTATE', $line);
        $this->assertStringNotContainsString(self::SECRET, $line);
    }

    // ------------------------------------------------------------ the harness itself

    public function test_the_log_of_a_client_keeps_an_error_and_drops_a_warning(): void
    {
        Log::warning('a warning of a client');
        Log::error('an error of a client');

        $this->assertCount(1, $this->theClientLogEntries());
        $this->assertTheClientLogHasOneErrorLine('an error of a client');
    }

    // ------------------------------------------------------------ refusals an operator is asked to explain

    public function test_a_refused_portal_action_is_written(): void
    {
        $manager = $this->employee();
        $this->actingAs($manager, 'admin');
        $portal = new class extends PortalHandleController {
            protected function allowedActions(): array
            {
                return [];
            }
        };

        try {
            $portal->handleAction(Request::create('/portal-x/_handle_action_', 'POST', ['_action' => 'App_Admin_Actions_NoSuchAction']));
            $this->fail('the action was not refused');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertTheClientLogHasOneErrorLine('portal action refused', [
            '"reason":"action not allowed on this portal"', '"portal":"portal-x"', '"admin_id":' . $manager->id, '"action":"App_Admin_Actions_NoSuchAction"',
        ]);
    }

    public function test_a_request_the_rbac_guard_refuses_is_written(): void
    {
        $this->actingAs($this->employee(), 'admin');

        try {
            (new AdminRbacGuard())->handle(Request::create('/admin/users/5', 'DELETE'), fn () => response('through'));
            $this->fail('the request was not refused');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertTheClientLogHasOneErrorLine('rbac guard refused', ['"method":"DELETE"', '"path":"admin/users/5"']);
    }

    public function test_a_permission_denied_on_a_panel_list_is_written(): void
    {
        $user = $this->employee();
        $this->actingAs($user, 'admin');
        // an ajax request: the vendor's refusal answers 403, where a page request ends the process behind the pjax layer
        $this->app->instance('request', Request::create('/admin/zz-trace', 'GET', [], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']));
        $controller = new MainController();
        $controller->permission_name = 'zz-trace';

        try {
            $controller->index(new Content());
            $this->fail('the list was not refused');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertTheClientLogHasOneErrorLine("Permission denied for user {$user->id} on zz-trace");
    }

    // ------------------------------------------------------------ the detail goes to the log, not to the page

    private function aMailServerThatRefuses(): RuntimeMailer
    {
        $mailer = Mockery::mock(RuntimeMailer::class)->makePartial();
        $mailer->shouldReceive('configured')->andReturn(true);
        $mailer->shouldReceive('deliverable')->andReturn(true);
        $mailer->shouldReceive('driver')->andReturn('smtp');
        $mailer->shouldReceive('send')->andThrow(new \RuntimeException('535 5.7.8 Authentication failed for qa-account'));

        return $mailer;
    }

    public function test_the_reason_a_test_email_failed_is_written_because_the_page_does_not_show_it(): void
    {
        $this->logInPanelAdministrator();

        app(MailSettingsController::class)->test(Request::create('/admin/mail-settings/test', 'POST', ['test_to' => 'me@example.test']), $this->aMailServerThatRefuses());

        $line = $this->assertTheClientLogHasOneErrorLine('mail settings: the test email failed');
        $this->assertTheLineHoldsNoValue($line, \RuntimeException::class, 'qa-account', 'Authentication failed');
    }

    public function test_the_reason_the_test_email_before_the_otp_confirmation_failed_is_written_too(): void
    {
        $controller = app(MailSettingsController::class);

        $refusal = (new \ReflectionMethod($controller, 'deliveryRefusal'))->invoke($controller, $this->aMailServerThatRefuses(), 'me@example.test');

        $this->assertIsString($refusal, 'the page is told the confirmation stays off');
        $line = $this->assertTheClientLogHasOneErrorLine('mail settings: the test email before the OTP confirmation failed');
        $this->assertTheLineHoldsNoValue($line, \RuntimeException::class, 'qa-account', 'Authentication failed');
    }

    // ------------------------------------------------------------ a failure the code swallows

    public function test_a_failed_step_of_a_ban_is_written_with_its_step_and_the_user(): void
    {
        $user = User::factory()->create();

        $e = $this->aQueryThatCarriesAValue();
        $this->assertStringContainsString(self::SECRET, $e->getMessage(), 'the exception is the broken shape: its message holds the value');

        (new BanEnforcer())->step('revoke tokens', $user, function () use ($e): void {
            throw $e;
        });

        $line = $this->assertTheClientLogHasOneErrorLine('ban enforcement step failed', ['"step":"revoke tokens"', '"user_id":' . $user->id]);
        $this->assertTheLineHoldsNoValue($line, \Illuminate\Database\QueryException::class, 'insert into');
    }

    public function test_a_device_snapshot_of_a_ban_that_could_not_be_dropped_is_written(): void
    {
        $user = User::factory()->create();
        DB::listen(function ($query): void {
            if (str_contains($query->sql, 'bans')) {
                throw FieldTracesReachTheLogOfAClientTest::aQueryThatCarriesAValue();
            }
        });

        BanGuard::invalidate($user);

        $line = $this->assertTheClientLogHasOneErrorLine('ban device snapshot not invalidated');
        $this->assertTheLineHoldsNoValue($line, \Illuminate\Database\QueryException::class, 'insert into', 'Duplicate entry');
    }

    public function test_an_activity_the_base_drops_is_written(): void
    {
        $user = User::factory()->create();

        UserActivity::dispatchAfterCommit($user->id, 'zz_kind_nobody_registered');

        $this->assertTheClientLogHasOneErrorLine("UserActivity dropped: UserActivity kind 'zz_kind_nobody_registered' is not registered", ['"user_id":' . $user->id]);
    }

    public function test_the_app_check_that_could_not_read_the_switches_says_so(): void
    {
        $features = new AppCheckFeatures(null, fn (): array => throw new \PDOException("SQLSTATE[HY000] [1045] Access denied for user 'appgo_prod'@'10.0.0.5'", 1045));

        $features->features();

        $line = $this->assertTheClientLogHasOneErrorLine('app-check: app_features unreadable, registry features reported closed');
        $this->assertTheLineHoldsNoValue($line, \PDOException::class, 'appgo_prod', '10.0.0.5', 'Access denied');
    }

    public function test_the_panel_that_lets_a_request_through_because_the_cache_is_down_says_so(): void
    {
        $limiter = Mockery::mock(RateLimiter::class);
        $limiter->shouldReceive('hit')->andThrow(new \RuntimeException('cache store is down'));

        $response = (new AdminAccessControl($limiter))->handle(Request::create('/admin/users', 'GET'), fn () => response('through'));

        $this->assertSame('through', $response->getContent(), 'the panel is let through when the cache is down');
        $this->assertTheClientLogHasOneErrorLine('Admin access control fail-open: cache unavailable', ['cache store is down']);
    }

    public function test_a_queued_optimisation_of_a_file_that_is_not_there_is_written_with_the_disk_it_looked_in(): void
    {
        (new OptimizeMediaJob('zz-trace/' . uniqid() . '.jpg'))->handle();

        $this->assertTheClientLogHasOneErrorLine('OptimizeMediaJob: file not found', ['"disk":"' . Common::webDisk() . '"']);
    }

    private function updateModelOf(OptimizeMediaJob $job): bool
    {
        return (new \ReflectionMethod($job, 'updateModel'))->invoke($job, 'avatars/new.webp');
    }

    public function test_an_optimisation_whose_row_vanished_says_so_loudly(): void
    {
        $this->assertFalse($this->updateModelOf(new OptimizeMediaJob('avatars/old.jpg', 'avatars', 'avatar', User::class, 2147483000, 'avatar')));

        $this->assertTheClientLogHasOneErrorLine('OptimizeMediaJob: row vanished, keeping the original', ['"id":2147483000', '"path":"avatars/old.jpg"']);
    }

    public function test_an_optimisation_dispatched_without_a_model_says_so(): void
    {
        $this->assertFalse($this->updateModelOf(new OptimizeMediaJob('avatars/old.jpg')));

        $this->assertTheClientLogHasOneErrorLine('OptimizeMediaJob: no model to update, keeping the original', ['"path":"avatars/old.jpg"']);
    }

    // ------------------------------------------------------------ notifications that must never fail their caller

    public function test_a_notification_that_failed_to_send_is_written(): void
    {
        $this->app->instance(Notifier::class, new class(app(PushProviders::class)) extends Notifier {
            public function deliver(string $event, mixed $to, array $vars = [], array $opts = []): array
            {
                throw FieldTracesReachTheLogOfAClientTest::aQueryThatCarriesAValue();
            }
        });

        $result = Notifier::sendSafely('password_changed', 1);

        $this->assertSame('failed', $result['skipped']);
        $line = $this->assertTheClientLogHasOneErrorLine('Notifier: send failed', ['"event":"password_changed"']);
        $this->assertTheLineHoldsNoValue($line, \Illuminate\Database\QueryException::class, 'insert into');
    }

    public function test_a_notice_that_failed_to_render_is_written(): void
    {
        $this->app->instance(Notifier::class, new class(app(PushProviders::class)) extends Notifier {
            public function definition(string $event): ?array
            {
                throw FieldTracesReachTheLogOfAClientTest::aQueryThatCarriesAValue();
            }
        });

        $this->assertNull(Notifier::renderSafely('password_changed'));

        $line = $this->assertTheClientLogHasOneErrorLine('Notifier: render failed', ['"event":"password_changed"']);
        $this->assertTheLineHoldsNoValue($line, \Illuminate\Database\QueryException::class, 'insert into');
    }

    public function test_a_notification_of_an_event_nobody_defined_is_written(): void
    {
        $result = Notifier::send('zz_no_such_event_key', [1]);

        $this->assertSame('unknown_event', $result['skipped']);
        $this->assertTheClientLogHasOneErrorLine('Notifier: unknown event', ['"event":"zz_no_such_event_key"']);
    }

    public function test_an_email_the_queue_would_not_take_is_written(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('jobs')) {
            $this->markTestSkipped('The jobs table is not in this database.');
        }
        NotificationTypes::flush();
        NotificationTemplates::plantBase();
        \App\Helpers\Common::withGuardedKeyWrite(function (): void {
            foreach (['mail_driver' => 'smtp', 'smtp_host' => 'mail.example.test', 'mail_from_address' => 'noreply@example.test'] as $key => $value) {
                Setting::updateOrCreate(['key' => $key], ['value' => $value]);
                SettingsService::forgetSettingCaches($key);
            }
        });
        $mailer = Mockery::mock(RuntimeMailer::class)->makePartial();
        $mailer->shouldReceive('configured')->andReturn(true);
        $this->app->instance(RuntimeMailer::class, $mailer);
        // a queue that is down: its table is not there
        config(['queue.default' => 'database', 'queue.connections.database.table' => 'zz_no_such_jobs_table']);
        $user = User::factory()->create(['lan' => 'en', 'notification_id' => null, 'is_logout' => 0, 'email' => 'trace' . uniqid() . '@example.test', 'email_verified_at' => now()]);

        $result = Notifier::send('password_changed', [$user->id]);

        $this->assertSame(0, $result['email'], 'no email was queued');
        $line = $this->assertTheClientLogHasOneErrorLine('Notifier: email not queued', ['"event":"password_changed"']);
        $this->assertTheLineHoldsNoValue($line, \Illuminate\Database\QueryException::class, 'insert into');
    }

    // ------------------------------------------------------------ realtime

    public function test_a_failed_cut_of_the_realtime_connections_is_written_without_what_pusher_said(): void
    {
        $client = Mockery::mock(Pusher::class);
        $client->shouldReceive('terminateUserConnections')->andThrow(new \RuntimeException('POST https://x?auth_signature=TOPSECRET failed'));
        RealtimeGate::useClient($client);

        $this->assertFalse(RealtimeGate::terminate(7));

        $line = $this->assertTheClientLogHasOneErrorLine('realtime terminate failed', ['"user_id":7', '"error":"RuntimeException"']);
        $this->assertStringNotContainsString('TOPSECRET', $line);
    }

    public function test_a_failed_publish_of_one_realtime_event_is_written_without_what_pusher_said(): void
    {
        $client = Mockery::mock(Pusher::class);
        $client->shouldReceive('trigger')->andThrow(new \RuntimeException('auth_signature=TOPSECRET'));
        RealtimeGate::useClient($client);

        $this->assertFalse(RealtimeGate::trigger('private-zz', 'zz.event', ['a' => 1]));

        $line = $this->assertTheClientLogHasOneErrorLine('realtime trigger failed', ['"error":"RuntimeException"']);
        $this->assertStringNotContainsString('TOPSECRET', $line);
    }

    public function test_a_failed_publish_of_a_batch_of_realtime_events_is_written_without_what_pusher_said(): void
    {
        $client = Mockery::mock(Pusher::class);
        $client->shouldReceive('triggerBatch')->andThrow(new \RuntimeException('auth_signature=TOPSECRET'));
        RealtimeGate::useClient($client);

        $this->assertFalse(RealtimeGate::triggerBatch([['channel' => 'private-zz', 'name' => 'zz.event', 'data' => 1]]));

        $line = $this->assertTheClientLogHasOneErrorLine('realtime trigger batch failed', ['"error":"RuntimeException"']);
        $this->assertStringNotContainsString('TOPSECRET', $line);
    }

    // ------------------------------------------------------------ the rest

    public function test_a_push_fcm_rejected_is_written_with_the_end_of_the_token_only(): void
    {
        $body = json_encode(['error' => ['code' => 404, 'message' => 'Requested entity was not found.', 'status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]]);

        FcmResponseLog::record('send_firebase_notification', 'abcdefghijklmnop-SECRETTAIL', 404, $body);

        $line = $this->assertTheClientLogHasOneErrorLine('FCM send failed', ['"status":404', '"error_code":"UNREGISTERED"', '...CRETTAIL']);
        $this->assertStringNotContainsString('abcdefghijklmnop', $line);
    }

    public function test_a_worker_that_serves_language_files_because_the_database_is_unreachable_says_so_once(): void
    {
        (new \ReflectionProperty(DbBackedLoader::class, 'warned'))->setValue(null, false);
        $loader = new class(new FileLoader(new Filesystem(), lang_path())) extends DbBackedLoader {
            protected function fetch(string $locale): array
            {
                throw FieldTracesReachTheLogOfAClientTest::aQueryThatCarriesAValue();
            }
        };

        $loader->load('en', 'zz-trace');
        $loader->load('en', 'zz-trace');

        $line = $this->assertTheClientLogHasOneErrorLine('i18n: translation database layer unavailable, serving language files only', ['"locale":"en"']);
        $this->assertTheLineHoldsNoValue($line, \Illuminate\Database\QueryException::class, 'insert into');
    }

    public function test_a_prize_nothing_serves_is_written_when_it_is_not_given_and_when_it_is_not_taken_back(): void
    {
        $user = User::factory()->create();
        $kind = new NullPrizeKind('zz_prize');

        $this->assertFalse($kind->grant($user, (object) ['id' => 5], null));
        $kind->revoke($user, 5, 'zz');

        $this->assertTheClientLogHasOneErrorLine("PrizeKind: nothing serves 'zz_prize', the prize was not given", ['"user_id":' . $user->id, '"item_id":5']);
        $this->assertTheClientLogHasOneErrorLine("PrizeKind: nothing serves 'zz_prize', the prize was not taken back", ['"user_id":' . $user->id]);
    }
}
