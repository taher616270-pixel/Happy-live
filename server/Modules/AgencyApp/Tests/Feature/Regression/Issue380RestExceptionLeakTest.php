<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Services\Domain\AgencyHostInviteService;
use Modules\AgencyApp\Services\Domain\AgencyService;
use Modules\Profile\PersonalData\Services\CountryService;
use Modules\Mall\Services\MallService;
use Modules\Mall\Services\PackService;
use Modules\Games\Http\Controllers\CoinGameArchiveReportController;
use Modules\Profile\PersonalData\Http\Controllers\CountryController;
use Modules\Mall\Http\Controllers\Api\PackController;
use App\Http\Controllers\Api\V1\ProfileNameController;
use Modules\AgencyApp\Http\Controllers\Api\V2\AgencyController;
use App\Http\Controllers\QueueMonitorController;
use App\Services\UserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\AgencyApp\Http\Controllers\Api\V2\AgencyAppController;
use Modules\AgencyApp\Http\Controllers\Api\V2\Dashboard\AgencyAppController as AgencyAppDashboardController;
use Modules\AgencyApp\Http\Controllers\Api\V2\Dashboard\AgencyHostInviteController;
use Modules\HostLevel\Http\Controllers\api\HostLevelController;
use Modules\HostLevel\Http\Services\HostLevelService;
use Modules\Music\Http\Controllers\MusicController;
use Modules\Music\Services\MusicService;
use Modules\Reals\Http\Controllers\RealsController;
use Modules\Reals\Http\Services\RealsService;
use Modules\Vip\Http\Controllers\Api\VipController;
use Modules\Vip\Services\Api\VipService;
use Modules\Tasks\Http\Controllers\TaskCompleteController;
use Modules\Tasks\Services\TaskProgressService;
use Modules\Tasks\Services\TaskService;
use Modules\DailyPrize\Http\Controllers\Api\DailyGiftController;
use App\Models\User;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#380 (batch 5: everything left over). Every
 * fix here follows the audit already established in earlier batches - read
 * every `throw new` site the catch can reach before touching it - and every
 * test forces a real exception dynamically (no source-text assertions, per
 * the standing rule since batch 3's review).
 *
 * Two techniques:
 *  - Constructor-injected services are mocked via the container
 *    ($this->mock()), resolving the controller with app() so the mock is
 *    actually used.
 *  - Controllers/services with no injected seam (raw DB/Eloquent queries)
 *    get a real QueryException by renaming the target table for the
 *    duration of the call, in a try/finally.
 */
class Issue380RestExceptionLeakTest extends TestCase
{
    private function withTableBroken(string $table, callable $callback)
    {
        $tmp = $table . '_qa380_' . uniqid();
        DB::statement("RENAME TABLE {$table} TO {$tmp}");
        try {
            return $callback();
        } finally {
            DB::statement("RENAME TABLE {$tmp} TO {$table}");
        }
    }

    private function jsonOf($response): array
    {
        return json_decode($response->getContent(), true);
    }

    // ---- AgencyController (V2) -----------------------------------------------

    public function test_agency_controller_hides_a_real_internal_exception(): void
    {
        $marker = 'internal-agency-failure-' . uniqid();
        $this->mock(AgencyService::class, function ($mock) use ($marker) {
            $mock->shouldReceive('joinAgency')->once()->andThrow(new \RuntimeException($marker));
        });
        Log::spy();

        $user = \App\Models\User::factory()->create(['is_bd' => 0]);
        $request = Request::create('/', 'POST', ['agency_id' => 1]);
        $request->setUserResolver(fn () => $user);
        \Illuminate\Support\Facades\Cache::put('host_agency', 1);

        $response = app(AgencyController::class)->joinRequest($request);
        $body = $this->jsonOf($response);

        $this->assertStringNotContainsString($marker, $body['message']);
        $this->assertSame(__('api_responses.something_went_wrong'), $body['message']);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn ($logged, $ctx = []) => $logged === 'AgencyController: request failed'
                && ($ctx['error'] ?? null) === $marker);
    }

    public function test_agency_controller_still_forwards_the_safe_exception_class(): void
    {
        $safe = 'user must be in this agency';
        $this->mock(AgencyService::class, function ($mock) use ($safe) {
            $mock->shouldReceive('joinAgency')->once()->andThrow(new \Exception($safe));
        });

        $user = \App\Models\User::factory()->create(['is_bd' => 0]);
        $request = Request::create('/', 'POST', ['agency_id' => 1]);
        $request->setUserResolver(fn () => $user);
        \Illuminate\Support\Facades\Cache::put('host_agency', 1);

        $response = app(AgencyController::class)->joinRequest($request);
        $body = $this->jsonOf($response);

        $this->assertSame($safe, $body['message']);
    }

    // ---- AgencyAppController (V2 root + Dashboard) ---------------------------

    public function test_agency_app_controller_hides_a_real_internal_exception(): void
    {
        $marker = 'internal-agencyapp-failure-' . uniqid();
        $this->mock(AgencyService::class, function ($mock) use ($marker) {
            $mock->shouldReceive('leaveAgency')->once()->andThrow(new \RuntimeException($marker));
        });
        Log::spy();

        $user = \App\Models\User::factory()->make(['id' => 1]);
        $user->setRelation('agency', (object) ['id' => 1]);
        $request = Request::create('/', 'POST');
        $request->setUserResolver(fn () => $user);

        $response = app(AgencyAppController::class)->leave_agency($request);
        $body = $this->jsonOf($response);

        $this->assertStringNotContainsString($marker, $body['message']);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn ($logged, $ctx = []) => $logged === 'AgencyAppController: request failed'
                && ($ctx['error'] ?? null) === $marker);
    }

    public function test_agency_app_dashboard_controller_hides_a_real_internal_exception(): void
    {
        $marker = 'internal-agencyapp-dash-failure-' . uniqid();
        $this->mock(AgencyService::class, function ($mock) use ($marker) {
            $mock->shouldReceive('dataAgency')->once()->andThrow(new \RuntimeException($marker));
        });
        Log::spy();

        $response = app(AgencyAppDashboardController::class)->agency_data(Request::create('/', 'GET'));
        $body = $this->jsonOf($response);

        $this->assertStringNotContainsString($marker, $body['message']);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn ($logged, $ctx = []) => $logged === 'AgencyAppController (Dashboard): request failed'
                && ($ctx['error'] ?? null) === $marker);
    }

    // ---- AgencyHostInviteController -------------------------------------------

    public function test_agency_host_invite_controller_hides_a_real_internal_exception(): void
    {
        $marker = 'internal-invite-failure-' . uniqid();
        $this->mock(AgencyHostInviteService::class, function ($mock) use ($marker) {
            $mock->shouldReceive('hostInvitation')->once()->andThrow(new \RuntimeException($marker));
        });
        Log::spy();

        $response = app(AgencyHostInviteController::class)->agencyHostInvitation(Request::create('/', 'GET'));
        $body = $this->jsonOf($response);

        $this->assertStringNotContainsString($marker, $body['message']);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn ($logged, $ctx = []) => $logged === 'AgencyHostInviteController: request failed'
                && ($ctx['error'] ?? null) === $marker);
    }

    // ---- HostLevelController --------------------------------------------------

    public function test_host_level_controller_hides_a_real_internal_exception(): void
    {
        $marker = 'internal-hostlevel-failure-' . uniqid();
        $this->mock(HostLevelService::class, function ($mock) use ($marker) {
            $mock->shouldReceive('pickHostLevel')->once()->andThrow(new \RuntimeException($marker));
        });
        Log::spy();

        $user = \App\Models\User::factory()->make(['id' => 1]);
        $request = Request::create('/', 'POST', ['host_level_id' => 1]);
        $request->setUserResolver(fn () => $user);

        $response = app(HostLevelController::class)->pick($request);
        $body = $this->jsonOf($response);

        $this->assertStringNotContainsString($marker, $body['message']);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn ($logged, $ctx = []) => $logged === 'HostLevelController::pick failed'
                && ($ctx['error'] ?? null) === $marker);
    }

    // ---- CountryController -------------------------------------------------------

    public function test_country_controller_hides_a_real_internal_exception(): void
    {
        $marker = 'internal-country-failure-' . uniqid();
        $this->mock(CountryService::class, function ($mock) use ($marker) {
            $mock->shouldReceive('changeRequest')->once()->andThrow(new \RuntimeException($marker));
        });
        Log::spy();

        $countryId = DB::table('countries')->insertGetId(array_filter([
            'name' => 'QA-380-country-' . uniqid(), 'e_name' => 'QA-380-country', 'status' => 1,
            'iso' => 'Q-' . uniqid(), 'iso3' => 'Q3-' . uniqid(), 'phone_code' => '000',
            'language' => 'en', 'flag' => '', 'continent_name' => 'QA', 'e_continent_name' => 'QA',
        ], fn ($v, $k) => \Illuminate\Support\Facades\Schema::hasColumn('countries', $k), ARRAY_FILTER_USE_BOTH));

        $user = \App\Models\User::factory()->create(['country_id' => 999999]);
        $request = Request::create('/', 'POST', ['country_id' => $countryId]);
        $request->setUserResolver(fn () => $user);

        $response = app(CountryController::class)->changeRequest($request);
        $body = $this->jsonOf($response);

        $this->assertStringNotContainsString($marker, $body['message']);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn ($logged, $ctx = []) => $logged === 'CountryController::changeRequest failed'
                && ($ctx['error'] ?? null) === $marker);
    }

    // ---- PackController ----------------------------------------------------------

    public function test_pack_controller_hides_a_real_internal_exception(): void
    {
        $marker = 'internal-pack-failure-' . uniqid();
        $this->mock(PackService::class, function ($mock) use ($marker) {
            $mock->shouldReceive('usedPack')->once()->andThrow(new \RuntimeException($marker));
        });
        Log::spy();

        $user = \App\Models\User::factory()->make(['id' => 1]);
        $request = Request::create('/', 'POST', ['item_id' => 1]);
        $request->setUserResolver(fn () => $user);

        $response = app(PackController::class)->usePackItem($request);
        $body = $this->jsonOf($response);

        $this->assertStringNotContainsString($marker, $body['message']);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn ($logged, $ctx = []) => $logged === 'PackController: request failed'
                && ($ctx['error'] ?? null) === $marker);
    }

    // ---- ProfileNameController --------------------------------------------------------

    public function test_profile_controller_hides_a_real_internal_exception(): void
    {
        $marker = 'internal-profile-failure-' . uniqid();
        \App\Support\ProfileUpdateParts::flush();
        \App\Support\ProfileUpdateParts::register('qa380', fn () => ['qa380' => ['nullable']], function () use ($marker) {
            throw new \RuntimeException($marker);
        });
        Log::spy();

        $user = \App\Models\User::factory()->create();
        $request = \App\Http\Requests\Api\V1\Profile\ProfileNameRequest::create('/', 'POST', ['name' => 'x', 'qa380' => 'x']);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->setUserResolver(fn () => $user);
        $request->validateResolved();

        $response = app(ProfileNameController::class)->update($request);
        $body = $this->jsonOf($response);

        $this->assertStringNotContainsString($marker, $body['message']);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn ($logged, $ctx = []) => $logged === 'ProfileNameController::update failed'
                && ($ctx['error'] ?? null) === $marker);
    }

    // ---- MusicController ------------------------------------------------------------

    public function test_music_controller_hides_a_real_internal_exception(): void
    {
        $marker = 'internal-music-failure-' . uniqid();
        $this->mock(MusicService::class, function ($mock) use ($marker) {
            $mock->shouldReceive('create')->once()->andThrow(new \RuntimeException($marker));
        });
        Log::spy();

        $user = \App\Models\User::factory()->make(['id' => 1]);
        $request = Request::create('/', 'POST', ['url' => 'music/qa-380-' . uniqid() . '.mp3']);
        $request->setUserResolver(fn () => $user);

        $response = app(MusicController::class)->store($request);
        $body = $this->jsonOf($response);

        $this->assertStringNotContainsString($marker, $body['message']);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn ($logged, $ctx = []) => $logged === 'MusicController::store failed'
                && ($ctx['error'] ?? null) === $marker);
    }

    // ---- RealsController --------------------------------------------------------

    public function test_reals_controller_hides_a_real_internal_exception(): void
    {
        $marker = 'internal-reals-failure-' . uniqid();
        $this->mock(RealsService::class, function ($mock) use ($marker) {
            $mock->shouldReceive('update')->once()->andThrow(new \RuntimeException($marker));
        });
        Log::spy();

        $response = app(RealsController::class)->update(1, Request::create('/', 'POST', ['description' => 'x']));
        $body = $this->jsonOf($response);

        $this->assertStringNotContainsString($marker, $body['message']);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn ($logged, $ctx = []) => $logged === 'RealsController::update failed'
                && ($ctx['error'] ?? null) === $marker);
    }

    public function test_reals_controller_still_forwards_the_safe_exception_class(): void
    {
        $safe = 'Reel not found';
        $this->mock(RealsService::class, function ($mock) use ($safe) {
            $mock->shouldReceive('update')->once()->andThrow(new \Exception($safe));
        });

        $response = app(RealsController::class)->update(1, Request::create('/', 'POST', ['description' => 'x']));
        $body = $this->jsonOf($response);

        $this->assertSame($safe, $body['message']);
    }

    // ---- HandlesApiExceptions (via VipController) ------------------------------

    public function test_vip_controller_wrap_hides_a_real_internal_exception(): void
    {
        $marker = 'internal-vip-failure-' . uniqid();
        $this->mock(VipService::class, function ($mock) use ($marker) {
            $mock->shouldReceive('userVip')->once()->andThrow(new \RuntimeException($marker));
        });
        Log::spy();

        $response = app(VipController::class)->vip_use(Request::create('/', 'POST', ['vip_id' => 1]));
        $body = $this->jsonOf($response);

        $this->assertStringNotContainsString($marker, $body['message']);
        $this->assertSame(__('api_responses.something_went_wrong'), $body['message']);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn ($logged, $ctx = []) => $logged === 'HandlesApiExceptions::wrap failed'
                && ($ctx['error'] ?? null) === $marker);
    }

    public function test_vip_controller_wrap_still_forwards_the_safe_exception_class(): void
    {
        $safe = 'vip not available';
        $this->mock(VipService::class, function ($mock) use ($safe) {
            $mock->shouldReceive('userVip')->once()->andThrow(new \Exception($safe));
        });

        $response = app(VipController::class)->vip_use(Request::create('/', 'POST', ['vip_id' => 1]));
        $body = $this->jsonOf($response);

        $this->assertSame($safe, $body['message']);
    }

    // ---- MallService (via a minimal direct call, no controller wraps it) -----

    /**
     * Runs a real MallService::buyWares() whose coin-log write is broken, and
     * returns every `Log::error` call the request made, in order, as
     * [message, context].
     *
     * Log::spy() cannot be asked for the arguments of the calls it recorded,
     * and `shouldHaveReceived('error')->once()` counts EVERY error-level call
     * the request made - the ->withArgs() filter is not applied to the count
     * (the failure reads "error(<Any Arguments>) ... called 4 times"). A
     * purchase touches level, counter and coin-log code that can log its own
     * errors for reasons that have nothing to do with #380, so the pin has to
     * look at the one log it is about, not at the total.
     *
     * @param  (callable(): void)|null  $noiseBeforeTheBuy  runs inside the broken-table window, before the buy
     * @param  array<string, mixed>|null  $body  receives the decoded client response
     * @return list<array{0: string, 1: array}>
     */
    private function buyWareWithBrokenCoinLog(?callable $noiseBeforeTheBuy = null, ?array &$body = null): array
    {
        $errors = [];
        Log::spy()->shouldReceive('error')->andReturnUsing(
            function ($message, $context = []) use (&$errors) {
                $errors[] = [(string) $message, (array) $context];
            }
        );

        $user = \App\Models\User::factory()->create(['coin_balance' => 100000]);
        $wareId = (int) DB::table('wares')->insertGetId([
            'name'       => 'QA-380-WARE',
            'type'       => 5,
            'get_type'   => 4,
            'enable'     => 1,
            'price'      => 700,
            'expire'     => 30,
            'num'        => 1,
            'exp'        => 0,
            'level'      => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // buyWares() has no pack for this buyer, so it lands in
        // createBoughtPack(): the read that decides that (packRepository's
        // userPack()) happens BEFORE the try/catch that is #380's fix, so
        // breaking `packs` itself would throw uncaught. Break
        // `user_coin_logs` instead - it is only written inside the
        // transaction, after the pack insert, still inside the try/catch.
        $response = $this->withTableBroken('user_coin_logs', function () use ($user, $wareId, $noiseBeforeTheBuy) {
            if ($noiseBeforeTheBuy !== null) {
                $noiseBeforeTheBuy();
            }

            return app(MallService::class)->buyWares($user, $wareId, 1);
        });
        $body = $this->jsonOf($response);

        return $errors;
    }

    /**
     * The ONE error log #380 adds to this path, found by what it says rather
     * than by how many error-level lines the whole request happened to write.
     *
     * @param  list<array{0: string, 1: array}>  $errors
     * @return array<string, mixed> its context
     */
    private function theMallPurchaseFailedContext(array $errors): array
    {
        $everything = implode(' || ', array_column($errors, 0)) ?: '(no error log at all)';
        $ours = array_values(array_filter($errors, fn ($e) => $e[0] === 'MallService: purchase failed'));

        $this->assertCount(
            1,
            $ours,
            "'MallService: purchase failed' must be logged exactly once. Every error log this request wrote: {$everything}"
        );

        return $ours[0][1];
    }

    public function test_mall_service_buy_wares_hides_a_real_internal_exception(): void
    {
        $errors = $this->buyWareWithBrokenCoinLog(null, $body);

        $this->assertStringNotContainsString('user_coin_logs', $body['message']);
        $this->assertSame(__('api_responses.something_went_wrong'), $body['message']);

        $context = $this->theMallPurchaseFailedContext($errors);

        // The raw exception goes to the log with its class and its text...
        $this->assertTrue(
            is_string($context['class'] ?? null) && is_a($context['class'], \Throwable::class, true),
            'the log context must name the real exception class'
        );
        $this->assertNotSame('', trim((string) ($context['error'] ?? '')), 'the log context must carry the raw exception text');

        // ...and the client gets none of it.
        $this->assertStringNotContainsString((string) $context['error'], $body['message']);
        $this->assertStringNotContainsString($context['class'], $body['message']);
    }

    /**
     * An error log from somewhere else in the same request is not a reason for
     * this pin to move. Three unrelated error-level lines written during the
     * purchase must change neither the verdict nor the count of OUR log - a
     * request that reads "called 4 times" is exactly this shape.
     */
    public function test_mall_service_log_pin_ignores_unrelated_error_logs_in_the_same_request(): void
    {
        $errors = $this->buyWareWithBrokenCoinLog(function () {
            Log::error('unrelated A', ['n' => 1]);
            Log::error('unrelated B', ['n' => 2]);
            Log::error('unrelated C', ['n' => 3]);
        }, $body);

        $this->assertGreaterThanOrEqual(4, count($errors), 'the noise must really have reached the logger');
        $this->assertSame(__('api_responses.something_went_wrong'), $body['message']);
        $this->theMallPurchaseFailedContext($errors);
    }

    // ---- CoinGameArchiveReportController (no injected service; real DB break)

    public function test_coin_game_archive_report_controller_hides_a_real_internal_failure(): void
    {
        Log::spy();

        // orderDetails() queries coin_game_users_archive directly; that is
        // the site that was still leaking `'Server error: ' . $e->getMessage()`
        // straight to the client.
        $response = $this->withTableBroken(
            'coin_game_users_archive',
            fn () => app(CoinGameArchiveReportController::class)->orderDetails(Request::create('/', 'GET', ['order_id' => 'qa-380']))
        );
        $body = $this->jsonOf($response);

        $this->assertStringNotContainsString('coin_game_users_archive', $body['errorMsg'] ?? '');
        $this->assertSame(__('api_responses.something_went_wrong'), $body['errorMsg'] ?? null);

        Log::shouldHaveReceived('error')->atLeast()->once();
    }

    // ---- QueueMonitorController (no injected service; real DB break) ----------

    public function test_queue_monitor_controller_hides_a_real_internal_failure(): void
    {
        Log::spy();

        $response = $this->withTableBroken(
            'jobs',
            fn () => app(QueueMonitorController::class)->queueStatus()
        );
        $body = $this->jsonOf($response);

        $this->assertStringNotContainsString('jobs', $body['message']);
        $this->assertSame(__('api_responses.something_went_wrong'), $body['message']);

        Log::shouldHaveReceived('error')->atLeast()->once();
    }

    // ---- Modules/Tasks (real DB triggers; no source of its own to throw) ------

    public function test_task_progress_service_get_days_hides_a_real_internal_failure(): void
    {
        Log::spy();

        $user = User::factory()->create(['total_points' => 0]);

        $response = $this->withTableBroken(
            'days',
            fn () => app(TaskProgressService::class)->getDays($user->id)
        );
        $body = $this->jsonOf($response);

        $this->assertStringNotContainsString('days', $body['message']);
        $this->assertSame(__('api_responses.something_went_wrong'), $body['message']);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn ($logged, $ctx = []) => $logged === 'TaskProgressService: fetch failed');
    }

    public function test_task_service_collect_task_points_hides_a_real_internal_exception(): void
    {
        Log::spy();

        $user = User::factory()->create(['total_points' => 0]);

        // A taskId that cannot exist makes dailyTaskRepo->findOrFail() throw
        // a real ModelNotFoundException - this method throws nothing of its
        // own, so every exception reaching its catch is internal.
        $response = app(TaskService::class)->collectTaskPoints(PHP_INT_MAX, $user->id);
        $body = $this->jsonOf($response);

        $this->assertStringNotContainsString('No query results', $body['message']);
        $this->assertSame(__('api_responses.something_went_wrong'), $body['message']);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn ($logged, $ctx = []) => $logged === 'TaskService::collectTaskPoints failed');
    }

    public function test_task_complete_controller_hides_a_real_internal_exception(): void
    {
        $marker = 'internal-task-failure-' . uniqid();
        $this->mock(TaskService::class, function ($mock) use ($marker) {
            $mock->shouldReceive('collectTaskPoints')->once()->andThrow(new \RuntimeException($marker));
        });
        Log::spy();

        $user = User::factory()->create();
        $request = Request::create('/', 'POST');
        $request->setUserResolver(fn () => $user);

        $response = app(TaskCompleteController::class)->collectTaskPoints(1, $request, app(DailyGiftController::class));
        $body = $this->jsonOf($response);

        $this->assertStringNotContainsString($marker, $body['message']);
        $this->assertSame(__('api_responses.something_went_wrong'), $body['message']);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn ($logged, $ctx = []) => $logged === 'TaskCompleteController::collectTaskPoints failed');
    }
}
