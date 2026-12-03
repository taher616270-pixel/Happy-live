<?php

namespace Modules\Levels\Providers;

use App\Admin\Support\PanelSlots;
use App\Admin\Support\HandleActionRegistry;
use Modules\Levels\Contracts\UserLevelReader;
use Modules\Levels\Entities\ChangeLevelHistory;
use App\Models\User;
use Modules\Levels\Contracts\LevelTierCatalog;
use App\Support\UserExtensions;
use Illuminate\Support\ServiceProvider;
use Modules\Levels\Entities\LevelTier;
use Modules\Levels\Observers\LevelTierObserver;
use Modules\Levels\Services\EloquentLevelTierCatalog;
use Modules\Levels\Services\EloquentUserLevelReader;

/**
 * User levels as a feature. A feature that requires it reads a level through Modules\Levels\Contracts\UserLevelReader (bound here to the real one)
 * and through FeatureCalls "levels.card"; the ladders' catalogue (Modules\Levels\Contracts\LevelTierCatalog) is this feature's own, bound here. The users.* level columns stay in the base (it reads them).
 */
class LevelsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(LevelTierCatalog::class, EloquentLevelTierCatalog::class);
        $this->app->singleton(UserLevelReader::class, EloquentUserLevelReader::class);
        // the level screens say user.levels_viewed when a user opens them: the stale ladder is corrected right there, never in bulk
        \Illuminate\Support\Facades\Event::listen('user.levels_viewed', fn (\App\Models\User $user) => $this->app->make(\Modules\Levels\Services\LevelUp::class)->recalculateOnView($user));

        // jobs queued or failed before the classes moved into the module carry the old names in their payload; they must still run
        // and still be replayed by queue:retry
        foreach ([
            'Modules\Public\Jobs\RewardWinnerLevel' => \Modules\Levels\Jobs\RewardWinnerLevel::class,
            'Modules\Public\Jobs\RewardWinnerLevelInterval' => \Modules\Levels\Jobs\RewardWinnerLevelInterval::class,
        ] as $old => $new) {
            if (! class_exists($old, false)) {
                class_alias($new, $old);
            }
        }
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(module_path('Levels', 'Resources/lang'), 'levels');
        if (! \App\Support\Uploads\UploadScopes::has('levels_badges')) {
            \App\Support\Uploads\UploadScopes::register(new \App\Support\Uploads\UploadScope('levels_badges', 2097152, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], 'levels'));
        }
        // the reward screen of the level intervals: its coins are logged under the reason `level_interval`, its rewards are paid by the engine (Rewards::give)
        $this->callAfterResolving(\App\Rewards\RewardSurfaces::class, fn (\App\Rewards\RewardSurfaces $s) => $s->register(\Modules\Levels\Services\LevelRewardGrant::SURFACE, owner: 'levels', coinReason: 'level_interval'));
        // the queues this feature's workers serve (/queue-control may restart them)
        \App\Admin\Support\PanelSlots::register('queue.name', 'level_rewards', 'levels', ['name' => 'level_rewards']);
        // the level reward form is a reward screen: the badge picker is offered to the screens that say so (key = the screen's permission_name)
        \App\Admin\Support\PanelSlots::register('reward.screen', 'reward-level-interval', 'levels', []);
        // the experience percentages the charge level screen reads (config('exp_percentages'))
        \Modules\Levels\Support\ExpPercentages::warm();
        $this->app->booted(fn () => \App\Support\ModelExtensions::apply('level_reward', \Modules\Levels\Entities\RewardLevelInterval::class));
        // the one door for exp: levels.award_exp(userId, "wealth"|"charm", source, amount, key) -> exp given; nobody asked, nothing earned when this feature is not installed
        \App\Support\FeatureCalls::register('levels.award_exp', 'levels', fn (int $userId, string $ladder, string $source, int $amount, string $key): int => app(\Modules\Levels\Services\ExpAwarder::class)->award($userId, $ladder, $source, $amount, $key));
        // the columns and relations of the platform admin's users list that this feature's cells and buttons read
        \App\Admin\Support\PanelSlots::register('users.scope', 'users_list_levels', 'levels', [
            'apply' => function (object $model): void {
                $model->addSelect(['sender_level', 'received_level'])->with(['senderLevel', 'receiverLevel']);
            },
            'screens' => ['users', 'portal-users'],
        ]);
        self::registerUserInfoSections();
        \Modules\Levels\Support\ExpSourceCatalog::register('levels.admin_wealth', 'levels', 'Admin grant (wealth)', 'wealth');
        \Modules\Levels\Support\ExpSourceCatalog::register('levels.admin_charm', 'levels', 'Admin grant (attraction)', 'charm');
        // the games open for a user who reached this wealth level (the number is the games' own setting `games_min_level`, 0 = the condition is off); nothing happens while the games are not installed
        if (class_exists(\Modules\Games\Support\UnlockConditions::class)) {
            \Modules\Games\Support\UnlockConditions::register('level', 'levels', [
                'label' => 'Reached a wealth level',
                'hint' => 'A user whose wealth level reaches the number below sees the games.',
                'check' => fn (int $userId, ?int $threshold): bool => $threshold > 0
                    && (int) \Illuminate\Support\Facades\DB::table('users')->where('id', $userId)->value('sender_level') >= $threshold,
                'threshold' => ['config' => 'games_min_level', 'default' => 10, 'label' => 'Minimum wealth level', 'hint' => '0 = the condition is closed', 'min' => 0],
            ]);
        }
        \Modules\Levels\Support\UserResourceParts::register();
        \Modules\Levels\Admin\Support\ProfileLevelRows::register();
        \Modules\Levels\Admin\Support\CardLevelImages::register();
        // the sender / received levels of the shared user form
        \App\Admin\Support\PanelSlots::register(\App\Admin\Support\UserFormFields::PLACE, 'levels', 'levels', ['apply' => [\Modules\Levels\Admin\Support\LevelFormFields::class, 'apply'], 'screens' => ['shared-users'], 'order' => 16]);
        self::registerFeatureRegistrations();
        $this->loadMigrationsFrom(module_path('Levels', 'Database/Migrations'));
        $this->loadViewsFrom(module_path('Levels', 'Resources/views'), 'levels');
        $this->loadJsonTranslationsFrom(module_path('Levels', 'Resources/lang'));
        // the level tab of the country / region portals' user profile (a link to the grant page)
        \App\Admin\Support\ProfileTabs::register('level', 'levels', 'level', fn (User $u, \Illuminate\Http\Request $r) => view('levels::partials.portal_profile_level_tab', \App\Admin\Support\ProfileTabs::portalData($u, $r)), 'levels.add-exp', 30, [\App\Admin\Support\ProfileTabs::SURFACE_PORTAL_MANAGER]);

        if (! $this->app->routesAreCached()) {
            \Illuminate\Support\Facades\Route::prefix('api')
                ->middleware('api')
                ->group(module_path('Levels', 'Routes/api.php'));
        }

        if (! $this->app->routesAreCached()) {
            \Illuminate\Support\Facades\Route::middleware('web')->group(module_path('Levels', 'Routes/web.php'));
        }

        // the level card of a user (the figures to his next levels, the two images, how far he is): whoever asks asks FeatureCalls "levels.card" with its own default
        \App\Support\FeatureCalls::register('levels.card', 'levels', fn (string $kind, $user = null) => match ($kind) {
            'center' => \Modules\Levels\Support\LevelCenter::center($user),
            'cached' => \Modules\Levels\Support\LevelCenter::cached($user),
            'v2' => \Modules\Levels\Support\LevelCenter::v2($user),
            'search' => \Modules\Levels\Support\LevelCenter::search($user),
            'byId' => \Modules\Levels\Support\LevelCenter::byId($user),
            'per' => \Modules\Levels\Support\LevelCenter::per($user),
            'ladders' => \Modules\Levels\Support\LevelCenter::laddersByType(),
            'levelForExp' => \Modules\Levels\Support\LevelCenter::levelForExp(...$user),
            'mini' => \Modules\Levels\Support\LevelCenter::mini($user),
            'miniV2' => \Modules\Levels\Support\LevelCenter::miniV2($user),
        });
        // what the base asks of the ladders by key (its screens spell no ladder): every ladder by type, and the level card of the user's data
        \App\Support\UserPayload::register('level_ladders', 'levels', fn () => \Modules\Levels\Support\LevelCenter::laddersByType());
        // a list of users drawn with their level badges asks for the two ladders' steps by this key (UserPayload::preload), so the badges load once for the list
        \App\Support\UserPayload::register('level_badges', 'levels', fn (): array => [], fn ($q) => $q->with(['receiverLevel:id,img,level', 'senderLevel:id,img,level']));
        // the badge of one step of a ladder ('' when the ladder or the step is not there): the cards of other features ask by (type, level)
        // what Common::getLevel always answered (the level of a ladder by user id, its badge when $isImage): whoever asks keeps its own answer for "no levels"
        \App\Support\FeatureCalls::register('levels.legacy_level', 'levels', fn ($user = null, $type = null, bool $isImage = false) => $this->app->make(UserLevelReader::class)->legacyLevel($user, $type, $isImage));
        \App\Support\FeatureCalls::register('levels.tier_image', 'levels', fn (int $type, int $level): string => (string) ($this->app->make(LevelTierCatalog::class)->find($type, $level)?->img ?? ''));
        // the level badges of the people on a list: [sender ladder rows, receiver ladder rows] (the lists other features show)
        \App\Support\FeatureCalls::register('levels.list_badges', 'levels', fn ($people) => $this->app->make(\Modules\Levels\Services\ListLevelBadges::class)->getLevelsSenderAndReceiver($people));

        LevelTier::observe(LevelTierObserver::class);

        // the two medal kinds of this feature (a server without the medals feature answers nothing and loses nothing) and the progress they get
        \Modules\Levels\Services\LevelMedals::register();
        \Illuminate\Support\Facades\Event::listen(\Modules\Levels\Events\UserLevelChanged::class, [\Modules\Levels\Services\LevelMedals::class, 'onLevelChanged']);

        \Illuminate\Support\Facades\Event::listen('level_tiers.changed', fn () => LevelTier::flushLevelCaches());
        // an award of exp moved a user up a level (levels.award_exp says it, once, after the award committed); the level-up message is this feature's
        \Illuminate\Support\Facades\Event::listen('users.level_up', fn (int $userId, string $side) => dispatch(new \Modules\Levels\Jobs\SendLevelUpMessage($userId, $side))->onQueue('notification'));

        if ($this->app->runningInConsole()) {
            $this->commands([
                \Modules\Levels\Console\RecalculateStuckLevels::class,
                \Modules\Levels\Console\RecalculateStuckUserLevels::class,
                \Modules\Levels\Console\SeedRecommendedLadders::class,
                \Modules\Levels\Console\FeedLevelMedals::class,
            ]);
        }

        // every model save that moves a stored level says so (the raw-update writers raise it themselves: FeatureCalls 'levels.level_changed')
        \App\Models\User::updated(function (\App\Models\User $user): void {
            foreach (\Modules\Levels\Events\UserLevelChanged::COLUMNS as $column => $kind) {
                if ($user->wasChanged($column)) {
                    \Modules\Levels\Events\UserLevelChanged::dispatchAfterCommit((int) $user->getKey(), $kind, (int) $user->getOriginal($column), (int) $user->getAttribute($column));
                }
            }
        });
        \App\Support\FeatureCalls::register('levels.level_changed', 'levels', fn (int $userId, string $kind, int $oldLevel, int $newLevel) => \Modules\Levels\Events\UserLevelChanged::dispatchAfterCommit($userId, $kind, $oldLevel, $newLevel));

        // the identity of a user that travels in the stream token: his level numbers (`lv`); a change of the NUMBER (not of the exp) tells the screens he is on
        \App\Support\IdentityAttributes::source('levels', new \Modules\Levels\Support\LevelIdentitySource());
        \Illuminate\Support\Facades\Event::listen(\Modules\Levels\Events\UserLevelChanged::class, function (\Modules\Levels\Events\UserLevelChanged $event): void {
            if ($event->kind !== \Modules\Levels\Events\UserLevelChanged::KIND_CHARGE) {
                \App\Support\IdentityAttributes::changed($event->userId);
            }
        });

        self::registerUserExtensions();
        self::registerHandleActions();
    }

    /** How the ladders add to User without User naming them; the names stay exactly as User declared them (callers spell them). */
    public static function registerUserExtensions(): void
    {
        User::resolveRelationUsing('senderLevel', fn (User $u) => $u->belongsTo(LevelTier::class, 'sender_level', 'level')->where('type', 2));
        User::resolveRelationUsing('receiverLevel', fn (User $u) => $u->belongsTo(LevelTier::class, 'received_level', 'level')->where('type', 1));
        \Modules\Levels\Support\UserLevelData::register();

        // UserExtensions::method throws on a second owner of a name, and PHPUnit boots an app per test: our own name stays
        if ((UserExtensions::registered()['methods']['getImageReceiverOrSender'] ?? null) !== 'levels') {
            UserExtensions::method('getImageReceiverOrSender', function (User $u, $name, $type) {
                $amount = $type === 2 ? $u->sender_level + $u->sub_sender_level : $u->received_level + $u->sub_receiver_level;

                return LevelTier::collectionBuilder()->where('type', $type)->where('level', $amount)->orderByDesc('exp')->first();
            }, 'levels');
        }
    }

    /** what the panel's shared executors may run for the level screens (was in the VIP provider's registration, values unchanged) */
    public static function registerHandleActions(): void
    {
        HandleActionRegistry::register('levels', [
            'actions' => [],
            'deletePermissions' => [
                ChangeLevelHistory::class => 'level-user-history',
                \Modules\Levels\Entities\LevelInterval::class => 'level-interval',
                \Modules\Levels\Entities\RewardLevelInterval::class => 'reward-level-interval',
                \Modules\Levels\Entities\WinnerLevelInterval::class => 'level-rewards-history',
                LevelTier::class => [
                    'level' => ['type' => ['in' => [1, 2, 5]]],     // VipController: grid() tabs 2/1/5 (the charge tab is the level list's: no screen of its own)
                ],
            ],
        ]);
    }

    /** what the base needs to know about this feature by name: told to the base, not held by it */
    public static function registerFeatureRegistrations(): void
    {
        \App\Support\FeatureRegistrations::writeGate('levels', 'level-user-history', ['Level', ['create', 'delete', 'edit'], ['admin']]);
    }

    /** What the user screens load of this feature (the base names none of these relations). */
    public static function registerUserInfoSections(): void
    {
        \App\Support\UserInfoSections::relations('user_data', 'levels', ['receiverLevel:id,img,level,exp', 'senderLevel:id,img,level']);
        \App\Support\UserInfoSections::relations('my_data', 'levels', ['receiverLevel:id,img,level,exp', 'senderLevel:id,img,level']);
        \App\Support\UserInfoSections::relations('users_details', 'levels', ['receiverLevel:id,img,level', 'senderLevel:id,img,level']);
        \App\Support\UserInfoSections::relations('profile_data', 'levels', ['receiverLevel', 'senderLevel']);
        \App\Support\UserInfoSections::relations('users_search', 'levels', ['receiverLevel:level,type,img', 'senderLevel:level,type,img']);
    }
}
