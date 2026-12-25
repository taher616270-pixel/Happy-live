<?php

namespace Modules\VoiceRooms\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use Modules\RoomBackgrounds\Entities\Background;
use Modules\VoiceRooms\Database\Factories\RoomFactory;
use Carbon\Carbon;
use Illuminate\Support\Facades\Route;
use Modules\RoomBoom\Entities\TotalRoomGift;
use PHPUnit\Framework\Attributes\Group;

/**
 * The one-off repair/backfill/migration endpoints that
 * lived as closures in routes/web.php, app/Admin/routes.php and
 * app/Admin/preview-routes.php.
 *
 * Why they had to go rather than stay "just in case"
 * -------------------------------------------------
 * They were pinned to events that ended (a bag-gift bug, two RoomCup days, a gift-price window, one country, one
 * user), or they backfilled a column that the live
 * write path has since populated on every insert. They were also unmaintained,
 * so the schema moved underneath them:
 *
 *   /fix-bag-gifts debited monthly_diamond_receives on (user_id, month, year)
 *   with no agency_id. After 2026_08_31_150000 split that counter per agency, a
 *   host who changed agency mid-month owns more than one row for the month, and
 *   that UPDATE subtracted the gift price from EVERY one of them. Clicking a
 *   five-month-old repair link would have corrupted live balances.
 *
 * Matching is by URI path SEGMENT RUN, not by literal string, so re-adding one
 * of these under a different parameter name (`/fix-gift-logs/{mode}` instead of
 * `/fix-gift-logs/run`), under a different HTTP verb, or nested behind an admin
 * prefix still fails here.
 */
#[Group('needs:Gifts')]
#[Group('needs:Levels')]
#[Group('needs:LuckyGifts')]
#[Group('needs:Mall')]
#[Group('needs:RoomBoom')]
#[Group('needs:Vip')]
class OneOffRepairRoutesPurgeTest extends RegressionTestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Gifts', 'Levels', 'LuckyGifts', 'Mall', 'RoomBoom', 'Vip');
    }

    /**
     * First segment(s) of every purged endpoint. A route fails the guard when
     * its URI contains this run of segments anywhere, with or without further
     * segments after it.
     */
    private const PURGED_URI_PREFIXES = [
        // routes/web.php — hardcoded primary keys / timestamps from a finished event
        'update-need',                  // VipPrivilege::find(2,3,4,7,8,...) en_name seed
        'user-salaries-test',           // hardcoded uid 1406
        'count-invite-codes',           // hardcoded 'Apr 19, 4:27 PM'
        'remove-new-country',           // hardcoded country id 488, then deletes it
        'codapay/create-payment',       // hardcoded userId 123 against the live gateway URL
        'total-room-gift',              // hardcoded start 09/02/2026
        'fix-bag-gifts',                // created_at >= '2026-03-19' + the agency_id double-debit
        'backfill-roomcup-rewards',     // startDate = endDate = '2026-04-05' / '2026-04-06'
        'fix-gift-prices',              // created_at >= '2026-05-01'
        'fix-gift-logs',                // the "100% instead of 10%" lucky-gift incident
        'fix-charges-usd',              // self-described "historical repair"
        'update-reward-dates',          // one-way rewrite of every room_cup_rewards timestamp

        // routes/web.php — schema backfills the live write path now does itself
        'migrate-home-carousel',        // home_carousels.display_* -> home_carousel_displays
        'update-banner-display',        // same migration, second half
        'fix-bans-user-id',             // bans.uid -> bans.user_id
        'assign-country-bd',            // bds.parent_id, now derived in BdController on save
        'emoji-image-type',             // emojis.image_type, now set by MediaTypeForm::autoDetect
        'fix-paid-usd',                 // coin_logs.paid_usd, now set on every charge path
        'change_agencies_type',         // agencies.Shipping_agency/Host_agency -> agencies.type
        'change_agencies_type_test',
        'update-user-type',             // users.type_user, now set by UserHandling
        'owner-agency-users',           // the read-only detector for update-user-type
        'migrate-bd-salaries',          // dispatched onto a queue no worker serves

        // routes/web.php — superseded by an artisan command
        'fix-receiver-levels',          // RecalculateStuckLevels / RecalculateStuckUserLevels
        'update-user-follow-counts',    // RecalcFollowCounters
        'archive-old-coin-games',       // coin_game:archive, scheduled daily
        'clean-gift-logs',              // job hard-pinned to the 2025-07-31..2025-08-30 window

        // routes/web.php — money mutation with no idempotency key
        'remove-minus',                 // re-inserts compensating bd/agency salary rows on every hit

        // routes/web.php — debug probe, no auth
        'week-zone',

        // app/Admin/routes.php
        'convert-is_gold',              // users.image_color_id backfill ending in dD("goold")

        // ---------------------------------------------------------------
        // The endpoints that were not
        // pinned to a date, so they read as "still useful". They are not.
        // ---------------------------------------------------------------

        // A tool that silently overwrites a decision a human made by hand.
        // update/countries set status=1 for every country that has a user and
        // status=0 for every country that does not — but country status is an
        // admin switch (app/Admin/Controllers/CountryController.php:97, and the
        // form default at :237). One click un-launched every country the team
        // had opened ahead of its first signup.
        'update/countries',

        // Two spellings of the same sweep, neither idempotent-safe.
        // /users-without-admin/reset mass-ran update([$flag => 0]) over
        // is_bd / is_super_admin / is_area_manager for every user with no
        // matching admin_users row — stripping admin rights with no dry run,
        // no per-row log and no way back. /users/sync-bd
        // (UserService::syncBDUsers) is the same sweep narrowed to is_bd.
        'users-without-admin',
        'users/sync-bd',

        // Reconciled two sources of truth for the same number
        // (users_wallets.cut_amount vs SUM(user_target_earnings.cut_amount)) by
        // writing the difference into the current month's salary row — with no
        // transaction and no lock on a money column, so two overlapping runs
        // both read the old sum and both post the correction.
        // The fix is one source of truth, not a reconciler.
        'update-user-cut-amount',
        'count-user-cut-amount',

        // Ran CleanupDuplicateOrdersJob->handle() inline in the web request
        // (DELETE from coin_game_users_archive + coin_balance increments). The job and its only
        // dispatcher (CoinGameArchiveReportController::triggerCleanup) were deleted:
        // nothing reached either. The URI stays here as the guard against the route coming back.
        'duplicate-cleanup',

        // Artisan::call wrapper around the Room Cup rewards command. Room Cup
        // was deleted and Room Target replaced it; neither the
        // route nor the command may come back.
        'run-roomcup-rewards',

        // Test rigs pointed at the live system. /send-gift-test drives
        // GiftLoadTestService, which sends REAL gifts through the REAL gift
        // endpoint. /send-notification pushed a Firebase notification whose
        // body still contained the literal ":coins"/":usd"/":sender"
        // placeholders — it had never worked. /debug-request echoed every
        // request header back to the caller.
        'send-gift-test',
        'load-test',                    // same TestsController::run as send-gift-test/run
        'send-notification',
        'debug-request',

        // Deleted every reward_charges row whose target came out as ''. The
        // empty value is written by RewardTarget::boot(), not by the reader —
        // see test_route_files_carry_no_debug_dump_calls' sibling note in the
        // handover; the route only swept up after it.
        'delete_reward_target',

        // Room Cup catch-up settlement. The feature was deleted;
        // Room Target distributes manually and has no scheduled settlement.
        'backfill-roomcup-weekly-rewards',

        // Superseded by backgrounds:recount. The closure loaded every
        // background with ->get() and then ran one COUNT(*) per background.
        'background-count',

        // Admin screen wired to a controller method that does not exist, so the
        // menu entry was a guaranteed 500. Its sibling `change-password-view`
        // is deliberately NOT listed here: /country/change-password-view and
        // /region/change-password-view are live portal routes whose controllers
        // do implement the method, and the deleted admin copy was a paste of
        // theirs onto a class that never had it. URI matching cannot tell those
        // apart — test_no_admin_route_points_at_a_missing_controller_action can.
        'agency_home',                  // HomeController::agencyInfoBox

        // Encore resource over `user_online_histories`, a table with no
        // migration anywhere in the repo — broken on every install.
        'user-online-history',
    ];

    /**
     * Routes removed because their controller action does not exist. Matching
     * on the URI is not safe for all of them: `/dashboard/finance` shares its
     * segment run with the live `/dashboard/finance/cards`, so the guard has to
     * look at the action instead.
     *
     * @var array<string, string>
     */
    private const PURGED_CONTROLLER_ACTIONS = [
        'changePasswordView' => 'App\Admin\Controllers\AuthController',
        'agencyInfoBox'      => 'HomeController',
        'financeIndex'       => 'AllStatisticController',
    ];

    /**
     * Encore's Route::resource() always registers the full seven actions. When
     * the controller only implements some of them, the rest are not "unused" —
     * they are live URLs that fatal with "Call to undefined method", including
     * the ones with a route parameter that never show up in a crawl of the
     * sidebar.
     *
     * uri prefix => the resource actions the controller actually implements.
     *
     * @var array<string, string[]>
     */
    private const RESOURCE_ACTION_WHITELIST = [
        'user-statistics'          => ['index'],
        'room-settings'            => ['index', 'store'],
        'coin-game-users-reports'  => ['index'],
        'uid_dedicate'            => ['index'],
    ];

    /**
     * routes/web.php is registered by RouteServiceProvider::boot. If it ever
     * stops registering under test, every assertion below passes for the wrong
     * reason, so anchor on a route that must survive.
     */
    public function test_the_route_table_actually_contains_routes_web_php(): void
    {
        $this->assertTrue(
            $this->routeExists('privacy-policy'),
            'routes/web.php did not register — the purge assertions below would be a false green.'
        );
    }

    public function test_purged_one_off_repair_routes_are_absent_from_the_route_table(): void
    {
        $survivors = [];

        foreach (Route::getRoutes() as $route) {
            $segments = $this->segments($route->uri());

            foreach (self::PURGED_URI_PREFIXES as $prefix) {
                if ($this->containsRun($segments, $this->segments($prefix))) {
                    $survivors[] = implode('|', $route->methods()) . ' /' . $route->uri()
                        . '   [matches purged prefix: ' . $prefix . ']';
                }
            }
        }

        $survivors = array_values(array_unique($survivors));
        sort($survivors);

        $this->assertSame(
            [],
            $survivors,
            "One-off repair/backfill endpoints are back in the route table:\n  "
            . implode("\n  ", $survivors)
            . "\nThese repair data after the fact. Fix the write path instead."
        );
    }

    /**
     * `/dashboard/finance` could not be guarded by URI: its segment run is a
     * prefix of the live `/dashboard/finance/cards`. Guard the action instead,
     * which is the real defect — the method was never written.
     */
    public function test_no_admin_route_points_at_a_missing_controller_action(): void
    {
        $survivors = [];

        foreach (Route::getRoutes() as $route) {
            $action = $route->getActionName();

            foreach (self::PURGED_CONTROLLER_ACTIONS as $method => $classNeedle) {
                if (str_ends_with($action, '@' . $method) && str_contains($action, $classNeedle)) {
                    $survivors[] = implode('|', $route->methods()) . ' /' . $route->uri() . '  ->  ' . $action;
                }
            }
        }

        sort($survivors);

        $this->assertSame(
            [],
            $survivors,
            "Route(s) wired to a controller method that does not exist (guaranteed 500):\n  "
            . implode("\n  ", $survivors)
        );
    }

    /**
     * Route::resource() registers seven actions whether or not the controller
     * implements them. The four resources below are reachable from the demo
     * sidebar, so the missing halves were live 500s — including
     * `room-settings/{id}` and `uid_dedicate/{id}/edit`, which a crawl of the
     * menu never reaches because they take a parameter.
     */
    public function test_resource_routes_expose_only_the_actions_their_controller_implements(): void
    {
        $resourceActions = ['index', 'create', 'store', 'show', 'edit', 'update', 'destroy'];
        $offenders = [];

        foreach (Route::getRoutes() as $route) {
            $method = $route->getActionMethod();

            if (!in_array($method, $resourceActions, true)) {
                continue;
            }

            $segments = $this->segments($route->uri());

            foreach (self::RESOURCE_ACTION_WHITELIST as $resource => $allowed) {
                if (!$this->containsRun($segments, $this->segments($resource))) {
                    continue;
                }

                if (in_array($method, $allowed, true)) {
                    continue;
                }

                $offenders[] = implode('|', $route->methods()) . ' /' . $route->uri()
                    . '   [' . $resource . ' has no ' . $method . '()]';
            }
        }

        $offenders = array_values(array_unique($offenders));
        sort($offenders);

        $this->assertSame(
            [],
            $offenders,
            "Route::resource() is publishing actions the controller never implements:\n  "
            . implode("\n  ", $offenders)
            . "\nConstrain the resource with ->only([...])."
        );
    }

    /**
     * The endpoint that was not deleted but relocated. If the command name
     * drifts, the operational capability is gone and nobody notices.
     */
    public function test_the_replacement_artisan_commands_are_registered(): void
    {
        $registered = array_keys(\Illuminate\Support\Facades\Artisan::all());

        $this->assertContains('backgrounds:recount', $registered);
    }

    /**
     * Same job the deleted admin/background-count closure did: set
     * backgrounds.use_count to the number of rooms pointing at it. The counter
     * is otherwise only ever moved incrementally by \App\Services\MiscHelperService::backgroundCount(),
     * and BackgroundRepository orders the in-app list by it.
     */
    #[Group('needs:RoomBackgrounds')]
    public function test_backgrounds_recount_rebuilds_use_count_like_the_removed_route_did(): void
    {
        $this->requireFeatures('RoomBackgrounds');
        // the command is the room backgrounds add-on's: it answers only while that feature is open
        \Illuminate\Support\Facades\DB::table('app_features')->updateOrInsert(['slug' => 'room_backgrounds'], ['name' => 'Room Backgrounds', 'name_ar' => 'خلفيات الغرف', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $drifted = Background::create(['img' => 'qa/bg-drifted.png', 'enable' => 1, 'sort' => 0, 'use_count' => 99]);
        $unused = Background::create(['img' => 'qa/bg-unused.png', 'enable' => 1, 'sort' => 0, 'use_count' => 7]);

        RoomFactory::new()->count(2)->create([
            'uid' => $this->makeUser()->id,
            'room_background' => $drifted->id,
            'type' => 'audio', // rooms.type has no default (2025_09_07_120332)
        ]);

        $this->artisan('backgrounds:recount')->assertSuccessful();

        $this->assertSame(2, (int) $drifted->fresh()->use_count, 'drifted counter was not rebuilt from rooms');
        $this->assertSame(0, (int) $unused->fresh()->use_count, 'a background nobody uses must fall back to 0');
    }

    /**
     * total_room_gifts holds ONE row per room per day. Which day a gift lands
     * in must be decided by the server, never by the caller: two people in the
     * same room on different phone timezones would otherwise bucket into
     * different rows and split the room total.
     *
     * Every live write path already derives the bucket from getTimezone() (the
     * server setting). Two places still had the header-based variant and both
     * were unreachable, so they were removed rather than fixed: the whole of
     * RoomBoomGiftService (zero references tree-wide) and a private
     * RoomController::getTimezone() that nothing called. This pins that.
     */
    public function test_the_daily_room_total_bucket_is_never_taken_from_a_client_header(): void
    {
        // File check, not class_exists(): the composer classmap can still carry
        // a deleted class until the next dump-autoload, and that would make this
        // guard fault instead of report.
        $this->assertFileDoesNotExist(
            base_path('Modules/RoomBoom/Services/RoomBoomGiftService.php'),
            'RoomBoomGiftService is back; it bucketed the day from the tz request header.'
        );

        $writePath = [
            base_path('Modules/VoiceRooms/Domain/Services/RoomStateService.php'),
            base_path('Modules/VoiceRooms/Gifts/Services/GiftLogService.php'),
            base_path('Modules/LuckyGifts/Services/Round/LuckyRoundService.php'),
            base_path('Modules/VoiceRooms/Http/Controllers/Api/V1/RoomListController.php'),
            base_path('Modules/VoiceRooms/Http/Controllers/Api/V1/RoomLifecycleController.php'),
            base_path('Modules/VoiceRooms/Http/Controllers/Api/V1/RoomMembersController.php'),
            base_path('Modules/VoiceRooms/Http/Controllers/Api/V1/RoomAdminsController.php'),
            base_path('Modules/VoiceRooms/Http/Controllers/Api/V1/RoomModerationController.php'),
            base_path('Modules/RoomBoom/Services/NewRoomBoomGiftService.php'),
        ];

        $offenders = [];

        foreach ($writePath as $file) {
            if (!file_exists($file)) {
                $offenders[] = basename($file) . ' (moved or deleted - re-point this guard)';
                continue;
            }

            if (str_contains(file_get_contents($file), "header('tz'")) {
                $offenders[] = basename($file);
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "The room's daily total is being bucketed by a client-supplied timezone:
  "
            . implode("
  ", $offenders)
            . "
Use getTimezone() (the server setting) - the room total must not change with who is looking."
        );
    }
    /**
     * The settlement bug this guards against.
     *
     * The scheduled Room Cup settlement (deleted with the feature) located
     * the period row with
     *   TotalRoomGift::firstOrCreate(['room_id' => x, 'created_at' => $periodStart], ...)
     * While created_at was guarded, create() dropped it and Eloquent stamped
     * now(), so the lookup could never match the row the previous run had
     * written. Every scheduled run minted another row for the same room and
     * period — deterministically, not only under concurrency — and every reader
     * that takes a single row (RoomController's RoomBoom progress bar) then saw
     * a fraction of the real total.
     */
    public function test_period_row_lookup_is_idempotent_for_a_period_row_writer(): void
    {
        $periodStart = Carbon::now()->startOfWeek();
        $roomId = 987654321;

        $seed = fn () => TotalRoomGift::firstOrCreate(
            ['room_id' => $roomId, 'created_at' => $periodStart],
            ['current_total' => 250, 'number_of_visitors' => 3, 'updated_at' => now()]
        );

        $first = $seed();
        $second = $seed();

        $this->assertSame(
            $first->id,
            $second->id,
            'a period-row writer minted a second total_room_gifts row for the same room and period'
        );

        $this->assertSame(
            1,
            TotalRoomGift::where('room_id', $roomId)->count(),
            'duplicate period rows split the room total across rows'
        );

        $this->assertSame(
            $periodStart->toDateTimeString(),
            Carbon::parse($first->fresh()->getRawOriginal('created_at'))->toDateTimeString(),
            'the row was stamped with now() instead of the period it belongs to'
        );
    }

    /**
     * dd()/dump() in a route file is temporary debugging that shipped. PHP
     * resolves function names case-insensitively, so `dD("goold")` — which sat
     * inside a live admin route in two files — is the same call as dd().
     *
     * Tokenising instead of grepping keeps commented-out examples (there are
     * several in preview-routes.php) from failing the guard.
     */
    public function test_route_files_carry_no_debug_dump_calls(): void
    {
        $files = [
            base_path('routes/web.php'),
            app_path('Admin/routes.php'),
        ];

        $forbidden = ['dd', 'dump', 'var_dump', 'ddd', 'dumpe'];
        $offenders = [];

        foreach ($files as $file) {
            $tokens = token_get_all(file_get_contents($file));
            $count = count($tokens);

            for ($i = 0; $i < $count; $i++) {
                $token = $tokens[$i];

                if (!is_array($token) || $token[0] !== T_STRING) {
                    continue;
                }

                if (!in_array(strtolower($token[1]), $forbidden, true)) {
                    continue;
                }

                // A method call ($x->dump()) or a class constant is not the helper.
                $prev = $this->previousMeaningful($tokens, $i);
                if (is_array($prev) && in_array($prev[0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NULLSAFE_OBJECT_OPERATOR], true)) {
                    continue;
                }

                $next = $this->nextMeaningful($tokens, $i);
                if ($next === '(') {
                    $offenders[] = basename($file) . ':' . $token[2] . '  ' . $token[1] . '(';
                }
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "Debug dump calls left in a route file (they abort the request mid-flight):\n  "
            . implode("\n  ", $offenders)
        );
    }

    private function routeExists(string $uri): bool
    {
        foreach (Route::getRoutes() as $route) {
            if ($route->uri() === $uri) {
                return true;
            }
        }

        return false;
    }

    /** @return string[] */
    private function segments(string $uri): array
    {
        return array_values(array_filter(explode('/', trim($uri, '/')), fn ($s) => $s !== ''));
    }

    /**
     * True when $needle appears in $haystack as a consecutive run of whole
     * segments. Whole-segment comparison is what keeps the purged
     * `total-room-gift` from flagging the live `fix-total-room-gifts`.
     */
    private function containsRun(array $haystack, array $needle): bool
    {
        $limit = count($haystack) - count($needle);

        for ($start = 0; $start <= $limit; $start++) {
            if (array_slice($haystack, $start, count($needle)) === $needle) {
                return true;
            }
        }

        return false;
    }

    private function previousMeaningful(array $tokens, int $i)
    {
        for ($j = $i - 1; $j >= 0; $j--) {
            if (is_array($tokens[$j]) && in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return $tokens[$j];
        }

        return null;
    }

    private function nextMeaningful(array $tokens, int $i)
    {
        $count = count($tokens);

        for ($j = $i + 1; $j < $count; $j++) {
            if (is_array($tokens[$j]) && in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return $tokens[$j];
        }

        return null;
    }
}
