<?php

namespace Modules\Gifts\Providers;

use App\Admin\Support\HandleActionRegistry;
use App\Admin\Support\ProfileTabs;
use App\Models\User;
use App\Support\FeatureCalls;
use Modules\Gifts\Support\GiftLedger\GiftLedger;
use App\Support\KnownRelations;
use Modules\Gifts\Support\Gifts\FeedGifts;
use Modules\Gifts\Support\Gifts\GiftBag;
use Modules\Gifts\Support\Gifts\GiftCatalogue;
use Modules\Wallet\Support\ProfitSources\ProfitSources;
use App\Support\SettingsGuard;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Gifts\Console\GiftUpdateUsedCountMonthly;
use Modules\Gifts\Console\GiftUpdateUsedCountWeakly;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftLog;
use Modules\Gifts\Observers\GiftObserver;
use Modules\Gifts\Services\EloquentFeedGifts;
use Modules\Gifts\Services\EloquentGiftBag;
use Modules\Gifts\Services\EloquentGiftCatalogue;
use Modules\Gifts\Services\EloquentGiftLedger;
use Modules\Gifts\Services\GiftLogTab;
use Modules\Gifts\Services\GiftProfitSources;
use Modules\Gifts\Services\GiftSettingsRule;

/**
 * What the gifts feature plugs into the base. The module loader lists this provider only while Modules/Gifts is switched on, so
 * a server without the feature keeps the Null ledger, no gift settings rule, no gifts tab and no gift routes.
 *
 * Everything the base asks of the feature goes through a port or a registry filled here (GiftLedger, ProfitSources, SettingsGuard,
 * ExpSources, ProfileTabs, UserPayload, VersionPayload, FeatureCalls, HandleActionRegistry); the base never names a gift class.
 */
class GiftsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // kill switches / mode switches with a guarded writer of their own: the generic settings savers must not touch them
        \App\Services\Settings\SensitiveKeyGuard::protect('gifts', ['close_open_gifts']);
        $this->app->bind(GiftLedger::class, EloquentGiftLedger::class);
        // what the other features ask of the gifts, each through its own port (a feature never names a gift class)
        $this->app->bind(GiftCatalogue::class, EloquentGiftCatalogue::class);
        $this->app->bind(GiftBag::class, EloquentGiftBag::class);
        $this->app->bind(FeedGifts::class, EloquentFeedGifts::class);
        $this->app->bind(\Modules\Gifts\Support\Gifts\DemoGifts::class, \Modules\Gifts\Services\EloquentDemoGifts::class);
        $this->app->bind(\Modules\Gifts\Support\Gifts\GiftPresenter::class, \Modules\Gifts\Services\EloquentGiftPresenter::class);
        // the gift class, asked by its key (the VIP and the rest never name it)
        \App\Support\FeatureModels::register('gift', Gift::class);
        self::registerPorts();

        // the gift as a reward kind: only when Rewards is installed (the class needs its interface, so it is never loaded without it)
        $this->callAfterResolving(\Modules\Rewards\Support\RewardKinds::class, fn ($kinds) => $kinds->register(new \Modules\Gifts\Support\GiftRewardKind()));

        // the gifts' giftPrice per member, told to the ranking when it rebuilds a board (the live side is RankingFeed::add)
        $this->callAfterResolving(\Modules\Ranking\Ports\ScoreHistories::class, fn (\Modules\Ranking\Ports\ScoreHistories $histories) => $histories->register(new \Modules\Gifts\Services\GiftsScoreHistory()));
    }

    public function boot(): void
    {
        // The VIP privilege this feature owns (owner 2026-11-12): each VIP level carries its own gift banner, a product like the VIP icon. Registered
        // after everything has booted, because the texts are asked for then (a __() inside boot() keeps the Arabic the translator knows at that moment).
        // Without the VIP feature the registration is never read; GiftBannerLook asks the VIP through a feature call and skips it when nobody answers.
        $this->app->booted(function (): void {
            \App\Admin\Support\PanelSlots::register('vip.privileges', (string) \Modules\Gifts\Support\GiftBannerLook::VIP_KIND, 'gifts', [
                'mode' => 'item',
                'name' => 'gifts::vip.gift_banner',
                'description' => 'gifts::vip.gift_banner_page',
            ]);
        });
        \App\Jobs\OptimizeMediaJob::registerContext('gift', 512, 80);
        // a correction of a category title on the translation page is written back into the title column, which the readers use
        \App\Support\I18n\TranslatableRegistry::writer('gift_categories', 'title', function (int $id, string $language, string $text): void {
            $category = \Modules\Gifts\Entities\GiftCategory::query()->find($id);
            if ($category === null) {
                return;
            }
            $titles = (array) $category->title;
            if ($text === '') {
                unset($titles[$language]);
            } else {
                $titles[$language] = $text;
            }
            $category->title = $titles;
            $category->save();
        });
        // a name translated is a change of the catalogue a phone shows: the server's cache is dropped and the phones are told (the stamp they compare)
        \App\Support\I18n\TranslatableRegistry::writer('gifts', 'name', function (int $id, string $language, string $text): void {
            \App\Support\TaggedCache::flush(['gifts']);
            settings()->set('gifts_update_at', time());
        });
        // the gifts grid keeps its row selector
        \App\Admin\Support\PanelSlots::register('grid.row_selector', 'gifts', 'gifts', ['path' => 'gifts']);
        $this->loadTranslationsFrom(module_path('Gifts', 'Resources/lang'), 'gifts');
        // the gift-mapping screens are gone with their table (the feature's own migration drops them); an old install still holds their permissions
        \App\Support\FeatureRegistrations::retiredPermissions('gifts', ['browse-gift_achievement', 'create-gift_achievement', 'edit-gift_achievement', 'delete-gift_achievement', 'show-gift_achievement']);
        // the queues this feature's workers serve (/queue-control may restart them)
        \App\Admin\Support\PanelSlots::register('queue.name', 'increment-diamond', 'gifts', ['name' => 'increment-diamond']);
        // the gold balance stays out of the users export and the list of an admin who cannot edit it
        \App\Admin\Support\UserGridColumns::hide('gold', 'gifts', ['users']);
        // the user's switch for the gift animations (user_settings.show_git)
        \App\Support\EffectSwitches::register('show_git', 'gifts');
        // and for the entrance effect and the waterfall of the person who walks in (user_settings.show_entrance): the gifts play it, so the gifts own the switch
        \App\Support\EffectSwitches::register('show_entrance', 'gifts');
        \App\Support\UserSettingColumns::enable('gifts');
        \Modules\Gifts\Support\UserResourceParts::register();
        \Modules\Gifts\Support\UserNewGiftFlag::register();
        \Modules\Gifts\Support\UserGiftColumns::register();
        // the app-check flag "the gifts list changed since the client's copy"
        \App\Support\VersionPayload::register('cache_update.gifts', 'gifts', fn () => app(\App\Http\Controllers\VersionController::class)->isUpdated('gifts_update_at', request()->gift_time));
        $this->loadMigrationsFrom(module_path('Gifts', 'Database/Migrations'));
        $this->loadViewsFrom(module_path('Gifts', 'Resources/views'), 'gifts');
        $this->loadRoutesFrom(module_path('Gifts', 'Routes/admin.php'));
        self::registerDashboardCards();
        self::registerFinanceCard();
        // the ban a panel operator can set on sending gifts ('banned:send_gift' guards the send routes)
        \App\Support\BanRestrictions::register('gifts', 'send_gift', ['label' => 'sending gifts']);
        \App\Support\ThrottleMessages::register('gift', 'Please wait a moment before sending more gifts');

        if (! $this->app->routesAreCached()) {
            Route::prefix('api')->middleware('api')->group(module_path('Gifts', 'Routes/api.php'));
        }

        // drag-and-drop ordering of the gift grids: what each reader caches is forgotten after a reorder
        \App\Admin\Support\SortableModels::register(\Modules\Gifts\Entities\Gift::class, 'gift', fn () => \App\Support\TaggedCache::flush(['gifts']));
        \App\Admin\Support\SortableModels::register(\Modules\Gifts\Entities\GiftCategory::class, 'gift-categories', fn () => \Illuminate\Support\Facades\Cache::forget('gift_categories:api'));

        $this->commands([
            \Modules\Gifts\Console\RefactorGLData::class,
            \Modules\Gifts\Console\ArrangeGiftsMenu::class,
            GiftUpdateUsedCountMonthly::class,
            GiftUpdateUsedCountWeakly::class,
        ]);
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('update-gift-weakly:cron')
            ->weeklyOn(0, '00:00')
            ->appendOutputTo(storage_path('logs/update-gift-weekly-cron.log'))
            ->runInBackground());

        Gift::observe(GiftObserver::class);
        $this->registerRelations();
        self::registerUserStatistics();
        \App\Admin\Support\PanelSlots::register('queue.name', 'gifts', 'gifts', ['name' => 'gifts']);
        // the senders and receivers boards of a country the administrative positions show: only where that feature is on the server (its registry is a static class, not a container binding)
        if (class_exists(\Modules\AdminPositions\Support\Area\AreaBoards::class)) {
            \Modules\Gifts\Services\GiftsAreaSources::register();
        }

        SettingsGuard::register('gifts', new GiftSettingsRule());
        SettingsGuard::judgeKeys('gifts', [\Modules\Gifts\Support\GiftComboSettings::NORMAL_KEY, \Modules\Gifts\Support\GiftComboSettings::LUCKY_KEY]);
        // Where exp comes from: what a sender spends is wealth exp, what a receiver is given is charm exp (1 coin = 1 exp until the admin
        // changes the multiplier). Awarded through levels.award_exp (UpdateUserWhenSendGift); a place nobody reads costs nothing.
        \App\Admin\Support\PanelSlots::register('levels.exp_sources', 'gifts.sent', 'gifts', ['name' => 'gifts::exp.sent', 'ladder' => 'wealth', 'multiplier' => 1.0, 'fixed_amount' => null]);
        \App\Admin\Support\PanelSlots::register('levels.exp_sources', 'gifts.received', 'gifts', ['name' => 'gifts::exp.received', 'ladder' => 'charm', 'multiplier' => 1.0, 'fixed_amount' => null]);
        // The two gift tabs of the wallet's diamonds statistics (the wallet service no longer reads gift_logs itself).
        // panel-set gift-combo durations, delivered on the cold-start check so the gift box has its timings everywhere it opens
        \App\Support\VersionPayload::register('gift_combo', 'gifts', fn (): array => \Modules\Gifts\Support\GiftComboSettings::payload());
        // The gifts tab of the admin user profile (?tab=gift-log); the base no longer draws it. Back between charge and user-agency, where the base had it.
        ProfileTabs::register('gift-log', 'gifts', 'gifts', fn (User $u, Request $r): string => GiftLogTab::render($u, $r), null, 100, null, 'charge');
        // The gifts tab of the country / region / BD portals' user profile (Screens\PortalUsersController used to query ProfileGiftTab itself).
        ProfileTabs::register('gift-log', 'gifts', 'gifts', fn (User $u, Request $r) => view('gifts::partials.portal_profile_gift_log_tab', ProfileTabs::portalData($u, $r) + \App\Admin\Support\ProfileTabData::load('portal.gifts', $u, $r)), null, 60, [ProfileTabs::SURFACE_PORTAL]);
        \App\Admin\Support\ProfileTabData::register('portal.gifts', 'gifts', function (User $user, Request $request): array {
            $id = $user->id;
            $start = $request->input('start_at');
            $end = $request->input('end_at');
            $agencyId = \Modules\Gifts\Support\ProfileGiftTab::agencyId();
            $giftType = \Modules\Gifts\Support\ProfileGiftTab::side();

            $giftSLogs = \Modules\Gifts\Support\ProfileGiftTab::query($id, $giftType)->with(KnownRelations::of(GiftLog::class, ['receiver', 'sender', 'gift', ...\Modules\Gifts\Support\GiftLogColumns::relationNames(), 'agency']))->when(isset($start) && isset($end), function ($query) use ($start, $end) {
                $query->whereBetween('created_at', [
                    \Carbon\Carbon::parse($start)->startOfDay(),
                    \Carbon\Carbon::parse($end)->endOfDay(),
                ]);
            })->when(isset($agencyId), function ($query) use ($agencyId) {
                $query->where('agency_id', $agencyId);
            })->orderByDesc('id')->paginate(10, ['*'], 'gift_page');

            $diamonds = \Modules\Gifts\Support\ProfileGiftTab::query($id, $giftType)->when(isset($start) && isset($end), function ($query) use ($start, $end) {
                $query->whereBetween('created_at', [
                    \Carbon\Carbon::parse($start)->startOfDay(),
                    \Carbon\Carbon::parse($end)->endOfDay(),
                ]);
            })->when(isset($agencyId), function ($query) use ($agencyId) {
                $query->where('agency_id', $agencyId);
            })->selectRaw('SUM(giftPrice) AS total')->value('total');

            return compact('giftSLogs', 'giftType', 'diamonds');
        });

        // Values are the ones HandleActionPolicy listed before the move.
        HandleActionRegistry::register('gifts', [
            'actions' => [
                \Modules\Gifts\Actions\MoveGiftCategory::class => ['models' => [Gift::class], 'permissions' => ['move-switch-gift']],
                \Modules\Gifts\Actions\MoveGroupsGifts::class => ['models' => [Gift::class], 'permissions' => ['move-switch-gift']],
            ],
            'deletePermissions' => [
                Gift::class => [
                    'gift' => ['type' => ['not_in' => [8]]],                 // GiftController::grid()
                ],
            ],
            // Gift logs are the money history of every gift sent. No screen owns a delete of them (GiftLogSummaryController and
            // HostDiamondController both exclude 'delete'), so only a platform admin may remove a row -- by rule, not by the
            // absence of a seeded delete- permission (review of #272). The Gift Summary grid reads the same table through a
            // subclass (#442: its paginated aggregates are cached); it is the same rows, so the same rule.
            'platformOnlyModels' => [GiftLog::class, \Modules\Gifts\Entities\GiftLogSummary::class],
        ]);

        \App\Support\Media\MediaAuditTargets::register('gifts', 'show_img', 'image_type', \App\Services\Media\MediaTypeResolver::CONTEXT_GENERIC, Gift::class, 'gifts');

        // the three gifts a user received most (DataUserResource 'gifts')
        \App\Support\UserPayload::extend('data_user', 'gifts', fn (User $u): array => ['gifts' => \App\Support\UserPayload::value(null, 'top_gifts', $u, [])]);
        \App\Support\UserPayload::register('top_gifts', 'gifts', function (User $u): mixed {
            $gifts = GiftLog::select('giftId', \Illuminate\Support\Facades\DB::raw('SUM(giftPrice) as t'))
                ->where('receiver_id', $u->id)
                ->whereHas('gift')
                ->where('giftId', '!=', 0)
                ->groupBy('giftId')
                ->orderByDesc('t')
                ->with('gift')->take(3)
                ->get();

            return \Modules\Gifts\Http\Resources\GiftLogResource::collection($gifts);
        });

        $profit = $this->app->make(ProfitSources::class);
        $profit->register(GiftProfitSources::giftLogs());
        // the app's share of the gifts sent, for the App Earnings page (the table may be absent on a deployment)
        \Modules\Wallet\Support\ProfitSources\AppEarnedIndicators::register(
            \Modules\Wallet\Support\ProfitSources\AppEarnedIndicators::GIFT_SHARE_COINS,
            'gifts',
            fn ($from, $to): float => \App\Support\SchemaProbe::hasTable('gift_logs')
                ? (float) GiftLog::whereBetween('created_at', [$from, $to])->sum('app_profit_coins')
                : 0.0
        );

        self::registerFeatureCalls();

        // what the other features land on the ledger row, once every provider has booted
        $this->app->booted(function () {
            \App\Support\ModelExtensions::apply('gift_log', GiftLog::class);
        });
    }

    /** the gifts a user sent and received on the user statistics screen (the panel's 'user.statistic.row' / 'user.statistic.card' slots) */
    private static function registerUserStatistics(): void
    {
        $sent = fn (User $u): float => (float) ($u->giftLogsSender?->sum('giftPrice') ?? 0);
        \App\Admin\Support\PanelSlots::register(\App\Admin\Support\UserStatisticParts::ROW, 'gift_logs.losed', 'gifts', ['side' => 'losed', 'key' => 'gift_logs', 'label' => 'gift_logs', 'value' => $sent]);
        \App\Admin\Support\PanelSlots::register(\App\Admin\Support\UserStatisticParts::CARD, 'gifts_sent', 'gifts', ['label' => 'Gifts Sent', 'icon' => 'fa-gift', 'tone' => 'danger', 'order' => 40, 'value' => $sent]);
        \App\Admin\Support\PanelSlots::register(\App\Admin\Support\UserStatisticParts::CARD, 'gifts_received', 'gifts', ['label' => 'Gifts Received', 'icon' => 'fa-gifts', 'tone' => 'neutral', 'order' => 50, 'value' => fn (User $u): float => (float) $u->giftLogs()->sum('giftPrice')]);
    }

    /**
     * The relations the base models used to declare about gifts. They live with the feature now, under the same names, so a caller
     * that loads them keeps working; without the feature the relation simply does not exist (the base reads it null-safely).
     */
    private function registerRelations(): void
    {
        User::resolveRelationUsing('giftLogsSender', fn (User $u) => $u->hasMany(GiftLog::class, 'sender_id'));
        User::resolveRelationUsing('giftLogs', fn (User $u) => $u->hasMany(GiftLog::class, 'receiver_id'));
        User::resolveRelationUsing('myGifts', fn (User $u) => $u->belongsToMany(Gift::class, 'user_gifts')
            ->withPivot('quantity', 'expire')
            ->withTimestamps()
            ->where(function ($query) {
                $query->where('user_gifts.expire', 0)
                    ->orWhereRaw('DATE_ADD(user_gifts.created_at, INTERVAL user_gifts.expire DAY) > NOW()');
            }));
    }

    /** What the base asks of the gifts feature through FeatureCalls (UserService used to read gift_logs itself). */
    /** The calls the other features ask of the gifts (the ledger, the catalogue, the bag, the feed). Idempotent: the same owner registers freely again. */
    public static function registerPorts(): void
    {
        \App\Support\FeatureCalls::registerObject('gift_ledger', 'gifts', fn () => app(GiftLedger::class), ['logs', 'eventBoard', 'eventTotal', 'eventTotalsAbove', 'topSenders', 'sentTotal', 'receivedTotal']);
        \App\Support\FeatureCalls::registerObject('gift_catalogue', 'gifts', fn () => app(GiftCatalogue::class), ['findMany', 'installed', 'modelClass', 'selectableClass', 'options', 'images']);
        \App\Support\FeatureCalls::registerObject('gift_bag', 'gifts', fn () => app(GiftBag::class), ['grant']);
        \App\Support\FeatureCalls::registerObject('feed_gifts', 'gifts', fn () => app(FeedGifts::class), ['find', 'send']);
    }

    public static function registerFeatureCalls(): void
    {
        self::registerPorts();

        // the top senders of one receiver, with their users loaded
        \App\Support\UserPayload::register('top_supporters', 'gifts', fn ($userId) => app(\Modules\Gifts\Repositories\GiftLogRepository::class)->getByUserId($userId));

        // the panel-set combo durations, for the payload of a place that shows combos (the asking feature names no gift class)
        FeatureCalls::register('gifts.combo_payload', 'gifts', fn (): array => \Modules\Gifts\Support\GiftComboSettings::payload());

        // the look of the strip a costly gift draws (VIP strip > coin range > default > none), for the place that announces the gift
        FeatureCalls::register('gifts.banner_look', 'gifts', fn (int|float $total, int $senderId): ?array => \Modules\Gifts\Support\GiftBannerLook::for($total, $senderId));

        // a family member's top three senders of one month (the families' Targets tab): GiftLog rows {sender_id, exp} with the sender and its profile loaded; a zero total is left out
        FeatureCalls::register('gifts.family_supporters', 'gifts', fn (int $familyId, int $receiverId, int $year, int $month) => GiftLog::query()
            ->where('receiver_family_id', $familyId)
            ->where('receiver_id', $receiverId)
            ->whereHas('sender')
            ->with('sender.profile')
            ->whereYear('created_at', $year)
            ->whereMonth('created_at', $month)
            ->selectRaw('sum(giftPrice) as exp, sender_id')
            ->groupBy('sender_id')
            ->orderByRaw('exp desc')
            ->limit(3)
            ->get()
            ->reject(fn ($row) => $row->exp == 0));
    }

    /**
     * The "gifts today" card of the wallet's finance section (the 'finance.stat' slot): the value of the gifts of the window the section
     * filters (today by default), in the country of their receiver on the owner's dashboard and of their sender on a region's or a country's,
     * shown in dollars at the user-to-user withdrawal rate. The wallet answers it in its financeCards reply; no route of its own.
     */
    public static function registerFinanceCard(): void
    {
        \App\Admin\Support\PanelSlots::register('finance.stat', 'gifts_today', 'gifts', [
            'label' => 'today_balance',
            'icon' => 'fa-coins',
            'order' => 40,
            'uri' => 'dashboard/finance/cards',
            'key' => 'gifts_today',
            'compute' => function (\Illuminate\Http\Request $request, \App\Admin\Support\DashboardCardScope $scope): float {
                $from = $request->query('from') ? \Carbon\Carbon::parse($request->query('from'))->startOfDay() : now()->startOfDay();
                $to = $request->query('to') ? \Carbon\Carbon::parse($request->query('to'))->endOfDay() : now()->endOfDay();
                $value = GiftLog::whereHas($scope->portal() === 'admin' ? 'receiver' : 'sender', fn ($q) => $scope->constrain($q))
                    ->where('created_at', '>=', $from)
                    ->where('created_at', '<=', $to)
                    ->sum(\Illuminate\Support\Facades\DB::raw('giftPrice'));
                $rate = \Modules\Wallet\Support\WithdrawalRate::of('withdrawal_rate_user_to_user') ?? 1;

                return $rate > 0 ? (float) $value / $rate : 0.0;
            },
        ]);
    }

    /** the gifts' two data endpoints of the dashboards (top senders / receivers by gift value), served through the base's dashboard.card slot */
    public static function registerDashboardCards(): void
    {
        foreach ([
            'topSender' => ['statistics/top-sender', 'sender', 'sender_id', 'total_sent'],
            'topReceiver' => ['statistics/top-receiver', 'receiver', 'receiver_id', 'total_received'],
        ] as $name => [$uri, $rel, $col, $alias]) {
            \App\Admin\Support\PanelSlots::register('dashboard.card', $name, 'gifts', [
                'uri' => $uri,
                'ttl' => 120,
                'permission' => 'browse-dashboard',
                'handler' => function (\Illuminate\Http\Request $request, \App\Admin\Support\DashboardCardScope $scope) use ($rel, $col, $alias) {
                    $rows = \Modules\Gifts\Entities\GiftLog::whereHas(
                        $rel,
                        fn ($q) => $scope->constrain($q, 'country_id')
                            ->whereHas('agency', fn ($a) => $scope->constrain($a, 'country_id'))
                    )
                        ->selectRaw("{$col}, SUM(giftPrice) as {$alias}")
                        ->groupBy($col)
                        ->orderByDesc($alias)
                        ->orderBy($col)
                        ->take(10)
                        ->with("{$rel}:id,name")
                        ->get()
                        ->filter(fn ($s) => $s->{$alias} > 0);

                    return response()->json([
                        'labels' => $rows->map(fn ($s) => $s->{$rel}->name ?? 'Unknown'),
                        'data' => $rows->pluck($alias),
                    ]);
                },
            ]);
        }
    }
}
