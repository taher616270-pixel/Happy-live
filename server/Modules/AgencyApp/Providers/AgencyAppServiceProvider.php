<?php

namespace Modules\AgencyApp\Providers;

use App\Support\Boundaries;
use App\Models\User;
use Encore\Admin\Form;
use Modules\AgencyApp\Services\Agencies\AgencyMembershipService;
use App\Support\OfficialMessageAudiences;
use App\Support\UserExtensions;
use App\Support\UserInfoSections;
use Modules\AgencyApp\Entities\AdditionalInfo;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\AgencyUserJob;
use Illuminate\Support\ServiceProvider;

class AgencyAppServiceProvider extends ServiceProvider
{
    /**
     * @var string $moduleName
     */
    protected $moduleName = 'AgencyApp';

    /**
     * @var string $moduleNameLower
     */
    protected $moduleNameLower = 'agencyapp';

    /**
     * The gates of the old salary withdrawal add-on (salary_withdrawal, a child of this feature), retired with it: its screens (earning withdrawal requests, transaction
     * request problems, withdraw types) and the write gates it planted. Not the user-withdrawal gates: the wallet's withdrawal queue still checks them.
     */
    public const RETIRED_SALARY_WITHDRAWAL_PERMISSIONS = [
        'browse-earning-withdrawal-requests', 'create-earning-withdrawal-requests', 'edit-earning-withdrawal-requests', 'delete-earning-withdrawal-requests',
        'browse-transaction-request-problem', 'create-transaction-request-problem', 'edit-transaction-request-problem', 'delete-transaction-request-problem', 'show-transaction-request-problem',
        'browse-withdraw-type', 'create-withdraw-type', 'edit-withdraw-type', 'delete-withdraw-type', 'show-withdraw-type',
        'browse-get-salary-requests', 'create-get-salary-requests', 'edit-get-salary-requests', 'delete-get-salary-requests', 'show-get-salary-requests',
        'create-internal-sales-system-report', 'edit-internal-sales-system-report', 'delete-internal-sales-system-report',
    ];

    /** the gates of the old tribe rewards add-on (owner 11-24: the agency prizes are the ranking's; the add-on is removed): its screens are gone, an old install still holds them */
    public const RETIRED_TRIBE_REWARD_PERMISSIONS = [
        'browse-tribe-periods', 'create-tribe-periods', 'delete-tribe-periods', 'edit-tribe-periods', 'show-tribe-periods',
        'browse-tribe-tops', 'create-tribe-tops', 'delete-tribe-tops', 'edit-tribe-tops', 'show-tribe-tops',
        'browse-tribe-rewards', 'create-tribe-rewards', 'delete-tribe-rewards', 'edit-tribe-rewards', 'show-tribe-rewards',
    ];

    /** the host agency switch (settings.host_agency, on when unset): read by the targets screen and the tiered salary run, refreshed on every boot like the app's other settings */
    private function refreshHostAgencySwitch(): void
    {
        try {
            if (! \App\Support\SchemaProbe::hasTable('settings')) {
                return;
            }
            $settings = \App\Helpers\CacheHelper::cacheSettings();
            if (gettype($settings) !== 'array') {
                $settings = $settings->pluck('value', 'key')->toArray();
            }
            \Illuminate\Support\Facades\Cache::put('host_agency', $settings['host_agency'] ?? 1);
        } catch (\Throwable $e) {
            // no database yet (a build or the first migrate): the switch is read once it exists
        }
    }

    /**
     * Boot the application events.
     *
     * @return void
     */
    public function boot()
    {
        // what a gift does to its receiver's diamonds (the gifts feature asks; it names no wallet or agency class)
        \Modules\AgencyApp\Services\Diamonds\GiftDiamondsFeed::register();
        // the staff bell row of a new agency request (agencies.creation_request) opens the requests screen on that agency
        \App\Admin\Support\AdminNotificationLinks::register('agency_request', 'agencies', fn (array $data): string => url('admin/request-agencies?id=' . (int) ($data['agency_id'] ?? 0)));
        // the gates of a page this feature retired: the permission seeder deletes their rows and grants
        \App\Support\FeatureRegistrations::retiredPermissions('agency_app', ['browse-fixed-target', 'create-fixed-target', 'edit-fixed-target', 'delete-fixed-target', 'show-fixed-target',
            // TargetController's resource gate (the agencies split, card 9b: the controller is gone, nothing checks them)
            'browse-target', 'create-target', 'edit-target', 'show-target']);
        // the gates of the old salary withdrawal add-on (owner 11-13: removed, no replacement): its screens are gone, an old install still holds them
        \App\Support\FeatureRegistrations::retiredPermissions('salary_withdrawal', self::RETIRED_SALARY_WITHDRAWAL_PERMISSIONS);
        // the gates of the old tribe rewards add-on (owner 11-24: removed, the agency prizes are the ranking's Agency board)
        \App\Support\FeatureRegistrations::retiredPermissions('tribe_reward', self::RETIRED_TRIBE_REWARD_PERMISSIONS);
        $this->refreshHostAgencySwitch();
        // a deleted agency gives up what it holds as the app's profit (owner 11-13): this feature's settler of the base's port, and its word on when an agency is
        // gone (a late credit of it may then be settled); once per container, the port refuses a second gone() of the same subject
        $this->callAfterResolving(\App\Support\Account\AccountForfeiters::class, function (\App\Support\Account\AccountForfeiters $forfeiters): void {
            $forfeiters->register(\Modules\AgencyApp\Services\Agencies\AgencySettler::FEATURE, 'agency', new \Modules\AgencyApp\Services\Agencies\AgencySettler());
            $forfeiters->gone(\Modules\AgencyApp\Services\Agencies\AgencySettler::FEATURE, 'agency', fn (int $agencyId): bool => \Modules\AgencyApp\Services\Agencies\AgencySettler::gone($agencyId));
        });
        // the host and the host agency take their dollars out through the withdrawal add-on (owner 11-10), only while it is installed
        if (class_exists(\Modules\Withdrawal\Support\WithdrawerKinds::class)) {
            \Modules\Withdrawal\Support\WithdrawerKinds::register(new \Modules\AgencyApp\Support\Withdrawal\HostWithdrawerKind(), 'agencies');
            \Modules\Withdrawal\Support\WithdrawerKinds::register(new \Modules\AgencyApp\Support\Withdrawal\HostAgencyWithdrawerKind(), 'agencies');
        }
        // the columns and relations of the platform admin's users list that this feature's cells and buttons read, and its agency-members filter
        \App\Admin\Support\PanelSlots::register('users.scope', 'users_list_agencies', 'agencies', [
            'apply' => function (object $model, \Illuminate\Http\Request $request): void {
                $model->addSelect(['agency_id', 'earnings_transfer_enabled'])->with(['agency', 'shippingAgency']);
                if ($request->agencyMembers == 1) {
                    $countryID = \App\Helpers\Common::filteredAreaIds();
                    $model->where('agency_id', '!=', 0)
                        ->whereHas('agency', function ($q) use ($countryID) {
                            $q->where('country_id', $countryID);
                        });
                }
            },
            'screens' => ['users'],
        ]);
        // the same for the country and region portals' users list: the agency relation, and the agency-members filter narrowed by the portal's scope
        \App\Admin\Support\PanelSlots::register('users.scope', 'portal_users_list_agencies', 'agencies', [
            'apply' => function (object $model, \Illuminate\Http\Request $request): void {
                $model->addSelect(['agency_id', 'earnings_transfer_enabled'])->with('agency');
                if ($request->agencyMembers == 1) {
                    $model->where('agency_id', '!=', 0)
                        ->whereHas('agency', function ($q) {
                            \App\Support\Scope\PortalScope::current()->constrain($q);
                        });
                }
            },
            'screens' => ['portal-users'],
        ]);
        // the user's jobs in the agency (user_jobs: the users row has no such column, the app reads null) are the agencies' to answer in the me answer
        \App\Support\UserPayload::extend('my_data', 'agencies', fn (\App\Models\User $user) => ['user_jobs' => $user->jobs]);
        // the agency messages section of the official messages answer (the base answers the system and official ones)
        \App\Support\UserPayload::extend('official_messages', 'agencies', fn (int $userId): array => ['agency' => \App\Http\Resources\Api\V1\CommunityResource::collection(
            \App\Models\OfficialMessage::query()->whereIn('user_id', [0, $userId])->where('type', 0)->orderBy('created_at', 'desc')->get()
        )]);
        // the agency keys of the me answer, the user cards (V1/V2) and the found user
        \Modules\AgencyApp\Support\UserResourceParts::register();
        // the diamonds in the stat strip of an app user's profile in the country, region and BD portals
        \App\Admin\Support\PanelSlots::register('profile.stat', 'diamonds', 'agencies', ['label' => 'diamonds', 'order' => 20, 'value' => fn (\App\Models\User $u) => (int) $u->agency_id === 0 ? $u->exchange_diamonds : $u->monthly_diamond_received]);
        // the user lists of this feature: a role that holds delete-<something> still cannot delete an account through them (AdminRbacGuard)
        \App\Admin\Support\PanelSlots::register('user_account.path', 'free_users', 'agencies', ['path' => 'free-users']);
        \App\Admin\Support\PanelSlots::register('user_account.path', 'agency_users', 'agencies', ['path' => 'ag/users']);
        // the diamonds, earnings switch, user type and agency-owner guard of the platform admin's user forms
        \App\Admin\Support\PanelSlots::register(\App\Admin\Support\UserFormFields::PLACE, 'agency_user', 'agencies', ['apply' => [\Modules\AgencyApp\Admin\Support\AgencyUserFormFields::class, 'apply'], 'screens' => ['users', 'shared-users', 'portal-users'], 'order' => 11]);
        // the feature's panel routes that are not registry screens (closures, legacy aliases), moved out of the base route files
        $this->loadRoutesFrom(module_path('AgencyApp', 'Routes/admin.php'));

        self::registerFeatureRegistrations();
        // earnings, unit target (#154: a recorded switch of the target system opens a new unit count and settles the window the other
        // system had open), the agency itself, the shipping agencies that share its table, the join requests
        \Modules\AgencyApp\Entities\UserTargetEarning::observe(\Modules\AgencyApp\Observers\UserEarningsObserver::class);
        \Modules\AgencyApp\Entities\Agency::observe(\Modules\AgencyApp\Observers\AgencyObserver::class);
        \Modules\AgencyApp\Entities\AgencyJoinRequest::observe(\Modules\AgencyApp\Observers\AgencyJoinRequestObserver::class);
        $this->registerTranslations();
        $this->registerConfig();
        // the export package's settings (the file on disk overrides the package defaults key by key, as config/excel.php did)
        config(['excel' => array_replace_recursive(config('excel', []), require module_path('AgencyApp', 'Config/excel.php'))]);
        config(['pdf' => array_replace_recursive(config('pdf', []), require module_path('AgencyApp', 'Config/pdf.php'))]);
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));
        self::registerUserExtensions();
        // the salary sweep's heartbeat and the hosts the salary retry gave up on: lines of the appgo:watch-disk report
        \App\Support\WatchChecks::register('salary_sweep', 'agencies', fn (): array => \Modules\AgencyApp\Services\Earnings\SalaryWatch::rows());
        // the figures and boards of a country the administrative positions show (the host agencies count, the agencies by members)
        \Modules\AgencyApp\Services\AgenciesAreaSources::register();
        // a host agency is under the portal scope by its own country (the one panel asks PortalScope::authorize('agency', $id))
        \App\Support\Scope\ScopedModels::register('agency', ['model' => \Modules\AgencyApp\Entities\Agency::class, 'column' => 'country_id', 'via' => null, 'notFound' => 'Agency not found'], 'agencies');
        // the hosts' targets of the country and region portals (no money), next to their agencies
        foreach (['country', 'region'] as $portal) {
            \App\Admin\Support\PanelSlots::register('portal.menu', $portal . '/host-targets', 'agencies', ['portal' => $portal, 'after' => 'Agencies', 'order' => 4, 'item' => ['uri' => '/host-targets', 'icon' => '🎯', 'title' => 'Host Targets', 'permission' => 'host']]);
        }
        // the agencies' row action the country portal draws (its _handle_action_ runs only what its screens render); it decides no agency
        // application (owner 11-12: the platform admin does, from the panel)
        \App\Admin\Support\PortalHandleActions::register('country', [
            \Modules\AgencyApp\Actions\ChangeUsersAgencyAction::class => \Modules\AgencyApp\Entities\Agency::class,
        ]);
        self::registerUserRelations();
        \Modules\AgencyApp\Services\Agencies\AgencyWalletSeams::register();
        // the app's share of the agency target payouts, for the App Earnings page
        \Modules\Wallet\Support\ProfitSources\AppEarnedIndicators::register(
            \Modules\Wallet\Support\ProfitSources\AppEarnedIndicators::TARGET_SHARE_USD,
            'agencies',
            fn ($from, $to): float => (float) \Modules\AgencyApp\Entities\UserTargetEarning::whereBetween('created_at', [$from, $to])->sum('app_profit')
        );
        \Modules\Wallet\Support\WithdrawalSources::register(new \Modules\AgencyApp\Services\Agencies\AgencyWithdrawalSource(), 'agencies');
        self::registerHandleActions();
        self::registerUserRowActions();
        self::registerOfficialMessageAudiences();
        self::registerOfficialMessageForm();
        \Modules\AgencyApp\Support\AgencyDirectories::register('agencies', new \Modules\AgencyApp\Services\EloquentAgencyDirectory());
        self::registerProfileTabData();
        $this->registerUserGridColumns();
        // Debt: app/Admin/routes.php (base) still uses 'web-agency-feature' on its ag/ group, so that group needs this provider booted.
        $router = $this->app['router'];
        $router->aliasMiddleware('web-agency-feature', \Modules\AgencyApp\Http\Middleware\WebAgencyFeatureEnable::class);
        $router->aliasMiddleware('remaining.diamond.action', \Modules\AgencyApp\Http\Middleware\RemainingDiamondsMiddleware::class);
        $router->aliasMiddleware('agency.owner.active', \Modules\AgencyApp\Http\Middleware\AgencyOwnerNotSuspended::class);
        \Illuminate\Support\Facades\Event::listen(\App\Events\Admin\AdminUserDeleting::class, \Modules\AgencyApp\Listeners\DeleteAgencyOfDeletedAdminUser::class);
        \Illuminate\Support\Facades\Event::listen(\App\Events\Users\UserDeleting::class, \Modules\AgencyApp\Listeners\DeleteJoinRequestsOfDeletedUser::class);
        self::registerUserInfoSections();
        self::registerFeatureCalls();
        \Modules\AgencyApp\Support\PaymentGatewayCalls::register();
        $this->app->booted(function (): void {
            \Modules\AgencyApp\Support\PaymentGatewayCalls::registerGatewayRelations();
            if (\App\Support\FeatureModels::has('shipping_agency')) {
                \Modules\AgencyApp\Support\PaymentGatewayCalls::registerShippingAgencyRelations(\App\Support\FeatureModels::of('shipping_agency'));
            }
        });
        self::registerGiftSide();
        self::registerDashboard();
        $this->callAfterResolving(\Modules\Ranking\Ports\RankingSources::class, fn (\Modules\Ranking\Ports\RankingSources $sources) => $sources->register(new \Modules\AgencyApp\Services\AgencyRankingSource()));
        self::registerRewardBoard();
        // the agency card of the V2 user resource; an empty resource when the user has no agency
        \App\Support\UserPayload::extend('user_v2', 'agencies', fn (\App\Models\User $u): array => ['agency' => \Modules\AgencyApp\Transformers\Api\V1\UserAgencyResource::make($u->agency)]);
        \App\Support\SettingsGuard::register('agencies', new \Modules\AgencyApp\Classes\AgencySettingsRule());
        \App\Support\SettingsGuard::judgeKeys('agencies', [\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY, \Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod::SETTING_KEY, 'zones_coins', 'super_admin_coins', 'shipping_coins', 'user_coins']);
        \App\Admin\Support\PanelSlots::register('media.dir', 'agencies', 'agencies', ['dir' => 'agencies']);
        \App\Admin\Support\PanelSlots::register('app_feature.row', 'agencies', 'agencies', ['name' => 'Agencies API Feature', 'name_ar' => 'ميزة الوكالات (واجهة التطبيق)', 'slug' => 'agencies', 'image' => 'images/app_features/host_agency.svg']);
        // the first screen a country / region sub account lands on when its role grants the agencies (the portals' login)
        \App\Admin\Support\PanelSlots::register('portal.landing', 'agency', 'agencies', ['country' => ['agencies', 25], 'region' => ['agencies', 35]]);
        $this->commands([
            \Modules\AgencyApp\Console\BackfillAgencyLetterAvatars::class,
            \Modules\AgencyApp\Console\FreezeUsersCommand::class,
            \Modules\AgencyApp\Console\ResetUserMonthlyDiamond::class,
            \Modules\AgencyApp\Console\BackfillAgencyCountryId::class,
            \Modules\AgencyApp\Console\ListUnsettledSalaryHosts::class,
            \Modules\AgencyApp\Console\RealTimeProjectMonthlyCommand::class,
            \Modules\AgencyApp\Console\RemainingDiamondUsersCommand::class,
            \Modules\AgencyApp\Console\PurgeSyntheticDiamondRowsCommand::class,
            \Modules\AgencyApp\Console\SettleSalaryHost::class,
            \Modules\AgencyApp\Console\UpdateAgencyMonthlyActivityCommand::class,
            \Modules\AgencyApp\Console\UpdateUserSalaries::class,
            \Modules\AgencyApp\Console\CloseTargetWindow::class,
            \Modules\AgencyApp\Console\ResetUserTodayDays::class,
            \Modules\AgencyApp\Console\ResetUserMonthlyDays::class,
            \Modules\AgencyApp\Console\SyncRoleLabels::class,
        ]);
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, fn (\Illuminate\Console\Scheduling\Schedule $schedule) => self::registerSchedule($schedule));
    }

    /** the Agencies tab of the dashboards and its three data endpoints: the base draws none of it, so a server without the agencies has neither */
    public static function registerDashboard(): void
    {
        // portals: the dashboards that draw them (an allow list: none named = the platform admin's only). The country and the region get the counts:
        // the cards answer a non-admin portal without a key of money (AgencyDashboardCards::getStats)
        $portals = ['admin', 'country', 'region'];
        \App\Admin\Support\PanelSlots::register('dashboard.tab', 'agencies', 'agencies', ['label' => 'Agencies', 'icon' => 'fa-building', 'view' => 'agencyapp::dashboard.agencies_tab', 'order' => 30, 'portals' => $portals]);

        foreach ([
            'agencyTarget' => ['statistics/agency-target', 120],
            'comparisonAgencyTarget' => ['statistics/comparison-agencies-target', 120],
            'getStats' => ['statistics/agency-stats', 60],
        ] as $action => [$uri, $ttl]) {
            \App\Admin\Support\PanelSlots::register('dashboard.card', $action, 'agencies', [
                'uri' => $uri,
                'handler' => fn (\Illuminate\Http\Request $request, \App\Admin\Support\DashboardCardScope $scope) => \Modules\AgencyApp\Services\AgencyDashboardCards::$action($request, $scope),
                'permission' => 'browse-dashboard',
                'ttl' => $ttl,
                'portals' => $portals,
            ]);
        }
    }

    /**
     * The agencies' side of the gift ledger: the gifts an agency's hosts received, the agency a ledger row was booked to, the agencies
     * tab of the Gift Summary page and the agency's name for the filter of a user's gifts tab. The gifts feature declares nothing about
     * an agency; a server without the gifts feature has no ledger, so none of this is declared.
     */
    /**
     * The Agency board of the ranking prizes (tab, filter, payout to the owner's bag): this feature fills it, so a server without it has none, and a
     * server without the ranking prizes (no RewardBoards class) gets nothing registered and no error. $boards is the class asked for (tests name one that is not there).
     */
    public static function registerRewardBoard(string $boards = \Modules\RankingReward\Support\RewardBoards::class): void
    {
        if (class_exists($boards)) {
            $boards::register('agency', 'agency', (new \Modules\AgencyApp\Support\AgencyRewardBoard())->__invoke(...));
        }
    }

    public static function registerGiftSide(): void
    {
        $giftLog = \Modules\Gifts\Support\Gifts\Rows::installed() ? \Modules\Gifts\Support\Gifts\Rows::logModel() : '';
        $tabs = 'Modules\Gifts\Support\GiftSummaryTabs';
        if ($giftLog === '') {
            return;
        }

        Agency::resolveRelationUsing('giftLogs', fn (Agency $a) => $a->hasMany($giftLog));
        $giftLog::resolveRelationUsing('agency', fn ($log) => $log->belongsTo(Agency::class, 'agency_id'));

        // the agency a user's gifts tab is narrowed to, named only when it is one of his own (the current one, or one he joined)
        \App\Support\FeatureCalls::register('agency.record_audio_usage', 'agencies', function (int $second): void {
            // one UPDATE ... used = used + ?, never `$project->used += $second; save()`: two hosts leaving the mic in the same moment both read the
            // same total and the second save wrote it back without the first one's seconds
            $project = \Modules\AgencyApp\Entities\RealtimeProject::where('type', 'audio')->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->first()
                ?? \Modules\AgencyApp\Entities\RealtimeProject::create(['type' => 'audio']);
            \Modules\AgencyApp\Entities\RealtimeProject::whereKey($project->getKey())->increment('used', $second);
        });
        // another feature lets a user go (a BD, country or region seat vacated): out of his agency through the membership (his month closed,
        // his gift rows and job finished, his label written), never a bare `agency_id = 0`. The owner of a live host agency stays a host in
        // it (owner 11-14): his seat is vacated, his membership is not touched (Adam 11-14, P1/P2). Answers whether he was taken out.
        \App\Support\FeatureCalls::register('agencies.release_member', 'agencies', fn (int $userId): bool => \Modules\AgencyApp\Support\Roles\ReleaseMember::release($userId));
        // the host has done his hour today: users.today_days is the agencies' column; one atomic UPDATE, so a day already counted is never set twice
        \App\Support\FeatureCalls::register('agency.count_hosting_day', 'agencies', fn (int $userId) => \Illuminate\Support\Facades\DB::table('users')->where('id', $userId)->where('today_days', 0)->update(['today_days' => 1]));
        // the hours on the mic that count a day (owner 11-16, AchievedDay): the rooms read the one definition through this port
        \App\Support\FeatureCalls::register('agencies.achieved_day_hours', 'agencies', fn (): float => \Modules\AgencyApp\Support\AchievedDay::hours());
        // the coins of a host's excess diamonds (remaining-diamonds, "coins"): credited through the wallet under this reason
        \App\Admin\Support\PanelSlots::register('wallet.credit_reason', \Modules\AgencyApp\Console\RemainingDiamondUsersCommand::CREDIT_REASON, 'agencies', ['type' => 'remaining_diamonds', 'title' => 'coin_log_type_remaining_diamonds']);
        // the host's diamond: its picture is uploaded on the agency settings page, and the panel draws it wherever a host's diamonds show
        \App\Admin\Support\DiamondIcon::register(\Modules\AgencyApp\Support\HostDiamondImage::KIND, \Modules\AgencyApp\Support\HostDiamondImage::KEY);
        \App\Support\FeatureCalls::register('agency.forget_time_log', 'agencies', fn (int $uid, int $userId) => \Illuminate\Support\Facades\DB::table('time_logs')->where(['uid' => $uid, 'user_id' => $userId])->delete());
        \App\Support\FeatureCalls::register('agency.member_name', 'agencies', function (int $userId, int $userAgencyId, int $agencyId): ?string {
            return Agency::query()->whereKey($agencyId)->where(function ($q) use ($userId, $userAgencyId) {
                $q->whereKey($userAgencyId)
                    ->orWhereIn('id', \Modules\AgencyApp\Entities\UsersJoinedAgency::query()->where('user_id', $userId)->select('agency_id'));
            })->value('name');
        });

        if (class_exists($tabs)) {
            $tabs::register('agencies', 'agencies', [
                'label' => fn (): string => __('Agencies'),
                'order' => 20,
                'model' => function ($query) {
                    $query->select('agency_id', \Illuminate\Support\Facades\DB::raw('SUM(giftPrice) as total'))
                        ->whereNotNull('agency_id')
                        ->whereHas('agency', function ($q) {})
                        ->groupBy('agency_id')
                        ->orderBy('agency_id');
                },
                'card' => function ($row): string {
                    $agency = $row->agency;

                    return $agency
                        ? \Modules\Gifts\Support\GiftSummaryTabs::entityDisplay($agency->id, $agency->name, $agency->img, 'icon-agency.jpg', route('admin.agency.profile', $agency->id))
                        : '';
                },
            ]);
        }
    }

    /** What the base asks of the agencies feature through FeatureCalls (UserService / MiscHelperService used to read these tables themselves). */
    public static function registerFeatureCalls(): void
    {
        // id => label of the active agencies (salary withdrawal's filters): the same dropdowns the agencies' own screens draw, without the "no agency" option
        \App\Support\FeatureCalls::register('agency.filter_options', 'agencies', fn (string $kind): array => array_diff_key(
            $kind === 'with_owner' ? \Modules\AgencyApp\Support\AgencyFilterOptions::withOwner() : \Modules\AgencyApp\Support\AgencyFilterOptions::plain(),
            [0 => true]
        ));

        // the answers the features that do not require agencies ask (each asks with its own default: nobody owns an agency, none is a charge agent ...)
        $directory = fn () => \Modules\AgencyApp\Support\AgencyDirectories::current();
        // the diamonds: the exchange settings are read through the settings cache (a settings row saved or deleted drops them), the user's monthly
        // diamond rows and exchanges, the claims table the diamond job writes, and the failed diamond job that must never be replayed
        foreach (['saved', 'deleted'] as $event) {
            \App\Models\Setting::{$event}(function (): void {
                foreach (['exchange_coin_percentage', 'exchange_min_diamonds', 'exchange_coins_for_min'] as $key) {
                    \App\Helpers\Common::forgetSettingCaches($key);
                }
            });
        }
        \App\Models\User::resolveRelationUsing('monthlyDiamondReceive', fn (\App\Models\User $u) => $u->hasMany(\Modules\AgencyApp\Entities\MonthlyDiamondReceive::class, 'user_id', 'id'));
        \App\Models\User::resolveRelationUsing('exchangeLogs', fn (\App\Models\User $u) => $u->hasMany(\Modules\AgencyApp\Entities\ExchangeLog::class));
        \App\Console\Commands\PruneStaleData::retain('increase_diamond_dispatch_claims', 3);
        $statRows = \App\Admin\Support\UserStatisticParts::ROW;
        \App\Admin\Support\PanelSlots::register($statRows, 'exchange_logs.earned', 'agencies', ['side' => 'earned', 'key' => 'exchange_logs', 'label' => 'exchange_logs', 'value' => fn (\App\Models\User $u) => $u->exchangeLogs?->sum('value') ?? 0]);
        \App\Support\FailedJobs\FailedJobRules::keep('Modules\\AgencyApp\\Jobs\\IncreaseDiamondJob', 'kept in failed_jobs as evidence - do NOT queue:retry blindly (NOT idempotent: a plain increment, no dispatch-key claim - see #368); confirm by hand whether monthly_diamond_receives already reflects it before deciding to replay or discard', 'agencies');
        \App\Support\FailedJobs\FailedJobRules::deny('Modules\\AgencyApp\\Jobs\\IncreaseDiamondJob', 'a replay adds the diamonds a second time: IncreaseDiamondJob is a plain increment with no dispatch-key claim (#368, #1279); its failed_jobs rows are kept as evidence - confirm by hand whether monthly_diamond_receives already reflects it, then discard or fix by hand', 'agencies');
        // the wallet's reports and the user form ask these (each with its own default): the exchange report of a user, and the diamond ledger row of an admin correction
        \App\Support\FeatureCalls::register('diamonds.exchange_report', 'agencies', function (int $userId, ?string $start, ?string $end) {
            $data = \Modules\AgencyApp\Entities\ExchangeLog::where('user_id', $userId)
                ->when($start && $end, fn ($q) => $q->whereDate('created_at', '>=', $start)->whereDate('created_at', '<=', $end))
                ->orderBy('created_at', 'desc')
                ->paginate(10);

            return \Modules\AgencyApp\Http\Resources\ExchangeCoinsReportResource::collection($data);
        });
        \App\Support\FeatureCalls::register('diamonds.log_admin_adjustment', 'agencies', function (int $userId, float $amount, float $before): void {
            \Modules\AgencyApp\Helpers\UserDiamondLogHelper::logByType($userId, $amount, $before, \Modules\AgencyApp\Enum\UserDiamondLogType::ADMIN_ADJUSTMENT);
        });
        // the dollar wallet credits an agency's commission to the agency's own wallet through this (a live host agency only). The agency's row
        // is locked first, then its wallet (the order the deletion locks in), and read under that lock: a deletion either waits for the credit
        // and finds it in the wallet, or ran first and the credit finds the agency deleted (Youssef 11-13)
        \App\Support\FeatureCalls::register('agency.credit_commission', 'agencies', function (int $agencyId, $amount, string $type, $relatedId, ?string $operationId, ?int $sourceUserId): void {
            \Illuminate\Support\Facades\DB::transaction(function () use ($agencyId, $amount, $type, $relatedId, $operationId, $sourceUserId): void {
                $agency = \Illuminate\Support\Facades\DB::table('agencies')->where('id', $agencyId)->lockForUpdate()->first(['type', 'deleted_at']);
                if ($agency === null || (int) $agency->type !== 1) {
                    return;
                }
                if ($agency->deleted_at === null) {
                    \Modules\AgencyApp\Services\AgencyWalletHelper::addBalance($agencyId, $amount, $type, $relatedId, $operationId, $sourceUserId);

                    return;
                }
                // a commission that arrives after its agency was deleted (a job that was already waiting) is the app's profit, with its own line
                $usd = bcadd(is_float($amount) ? sprintf('%.4F', $amount) : (string) $amount, '0', 4);
                if (bccomp($usd, '0', 4) > 0 && ! \Modules\AgencyApp\Services\Agencies\AgencyDeletion::forfeitLateCredit($agencyId, $usd, $operationId, $type, $relatedId, $sourceUserId)) {
                    \Illuminate\Support\Facades\Log::error('a commission of a deleted agency could not be written as the app\'s profit', ['agency_id' => $agencyId, 'usd' => $usd, 'operation' => $operationId]);
                }
            });
        });
        \App\Support\FeatureCalls::register('agency.live_type', 'agencies', fn (int $agencyId): ?int => $directory()->liveType($agencyId));
        \App\Support\FeatureCalls::register('agency.owns_agency', 'agencies', fn (int $userId): bool => $directory()->ownsAgency($userId));
        \App\Support\FeatureCalls::register('agency.owns_charge_agency', 'agencies', fn (int $userId): bool => $directory()->ownsChargeAgency($userId));
        \App\Support\FeatureCalls::register('agency.managed_ids', 'agencies', fn (int $userId): array => $directory()->managedAgencyIds($userId));
        \App\Support\FeatureCalls::register('agency.is_charge_agent', 'agencies', fn (\App\Models\User $user): bool => $directory()->isChargeAgent($user));
        \App\Support\FeatureCalls::register('agency.exclude_charge_agents', 'agencies', fn (\Illuminate\Database\Eloquent\Builder $users) => $directory()->withoutChargeAgents($users));
        \App\Support\FeatureCalls::register('agency.next_target_diamonds', 'agencies', fn (int $diamonds): ?int => $directory()->nextLadderDiamonds($diamonds));

        \App\Support\FeatureCalls::register('agency.active_app_owner_ids', 'agencies', fn () => \Modules\AgencyApp\Entities\Agency::query()->where('status', 1)->pluck('app_owner_id'));

        // the dashboard's money cards: the targets' sums of a window, for the users the scope keeps
        \App\Support\FeatureCalls::register('earnings.target_totals', 'agencies', function ($from, $to, \Closure $userScope): array {
            $row = \Modules\AgencyApp\Entities\UserTargetEarning::whereHas('user', $userScope)
                ->where('created_at', '>=', $from)
                ->where('created_at', '<=', $to)
                ->selectRaw('SUM(pending_earning_usd) as total_pending, SUM(agency_earning_usd) as total_agency, SUM(earning_usd) as total_user')
                ->first();

            return ['pending' => $row->total_pending ?? 0, 'agency' => $row->total_agency ?? 0, 'user' => $row->total_user ?? 0];
        });

        // the diamonds of $1 the app shows a host's diamonds with: the coin's price (owner 11-11: one price; a gift's coin is a host's diamond, 1:1).
        // The key keeps its name for the apps already installed; the old target rate answers only while no coin price is set.
        \App\Support\UserPayload::register('target_diamonds_per_usd', 'agencies', function () {
            try {
                return (float) app(\App\Contracts\CoinRate::class)->current();
            } catch (\App\Exceptions\CoinRateUnavailable) {
                return \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::getTargetDiamondsPerUsd();
            }
        });

        // the name of the agency a wallet message is about, in the message's name and target (the base renders the message, the agencies know their names)
        \App\Support\UserPayload::extend('wallet_message', 'agencies', function (array $data, $resource, array $ctx): array {
            $agencyName = str_contains((string) ($ctx['key'] ?? ''), 'agency') && ! empty($data['agency_id'])
                ? \Modules\AgencyApp\Entities\Agency::find($data['agency_id'])?->name
                : null;

            return $agencyName === null ? [] : ['name' => $agencyName, 'target' => $agencyName];
        });

        // a user who owns an agency as its app owner (the panel owner_id is a different account) cannot delete his account
        \App\Support\UserPayload::register('account_delete_blocker', 'agencies', fn ($userId): ?string => \Modules\AgencyApp\Entities\Agency::where('app_owner_id', $userId)->exists() ? "This User is the host Of agency can't delete it" : null);

        // the host's month in the earnings table: {total_usd, current_total_hour, current_total_day, diamond}
        \App\Support\UserPayload::register('host_earnings', 'agencies', function ($user, $resource, array $ctx): array {
            ['month' => $month, 'year' => $year] = $ctx;
            $earnings = app(\Modules\AgencyApp\Repositories\UserEarningsRepository::class);
            $totalSalary = $earnings->TotalSalary($user->id, $month, $year);
            $row = $earnings->getByUser($user->id, $month, $year, 1);

            $out = ['total_usd' => 0, 'current_total_hour' => '0 / 0', 'current_total_day' => '0 / 0', 'diamond' => '0 / 0'];
            if ($row == null) {
                return $out;
            }

            $out['total_usd'] = $totalSalary;
            $out['current_total_hour'] = $row->hours;
            $out['current_total_day'] = $row->days;
            $diamonds = $row->diamond;
            $out['diamond'] = $diamonds ?? $out['diamond'];
            if ($diamonds) {
                $parts = explode('/', str_replace(' ', '', $diamonds));
                $firstNumber = intval($parts[0]);
                // the next level of the ladder in force (as the admin has set it), not of any generation ever written (backlog 151)
                $nextTarget = app(\Modules\AgencyApp\Contracts\TargetLadder::class)->levelAbove($firstNumber);
                if ($nextTarget) {
                    $out['diamond'] = $firstNumber . ' / ' . $nextTarget->diamonds;
                }
            }

            return $out;
        });
    }

    /**
     * Follows the target period (owner, 2026-10-11): monthly on the 1st for a monthly target, as it always did; every ten minutes
     * for a daily/weekly/fifteen-day target, where it converts the window that agencies:close-target-window has just settled (once per
     * user per window).
     */
    public static function registerSchedule(\Illuminate\Console\Scheduling\Schedule $schedule): void
    {
        // Runs the same calculateUserSalary() money path as users:update-salaries, so it gets the same 30-minute mutex. That mutex
        // is per command; what keeps the two (and agencies:close-target-window) out of the engine at the same time at 00:00 on the 1st is
        // the salary engine lock all three take inside the command, UpdateUserSalaries::LOCK (#210). Two passes over the same hosts
        // used to run side by side and deadlock each other on user_target_earnings gap locks + bd_monthly_earnings. Whichever gets
        // the engine first, the month is closed for every host and marked closed; a close that times out or dies is done by the next
        // sweep (settlePendingMonthClose). Firing monthly, a 30-minute expiry can never skip a cycle.
        // The only task on this schedule that had no mutex, on the one command
        // that writes money. The per-host Cache::add() lock inside the sweep is
        // 30 seconds and is a de-duplicator, not a guard: a run that is still
        // walking its hosts after 30 seconds - and the settings-change
        // reconciliation pass walks all of them - hands its remaining hosts to
        // the next run, so two processes recalculate and write the same
        // user_target_earnings row concurrently.
        //
        // 30-minute expiry, not the default 24h: a wedged run must not silence
        // the salary sweep for a day (rooms:sync-occupancy learned that on
        // 2026-06-11). Three missed cycles is the worst case.
        $schedule->command('users:update-salaries')
            ->everyTenMinutes()
            ->withoutOverlapping(30)
            ->appendOutputTo(storage_path('logs/update-user-salaries.log'))
            ->runInBackground();

        // Settles the target window that has just ended - the counterpart of
        // users:reset-monthly-diamond for the three sub-monthly periods, which
        // had no close pass at all. The sweep above can only see the window it
        // is standing in and only hosts who have just been gifted, so without
        // this the last ten minutes of every window and every hour streamed
        // after the window's final gift were lost (see CloseTargetWindow's
        // docblock for the measured figures).
        //
        // Ten minutes, matching the sweep: it is the interval that decides how
        // stale a just-closed window may be. Its own once-per-window cache
        // claim, not withoutOverlapping(), is what makes the other 143 runs a
        // cache read. Inert while the period is monthly, which is every live
        // client today.
        $schedule->command('agencies:close-target-window')
            ->everyTenMinutes()
            ->withoutOverlapping(30)
            ->appendOutputTo(storage_path('logs/close-target-window.log'))
            ->runInBackground();

        // Refresh the denormalized "most active agency this month" signal that the
        // agency listing orders by. Hourly keeps it fresh cheaply; the month-start
        // run rolls it over to the new month (last month's leaders reset to 0).
        $schedule->command('agency:update-monthly-activity')
            ->hourly()
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/agency-monthly-activity.log'))
            ->runInBackground();

        $schedule->command('agency:update-monthly-activity')
            ->monthlyOn(1, '00:01')
            ->atUtcDay()
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/agency-monthly-activity-rollover.log'))
            ->runInBackground();

        $schedule->command('users:reset-monthly-days')
            ->monthlyOn(1, '00:00')
            ->atUtcDay()
            ->appendOutputTo(storage_path('logs/users-reset-monthly-days.log'))
            ->runInBackground();

        $schedule->command('users:reset-today-days')
            ->dailyAt('00:00')
            ->atUtcDay()
            ->appendOutputTo(storage_path('logs/users-reset-today-days.log'))
            ->runInBackground();

        $schedule->command('users:reset-monthly-diamond')
            ->monthly()
            ->atUtcDay()
            ->withoutOverlapping(30)
            ->appendOutputTo(storage_path('logs/users-reset-monthly-diamond.log'))
            ->runInBackground();

        $schedule->command('remaining-diamonds')
            ->monthly()
            ->atUtcDay()
            ->when(fn () => \Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod::type() === \Modules\AgencyApp\Support\TargetPeriod::MONTHLY)
            ->appendOutputTo(storage_path('logs/remaining-diamonds.log'))
            ->runInBackground();

        $schedule->command('remaining-diamonds')
            ->everyTenMinutes()
            ->withoutOverlapping(30)
            ->when(fn () => \Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod::type() !== \Modules\AgencyApp\Support\TargetPeriod::MONTHLY)
            ->appendOutputTo(storage_path('logs/remaining-diamonds.log'))
            ->runInBackground();
    }

    /** The data of the earnings and agency-join-log tabs of the panel's user profile (UserController::show used to query UserTargetEarning / UsersJoinedAgency itself). */
    public static function registerProfileTabData(): void
    {
        // the tab of the country / region / BD portals' user profile that is this feature's: the agency join log. The earnings tab (a host's
        // USD earnings, its withdrawals and its net) is gone from the portals: a portal sees no money of the app (Karam's crawl 11-12, A12)
        \App\Admin\Support\ProfileTabs::register('user-agency', 'agencies', 'Agency join logs', fn (User $u, $r) => view('agencyapp::partials.portal_profile_user_agency_tab', \App\Admin\Support\ProfileTabs::portalData($u, $r) + \App\Admin\Support\ProfileTabData::load('portal.user-agency', $u, $r)), null, 70, [\App\Admin\Support\ProfileTabs::SURFACE_PORTAL]);

        \App\Admin\Support\ProfileTabData::register('portal.user-agency', 'agencies', function (User $user, $request): array {
            $joinDate = $request->input('join_date');
            $userJoinAgencies = \Modules\AgencyApp\Entities\UsersJoinedAgency::with(['kickedByApp', 'kickedByAdmin'])->where('user_id', $user->id)->with('agency')->when(isset($joinDate), function ($query) use ($joinDate) {
                $query->whereDate('join_date', $joinDate);
            })->orderByDesc('id')->paginate(10, ['*'], 'user_agency_page');

            return ['userJoinAgencies' => $userJoinAgencies];
        });

        \App\Admin\Support\ProfileTabData::register('earnings', 'agencies', function (User $user, $request): array {
            $year = $request->input('year');
            $month = $request->input('month');
            $targetEarnings = \Modules\AgencyApp\Entities\UserTargetEarning::with('agency:id,name')
                ->where('user_id', $user->id)
                ->when($year, fn ($q) => $q->where('year', $year))
                ->when($month, fn ($q) => $q->where('month', $month))
                ->orderByDesc('id')
                ->paginate(10, ['*'], 'earnings_page');

            return ['targetEarnings' => $targetEarnings];
        });

        \App\Admin\Support\ProfileTabData::register('user-agency', 'agencies', function (User $user, $request): array {
            $joinDate = $request->input('join_date');
            $userJoinAgencies = \Modules\AgencyApp\Entities\UsersJoinedAgency::with(['agency:id,name,type', 'kickedByApp:id,name', 'kickedByAdmin:id,name'])
                ->where('user_id', $user->id)
                ->when($joinDate, fn ($q) => $q->whereDate('join_date', $joinDate))
                ->orderByDesc('id')
                ->paginate(10, ['*'], 'user_agency_page');

            return ['userJoinAgencies' => $userJoinAgencies];
        });
    }

    /** What UserService loads of the agencies for the my-store screen (the base used to name these relations itself). */
    public static function registerUserInfoSections(): void
    {
        \App\Support\UserInfoSections::relations('my_data', 'agencies', ['agency' => fn ($q) => $q->withCount('members')->with(['owner' => fn ($q) => $q->select(['id'])->with('profile:id,user_id,avatar')]), 'shippingAgency:id,app_owner_id,name,img', 'agencyUserJob', 'ownAgency']);
        \App\Support\UserInfoSections::relations('users_details', 'agencies', ['agency' => fn ($q) => $q->with(['owner' => fn ($q) => \App\Support\UserPayload::preload($q->select(['id']), 'avatar')]), 'shippingAgency:id,app_owner_id,name,img']);
        \App\Support\UserInfoSections::relations('profile_data', 'agencies', ['agency' => fn ($query) => $query->withCount('members'), 'shippingAgency']);
        \App\Support\UserInfoSections::relations('users_card', 'agencies', ['agency:id,owner_id,name,type']);
        \App\Support\UserInfoSections::relations('user_search_hand', 'agencies', ['agency' => fn ($q) => $q->select('id', 'name', 'app_owner_id')->with('owner:id,name')]);
        UserInfoSections::relations('my_store', 'agencies', ['agency', 'totalUserSalary']);
        \Modules\AgencyApp\Support\ProfileRoomsParts::register();
    }

    /**
     * Who an official message reaches when it is addressed to this feature's people (the job used to query Agency / Bd /
     * ShippingAgency itself). The sender scope arrives in the filters and every query goes through OfficialMessageAudiences::scoped(),
     * which keeps it fail-closed.
     */
    public static function registerOfficialMessageAudiences(): void
    {
        $owner = 'agencies';
        $inScope = fn ($q, array $f) => $q->when(($f['scope'] ?? [0]) !== [], fn ($inner) => $inner->whereIn('country_id', $f['scope']));

        OfficialMessageAudiences::register('agency', $owner, function (array $f): array {
            $agencies = OfficialMessageAudiences::scoped(\Modules\AgencyApp\Entities\Agency::query(), $f, ['all'])->get();
            $ids = [];

            foreach ($agencies as $agency) {
                if ($f['member_title'] === 'owner') {
                    $ids = $agencies->pluck('app_owner_id')->toArray();
                } elseif ($f['member_title'] === 'admin') {
                    $ids = array_merge($ids, $agency->admins->pluck('user_id')->toArray());
                } elseif ($f['member_title'] === 'members') {
                    $ids = array_merge($ids, $agency->members->pluck('user_id')->toArray());
                }
            }

            return $ids;
        }, \Modules\AgencyApp\Selectables\Agencies::class, 'agency_ids');

        OfficialMessageAudiences::register('shipping_agency', $owner, fn (array $f) => OfficialMessageAudiences::scoped(\Modules\PaymentGateways\Entities\ShippingAgency::query(), $f, ['all'])->pluck('app_owner_id')->toArray(), \Modules\PaymentGateways\Selectables\ShippingAgencies::class, 'shipping_agency_ids');

        OfficialMessageAudiences::register('multi.host_users', $owner, fn (array $f) => $inScope(User::query(), $f)
            ->whereNotNull('agency_id')
            ->where('agency_id', '!=', 0)
            ->where(function ($query) {
                $query->whereDoesntHave('ownAgency')
                    ->orWhereDoesntHave('shippingAgency');
            })
            ->pluck('id')->toArray());

        OfficialMessageAudiences::register('multi.host_agencies', $owner, fn (array $f) => $inScope(User::query(), $f)
            ->whereNotNull('agency_id')
            ->where('agency_id', '!=', 0)
            ->whereHas('ownAgency')
            ->pluck('id')->toArray());

        OfficialMessageAudiences::register('multi.charge_agencies', $owner, fn (array $f) => $inScope(User::query(), $f)
            ->whereNotNull('agency_id')
            ->where('agency_id', '!=', 0)
            ->whereHas('shippingAgency')
            ->pluck('id')->toArray());
    }

    /** The agency audiences of the official message form (admin/official_msgs/create): the base form has none of them (moved here from OfficialMessageController as they were). */
    public static function registerOfficialMessageForm(): void
    {
        $members = fn (): array => ['owner' => __('owner'), 'admin' => __('admins'), 'members' => __('members')];
        $panel = \App\Admin\Support\PanelSlots::class;
        $country = fn (Form $form, \Closure $field, string $audience, string $label) => $form->select($field('feature_ids', $audience), $label)
            ->options('/api/search/countries')
            ->ajax('/api/search/countries', 'id', 'name');

        $panel::register(\App\Admin\Support\OfficialMessageForm::AUDIENCE, 'agency', 'agencies', [
            'label' => 'agency',
            'order' => 10,
            'single' => function (Form $form, \Closure $field, array $ctx) use ($members, $country) {
                $form->select($field('sub_feature', 'agency'), __('agencies scope'))->options([
                    'all' => __('all agencies'),
                    'country' => __('All Agencies in Country'),
                    'ids' => __('Specific Agency by ID'),
                ])->when('country', function (Form $form) use ($field, $country) {
                    $country($form, $field, 'agency', __('agencies country'));
                })->when('ids', function (Form $form) use ($field, $members) {
                    $form->belongsToMany('agency_ids', \Modules\AgencyApp\Selectables\Agencies::class, trans('agencies'));
                    $form->select($field('member_title', 'agency'), __('recipients within agency'))->options($members());
                })->default('owner');
            },
            'manager' => function (Form $form, \Closure $field, array $ctx) use ($members) {
                $form->select($field('sub_feature', 'agency'), __('agencies scope'))->options([
                    'area_country' => __('All Agencies around your region'),
                    'country' => __('All Agencies in Country'),
                    'ids' => __('Specific Agency by ID'),
                ])->when('ids', function (Form $form) use ($field, $members) {
                    $form->belongsToMany('agency_ids', \Modules\AgencyApp\Selectables\Agencies::class, trans('agencies'));
                    $form->select($field('member_title', 'agency'), __('recipients within agency'))->options($members())->default('owner');
                })->when('country', function (Form $form) use ($field, $ctx) {
                    $form->select($field('feature_ids', 'agency'), __('agencies country'))->options(($ctx['areas'])());
                });
            },
        ]);

        $panel::register(\App\Admin\Support\OfficialMessageForm::AUDIENCE, 'shipping_agency', 'agencies', [
            'label' => 'shipping agency',
            'order' => 50,
            'single' => function (Form $form, \Closure $field, array $ctx) use ($country) {
                $form->select($field('sub_feature', 'shipping_agency'), __('shipping agencies scope'))->options([
                    'all' => __('All Shipping Agencies'),
                    'country' => __('Shipping Agencies in Specific Country'),
                ])->when('country', function (Form $form) use ($field, $country) {
                    $country($form, $field, 'shipping_agency', __('shipping agencies country'));
                });
            },
            'manager' => function (Form $form, \Closure $field, array $ctx) {
                $form->select($field('sub_feature', 'shipping_agency'), __('shipping agencies scope'))->options([
                    'ids' => __('Specific shipping Agency by ID'),
                    'area_country' => __('shipping agency around your regions'),
                    'country' => __('Shipping Agencies in Specific Country'),
                ])->when('ids', function (Form $form) use ($field) {
                    $form->belongsToMany('shipping_agency_ids', \Modules\PaymentGateways\Selectables\ShippingAgencies::class, trans('agencies'));
                    $form->select($field('member_title', 'shipping_agency'), __('recipients within agency'))->options(['owner' => __('owner')])->default('owner');
                })->when('country', function (Form $form) use ($field, $ctx) {
                    $form->select($field('feature_ids', 'shipping_agency'), __('shipping agencies country'))->options(($ctx['areas'])());
                });
            },
        ]);

        $panel::register(\App\Admin\Support\OfficialMessageForm::MULTI, 'host_users', 'agencies', ['label' => 'hosts', 'order' => 10]);
        $panel::register(\App\Admin\Support\OfficialMessageForm::MULTI, 'host_agencies', 'agencies', ['label' => 'Host Agencies', 'order' => 20]);
        $panel::register(\App\Admin\Support\OfficialMessageForm::MULTI, 'charge_agencies', 'agencies', ['label' => 'charge agencies', 'order' => 30]);
    }

    /**
     * The agency buttons on the panel's user lists (the base screens used to draw them: UserController, FreeUserController,
     * UserFamilyController). Two guards, so two keys each:
     *  - 'users' needs the capability of the screen ('kick-agency-switch-users' ...; the change button's prefix has been
     *    'chang-agency-switch' since the first commit and is what the permission table holds);
     *  - 'free-users' and 'users-family' draw them with no capability check, only the row condition.
     * The "kick from family" button is the families' own (FamilyServiceProvider registers it on the same screens and orders). Orders 10-12 keep them in front of the other features' buttons (invite-switch is 20), as the base drew them.
     */
    public static function registerUserRowActions(): void
    {
        $inAgency = fn ($row) => (int) $row->agency_id >= 1;
        $kickAgency = fn ($row, \Illuminate\Http\Request $r) => new \Modules\AgencyApp\Actions\KickOfAgencyAction();
        $change = fn ($row, \Illuminate\Http\Request $r) => new \Modules\AgencyApp\Actions\ChangeAgencyAction($row->id);
        $users = ['users'];
        $open = ['free-users', 'users-family'];

        \App\Admin\Support\UserRowActions::register('kick-agency', 'agencies', $kickAgency, 'kick-agency-switch', 10, $inAgency, $users);
        \App\Admin\Support\UserRowActions::register('change-agency', 'agencies', $change, 'chang-agency-switch', 12, $inAgency, $users);

        \App\Admin\Support\UserRowActions::register('kick-agency-open', 'agencies', $kickAgency, null, 10, $inAgency, $open);
        \App\Admin\Support\UserRowActions::register('change-agency-open', 'agencies', $change, null, 12, $inAgency, $open);
    }

    /**
     * The two agency columns of the 'users' list (the base screen used to draw them).
     * Both sit right after the base's 'name' column ($after = 'name'): the screen calls UserGridColumns::applyAfter(..., 'name') there (A4-1 base patch).
     */
    public function registerUserGridColumns(): void  // not static: a closure made in a static method is static and cannot be bound to the row (Encore binds the display to it)
    {
        // the columns the free-users list draws itself
        \App\Admin\Support\UserGridColumns::reserve(['reals.user_id', 'target', 'total_charge_level'], 'agencies');
        // the diamonds balance stays out of the users export and the list of an admin who cannot edit it
        \App\Admin\Support\UserGridColumns::hide('diamond_balance', 'agencies', ['users']);
        \App\Admin\Support\UserGridColumns::hide('is_host', 'agencies', ['users']);
        // 'users' draws the badge for a user without an agency; the portals' list draws nothing and sorts on the column
        \App\Admin\Support\UserGridColumns::register('agency_id', 'agencies', 'Agency', null, null, ['users', 'portal-users'], 20, null, 'name', function ($column, $grid, string $screen) {
            if ($screen === 'portal-users') {
                $column->display(function () {
                    $agency = $this->agency;

                    return $agency ? app(\Modules\AgencyApp\Presenters\AgencyCardPresenter::class)->adminAgencyData($agency) : '';
                })->sortable();

                return;
            }
            $column->display(function () {
                $agency = $this->agency;

                return $agency ? app(\Modules\AgencyApp\Presenters\AgencyCardPresenter::class)->adminAgencyData($agency) : \Modules\AgencyApp\Providers\AgencyAppServiceProvider::noAgencyBadge();
            });
        });

        \App\Admin\Support\UserGridColumns::register('shipping_agency_id', 'agencies', 'shipping agency', function () {
            $agency = $this->shippingAgency;

            return $agency ? app(\Modules\AgencyApp\Presenters\AgencyCardPresenter::class)->adminShippingAgencyData($agency) : \Modules\AgencyApp\Providers\AgencyAppServiceProvider::noAgencyBadge();
        }, null, ['users'], 21, null, 'name');
    }

    public static function noAgencyBadge(): string
    {
        return '<span class="ug-link-none"><i class="fa fa-minus-circle"></i> ' . __('None') . '</span>';
    }

    /** Handle-action allow-list entries this feature owns (HandleActionPolicy keeps only the base's own). */
    public static function registerHandleActions(): void
    {
        \App\Admin\Support\HandleActionRegistry::register('agencies', [
            'actions' => [
                \Modules\AgencyApp\Actions\AcceptAgencyAction::class => ['models' => [\Modules\AgencyApp\Entities\Agency::class], 'permissions' => null],
                \Modules\AgencyApp\Actions\RefuseAgencyAction::class => ['models' => [\Modules\AgencyApp\Entities\Agency::class], 'permissions' => null],
                \Modules\AgencyApp\Actions\ChangeAgencyAction::class => ['models' => [\App\Models\User::class], 'permissions' => null],
                \Modules\AgencyApp\Actions\ChangeUsersAgencyAction::class => ['models' => [\Modules\AgencyApp\Entities\Agency::class], 'permissions' => null],
                \Modules\AgencyApp\Actions\KickOfAgencyAction::class => ['models' => [\App\Models\User::class], 'permissions' => ['kick-agency-switch-users', 'kick-agency-switch-hosts', 'edit-free-users', 'edit-users-family', 'edit-admin-users']],
                \Modules\AgencyApp\Actions\PayEarningsAction::class => ['models' => null, 'permissions' => null],
                \Modules\AgencyApp\Actions\EarningsAction::class => ['models' => null, 'permissions' => null],
                \Modules\AgencyApp\Actions\ShippingAgencyChargeAction::class => ['models' => null, 'permissions' => null],
                // the platform admin's deletion of an agency (owner 11-13): its own authorize() holds it to the admin panel and agencies.delete-agency
                \Modules\AgencyApp\Actions\DeleteAgencyAction::class => ['models' => [\Modules\AgencyApp\Entities\Agency::class], 'permissions' => null],
            ],
            'deletePermissions' => [
                \Modules\AgencyApp\Entities\AgencyJoinRequest::class => 'agencies-join-requests',
                \Modules\AgencyApp\Entities\EarningPayoutTransaction::class => 'earning-payout-history',
                \Modules\AgencyApp\Entities\RemainingDiamond::class => 'remaining-diamonds-history',
                \Modules\AgencyApp\Entities\UserTargetEarning::class => 'host-earnings',
                \Modules\AgencyApp\Entities\UsersJoinedAgency::class => 'hosts',
                \Modules\AgencyApp\Entities\AgencyUserJob::class => 'agencyUserJob',
                \Modules\AgencyApp\Entities\Exchange::class => 'exchange',
                \Modules\AgencyApp\Entities\ExchangeLog::class => 'charger-reports',
            ],
            'platformOnlyModels' => [
                \Modules\AgencyApp\Entities\Agency::class,
                // a host's achieved target is what his salary is worked from (Salim 11-20): its rows are deleted by the platform admin only.
                // Its owner was 'achieved-Target', a permission no screen carries (the screen that lists it is user-agent-target).
                \Modules\AgencyApp\Entities\UserTarget::class,
            ],
        ]);
    }

    /** N1ج: agencies hand User its live-time-this-month; john deletes the base copy on User.php after this lands */
    public static function registerUserExtensions(): void
    {
        // the registry is static and tests boot the app many times in one process: our own second boot is not a conflict
        if ((UserExtensions::registered()['methods']['getLiveTimeThisMonth'] ?? null) === 'agencies') {
            return;
        }

        UserExtensions::method('getLiveTimeThisMonth', function (User $user) {
            $fromDate = Boundaries::today(Boundaries::range(Boundaries::MONTH)[0]);
            $period = AgencyMembershipService::getEffectiveJoinPeriod($user->id, $user->agency_id, $fromDate);

            return app(\Modules\AgencyApp\Support\MicHours::class)->hoursBetween((int) $user->id, $period['start_date'], $period['end_date']);
        }, 'agencies');
    }

    /**
     * The agencies' half of the cut from User.php: the job rows an app user holds in an agency and the extra info the join request
     * collects, under the names the screens and resources already call. A member defined on User wins over a resolver, so
     * registering first changes nothing; the base deletes its copies in the same change.
     */
    public static function registerUserRelations(): void
    {
        \Modules\AgencyApp\Support\AgencyUserSurface::register();
        \Modules\AgencyApp\Support\UserHostingSurface::register();
        \Modules\AgencyApp\Support\AdminSurface::register();
        \Modules\AgencyApp\Support\LedgerSurface::register();
        User::resolveRelationUsing('agencyUserJob', fn (User $u) => $u->hasOne(AgencyUserJob::class, 'user_id', 'id'));
        User::resolveRelationUsing('additionalInfo', fn (User $u) => $u->hasMany(AdditionalInfo::class, 'user_id'));
        User::resolveRelationUsing('agencyAdmins', fn (User $u) => $u->hasOne(AgencyUserJob::class, 'user_id')->where('type', 'requestManger'));
        User::resolveRelationUsing('agencyJobs', fn (User $u) => $u->hasMany(AgencyUserJob::class, 'user_id'));
        // the charge countries (the countries a charging agency may serve) are the agencies' table; the base's Country no longer names the entity

        // the registry is static and tests boot the app many times in one process: our own second boot is not a conflict
        if ((UserExtensions::registered()['attributes']['is_admin_in_agency'] ?? null) === 'agencies') {
            return;
        }

        UserExtensions::attribute('is_admin_in_agency', fn (User $u) => $u->agencyJobs()->where('type', 'requestManger')->exists(), 'agencies');
    }

    /**
     * Register the service provider.
     *
     * @return void
     */
    public function register()
    {
        // a job queued before the diamonds left the wallet carries the wallet's class name: it must still unserialize
        if (! class_exists('Modules\Wallet\Jobs\IncreaseDiamondJob', false)) {
            class_alias(\Modules\AgencyApp\Jobs\IncreaseDiamondJob::class, 'Modules\Wallet\Jobs\IncreaseDiamondJob');
        }
        // registered here, not in boot(): the platform panel's route groups are built right after the route provider boots and read the roles this feature keeps out of it
        // the roles of agency staff work from the agency app, never from the platform panel; the roles grid and pickers do not list them
        \App\Admin\Support\PortalRoles::register('agency_app', 'agency', ['holds_role' => false, 'hidden' => true, 'deny_admin' => true]);
        \App\Admin\Support\PortalRoles::register('agency_app', 'agency-owner', ['holds_role' => false, 'hidden' => true]);
        // kill switches / mode switches with a guarded writer of their own: the generic settings savers must not touch them
        // and the three keys salary:freeze-legacy-week writes: they move the weekly windows, so only that command writes them
        \App\Services\Settings\SensitiveKeyGuard::protect('agencies', ['agency_target_system', ...\Modules\AgencyApp\Support\TargetPeriod::CUTOVER_KEYS]);
        \App\Services\Settings\SensitiveKeyGuard::spoofSensitive('agencies', ['agency_target_period']);
        require_once module_path('AgencyApp', 'Support/helpers.php');
        \App\Support\FeatureCalls::register('agency.in_countries', 'agencies', function ($sub, array $countryIds): void {
            $sub->select('id')->from('agencies')->whereIn('country_id', $countryIds);
        });
        \App\Support\FeatureCalls::register('agency.clear_cache', 'agencies', fn ($agencyId) => clearAgencyCache($agencyId));
        // bind, not bindIf: wins over the base's Null whatever the boot order
        $this->app->bind(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class, \Modules\AgencyApp\Services\EloquentAgencyMembership::class);
        // the ladder of levels the salary engine and the reports read (the agencies split, cards 3-4): the Targets feature answers it; without
        // it there is no ladder and no salary (D2) - bindIf, whichever provider registers first
        $this->app->bindIf(\Modules\AgencyApp\Contracts\TargetLadder::class, \Modules\AgencyApp\Services\Earnings\NullTargetLadder::class, true);
        // Mariam 11-18: the null ladder while the Targets feature is open means its provider never bound the ladder - no level, no salary,
        // and nothing else says so: one warning a process
        $this->app->afterResolving(\Modules\AgencyApp\Contracts\TargetLadder::class, static function ($ladder) {
            static $warned = false;
            if (! $warned && $ladder instanceof \Modules\AgencyApp\Services\Earnings\NullTargetLadder && \App\Support\FeatureSwitch::isOn('targets')) {
                $warned = true;
                \Illuminate\Support\Facades\Log::warning('agencies: the Targets feature is open but the target ladder is the null one (no level, no salary): the Targets provider did not bind the ladder');
            }
        });
        $this->app->register(RouteServiceProvider::class);
    }

    /**
     * Register config.
     *
     * @return void
     */
    protected function registerConfig()
    {
        $this->publishes([
            module_path($this->moduleName, 'Config/config.php') => config_path($this->moduleNameLower . '.php'),
        ], 'config');
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'Config/config.php'), $this->moduleNameLower
        );
    }

    /**
     * Register views.
     *
     * @return void
     */
    public function registerViews()
    {
        $viewPath = resource_path('views/modules/' . $this->moduleNameLower);

        $sourcePath = module_path($this->moduleName, 'Resources/views');

        $this->publishes([
            $sourcePath => $viewPath
        ], ['views', $this->moduleNameLower . '-module-views']);

        $this->loadViewsFrom(array_merge($this->getPublishableViewPaths(), [$sourcePath]), $this->moduleNameLower);
    }

    /**
     * Register translations.
     *
     * @return void
     */
    public function registerTranslations()
    {
        $langPath = resource_path('lang/modules/' . $this->moduleNameLower);

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, $this->moduleNameLower);
        } else {
            $this->loadTranslationsFrom(module_path($this->moduleName, 'Resources/lang'), $this->moduleNameLower);
        }
        // the words of the screens this feature owns (the one-file-per-language JSON form of the panel's texts)
        $this->loadJsonTranslationsFrom(module_path($this->moduleName, 'Resources/lang'));
    }

    /**
     * Get the services provided by the provider.
     *
     * @return array
     */
    public function provides()
    {
        return [];
    }

    private function getPublishableViewPaths(): array
    {
        $paths = [];
        foreach (\Config::get('view.paths') as $path) {
            if (is_dir($path . '/modules/' . $this->moduleNameLower)) {
                $paths[] = $path . '/modules/' . $this->moduleNameLower;
            }
        }
        return $paths;
    }

    /** what the base needs to know about this feature by name (its switch, its routes, its card): told to the base, not held by it */
    public static function registerFeatureRegistrations(): void
    {
        \App\Support\FeatureRegistrations::settingSwitch('agencies', 'host_agency', ['label' => 'Agencies Feature', 'icon' => 'fa-building', 'default' => false, 'image' => 'images/app_features/host_agency.svg']);
        \App\Support\FeatureRegistrations::appSetting('agencies', 'host_agency');
        // the flag the app reads in the version check
        \App\Support\VersionPayload::register('host_agency_status', 'agencies', fn (): bool => (bool) (\App\Services\SettingsService::getSettingValue('host_agency') ?? false));
        \App\Support\FeatureRegistrations::writeGate('agencies', 'host-agencies-report', ['Host Agencies', ['create', 'delete', 'edit'], ['admin']]);
        \App\Support\FeatureRegistrations::writeGate('agencies', 'host', ['Agencies', ['create'], ['country', 'region']]);
        \App\Support\FeatureRegistrations::writeGate('agencies', 'milestone', ['Milestone', ['create', 'delete', 'edit'], ['admin']]);
        \App\Support\FeatureRegistrations::writeGate('agencies', 'request-agencies', ['Agency Settings', ['create', 'delete', 'edit'], ['admin']]);
        \App\Support\FeatureRegistrations::writeGate('agencies', 'request-agency-history', ['Agency Settings', ['create', 'delete', 'edit'], ['admin']]);
        \App\Support\FeatureRegistrations::settingDefault('agencies', 'remaining_diamonds_action', '1');
        // the global earnings-transfer switch (stored under its old name: rows exist in every database); the agency settings page flips it
        \App\Support\FeatureRegistrations::settingDefault('agencies', 'transfer_salary', '1');
        // the agency badges list: the app downloads it when this says so; a client with no copy of it is told to fetch it, but only when signed in (the catalogue endpoint needs the login)
        \App\Support\VersionPayload::register('badges_agency', 'agencies', fn (array $ctx = []): bool => app(\App\Http\Controllers\VersionController::class)->isMissingOrUpdated('badges_agency_update_at', @$ctx['request']->badges_agency_time, (bool) ($ctx['signed_in'] ?? false)));
        \App\Support\VersionPayload::register('cache_update.host_agency', 'agencies', fn (): bool => (bool) (\App\Services\SettingsService::getSettingValue('host_agency') ?? true));
    }
}
