<?php

namespace Modules\Mall\Providers;

use Modules\Mall\Admin\Actions\WareDedicateAction;
use App\Admin\Support\HandleActionRegistry;
use Modules\Mall\Support\UserPackHelper;
use App\Models\User;
use Modules\Mall\Services\Packs\PackAccessService;
use App\Support\UserExtensions;
use App\Support\UserInfoSections;
use App\Support\UserPayload;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Event;
use Modules\Mall\Enums\WareType;
use App\Helpers\Common;
use Illuminate\Support\ServiceProvider;
use Modules\Mall\Models\Pack;
use Modules\Mall\Models\Ware;

/** The store and the bag: what is on sale, what a user owns and wears. The panel's shared executors it uses are declared here, not in the base policy. */
class MallServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        require_once dirname(__DIR__) . '/legacy_names.php';
        if ($this->app->runningInConsole()) {
            $this->commands([\Modules\Mall\Console\WearReconcile::class, \Modules\Mall\Console\DeleteExpiredPacks::class]);
        }
        $this->app->bind(\Modules\Mall\Contracts\BagItems::class, \Modules\Mall\Services\EloquentBagItems::class);
        $this->app->bind(\Modules\Mall\Contracts\WareCatalog::class, \Modules\Mall\Services\EloquentWareCatalog::class);
        $this->app->bind(\Modules\Mall\Support\Packs\PackGrant::class, \Modules\Mall\Services\EloquentPackGrant::class);
        $this->app->bind(\Modules\Mall\Contracts\VipBag::class, \Modules\Mall\Services\EloquentVipBag::class);
        $this->app->bind(\Modules\Mall\Contracts\SeatCards::class, \Modules\Mall\Services\SeatCardShop::class);
        $this->app->bind(\Modules\Mall\Contracts\OwnedWares::class, \Modules\Mall\Services\EloquentOwnedWares::class);
    }

    /** the store's VIP privileges: a product per level (frame, profile frame, bubble, entrance, wabble) and the coloured name (a switch) */
    private static function registerVipPrivileges(): void
    {
        foreach (['4' => 'avatar_frame', '28' => 'profile_frame', '5' => 'chat_bubble', '6' => 'entrance', '12' => 'wabble'] as $kind => $key) {
            \App\Admin\Support\PanelSlots::register('vip.privileges', $kind, 'mall', [
                'mode' => 'item', 'user_switch' => true,
                'name' => "mall::vip.{$key}",
            ]);
        }
        \App\Admin\Support\PanelSlots::register('vip.privileges', '18', 'mall', [
            'mode' => 'switch', 'user_switch' => true,
            'name' => 'mall::vip.colored_name',
            'payload' => 'colored_name', 'card_flag' => 'has_color_name',
        ]);
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(module_path('Mall', 'Resources/lang'), 'mall');
        // the gold-id flag stays out of the users export and the list of an admin who cannot edit it
        \App\Admin\Support\UserGridColumns::hide('is_gold_id', 'mall', ['users']);
        \Modules\Mall\Support\UserResourceParts::register();
        // the reward type this feature owns (the reward screens offer it only while the feature is open)
        \App\Features\RewardTypes::register('ware', 'mall');
        $this->loadViewsFrom(module_path('Mall', 'Resources/views'), 'mall');
        $this->loadMigrationsFrom(module_path('Mall', 'Database/Migrations'));
        \App\Support\Media\MediaAuditTargets::register('wares', 'img2', 'image_type', \App\Services\Media\MediaTypeResolver::CONTEXT_GENERIC, app(\Modules\Mall\Contracts\WareCatalog::class)->modelClass(), 'mall');
        // the user's privacy-pack switches and the intro list (U3: they were routes of the base's routes/api.php)
        \Illuminate\Support\Facades\Route::prefix('api')->middleware('api')->group(module_path('Mall', 'Routes/api.php'));
        // #715: the store's tabs in the owner's order, and which kinds are open (the bag builds its tabs from it too)
        \App\Support\VersionPayload::register('mall_types', 'mall', fn (): array => \Modules\Mall\Services\StoreTypes::forApp());
        \App\Support\UserSettingColumns::enable('mall');
        // app-check's cache_update.mall_frames: did the frames change since the app's copy
        \App\Support\UserPayload::extend('app_check_cache', 'mall_frames', fn ($subject, $resource, array $ctx): array => ['mall_frames' => app(\App\Http\Controllers\VersionController::class)->isUpdated('frame_updated_at', @$ctx['request']->frame_time)]);
        // after every provider has booted: the kinds' add-ons have said by then what their products need (StoreKindHooks)
        $this->app->booted(fn () => self::registerHandleActions());
        self::registerUserExtensions();
        self::registerUserInfoSections();
        self::registerFeatureCalls();
        // where the store's exp comes from, for the levels feature's work settings (read only while that feature is installed)
        \App\Admin\Support\PanelSlots::register('levels.exp_sources', 'mall.purchase', 'mall', ['name' => 'mall::exp.purchase', 'ladder' => 'wealth', 'multiplier' => 1.0, 'fixed_amount' => null]);
        // the privileges a VIP level can carry that this feature owns (read only while VIP is installed; nothing here names VIP)
        // after every provider has booted: the names are translated, and the translator holds the JSON it loaded first (the other features' folders are added by the app provider's boot)
        // after every provider has booted: the names are translated, and the translator holds the JSON it loaded first (the other features' folders are added by the app provider's boot)
        $this->app->booted(fn () => self::registerVipPrivileges());
        self::registerRewardSurfaces();
        self::registerPackageRewardKinds();

        $this->app->booted(fn () => \App\Support\ModelExtensions::apply('package_reward', \Modules\Mall\Models\PackageReward::class));
        $this->mergeConfigFrom(module_path('Mall', 'Config/wear.php'), 'wear');
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, fn (\Illuminate\Console\Scheduling\Schedule $schedule) => self::registerSchedule($schedule));
        \Illuminate\Support\Facades\Event::listen(\App\Events\Users\UserDeleting::class, \Modules\Mall\Listeners\DeleteUserPacks::class);
        Ware::observe(\Modules\Mall\Observers\WareObserver::class);
        // a worn frame shows next to the name: the pack's writes tell the identity push, and the look is one of the identity attributes
        Pack::observe(\Modules\Mall\Observers\PackObserver::class);
        foreach (\Modules\Mall\Services\IdentityLookSource::KEYS as $identityKey) {
            \App\Support\IdentityAttributes::source('mall', new \Modules\Mall\Services\IdentityLookSource($identityKey));
        }
        // the rows that point at a product store its OLD class name (rewardable_type, role rewards and milestones): the map resolves it
        \Illuminate\Database\Eloquent\Relations\Relation::morphMap([\Modules\Mall\Contracts\WareCatalog::REWARDABLE_TYPE => Ware::class], true);
        self::registerUserRelations();
        self::registerUserPreloads();
        self::registerUserScopes();
        self::registerWornLookParts();
        self::registerUserPayload();
        // the shipping agency page loads its admins' users: the store adds their packs
        \App\Support\UserInfoSections::relations('shipping_agency_admins', 'mall', ['packs']);
        // the product and the event-prize product are two kinds of the one reward registry (the base): each is a different pack writer. The older
        // RewardGrant port keeps both only for the askers that have not moved (Levels, CP couple prizes: P3), see registerRewardSurfaces()
        $this->callAfterResolving(\App\Rewards\RewardKinds::class, function (\App\Rewards\RewardKinds $kinds) {
            $kinds->register(new \Modules\Mall\Services\WareKind());
            $kinds->register(new \Modules\Mall\Services\EventWareKind());
        });
        $this->callAfterResolving(\App\Services\Rewards\RewardGrant::class, fn (\App\Services\Rewards\RewardGrant $grants) => $grants->register(new \Modules\Mall\Services\EventWareRewardGrant()));
        self::registerBagReads();
        self::registerBagFeatureCalls();
        self::registerWareHooks();
        self::registerBagRewardSurfaces();
        self::registerBagHandleActions();
        // the other features register their reward screens in their own boot, which may run after this one
        $this->app->booted(fn () => self::registerBagHandleActions());
        self::registerProfileTabs();
        self::registerPortalProfileTabData();
    }

    /** The store's side of the super package: a ware is one of the reward types its screen offers, and a reward row reaches its ware through this relation. */
    public static function registerPackageRewardKinds(): void
    {
        \App\Admin\Support\RewardKinds::register(new \Modules\Mall\Services\WareRewardKind());

        \Modules\Mall\Models\PackageReward::resolveRelationUsing('ware', fn ($m) => app(\Modules\Mall\Contracts\WareCatalog::class)->hasOne($m, 'id', 'target'));
    }

    /** The store's side of the level rewards: it grants a ware, counts what is new in the mall and the bag, offers the ware picker and owns the ware relation of a reward row. */
    public static function registerRewardSurfaces(): void
    {
        app()->make(\App\Services\Rewards\RewardGrant::class)->register(new \Modules\Mall\Services\WareRewardGrant());

        $counters = app()->make(\App\Support\Counters\UnreadCounters::class);
        $counters->register('mall', fn (User $user, $since): int => app(\Modules\Mall\Contracts\WareCatalog::class)->createdOnSaleSince($since));

        app()->make(\App\Support\Rewards\RewardPickers::class)->register('ware', 'wares', app(\Modules\Mall\Contracts\WareCatalog::class)->picker(\Modules\Mall\Contracts\WareCatalog::PICK_ALL), 'target1');

        \App\Support\ModelExtensions::relation('level_reward', 'ware', fn ($m) => app(\Modules\Mall\Contracts\WareCatalog::class)->hasOne($m, 'id', 'target'));
    }

    /** What the base asks of the store through FeatureCalls (UserService / MiscHelperService / UserObserver used to read these tables themselves). */
    public static function registerFeatureCalls(): void
    {
        // one column (img1, img2...) of the ware `$id` when it is of type `$type`
        \App\Support\UserPayload::register('ware_field', 'mall', function ($id, $resource, array $ctx) {
            ['type' => $type, 'field' => $field] = $ctx;
            $ware = app(\Modules\Mall\Contracts\WareCatalog::class)->findOfType($id, (int) $type);

            return $ware ? $ware->{$field} : null;
        });

        // id => translated name of the given ware types (the panel's pickers)
        \App\Support\UserPayload::register('ware_type_options', 'mall', fn ($subject, $resource, array $ctx) => \Modules\Mall\Enums\WareType::options($ctx['ids']));

        // the ware a VIP level carries for one behaviour type (cached by the caller)
        \App\Support\UserPayload::register('membership_ware', 'mall', fn ($level, $resource, array $ctx) => app(\Modules\Mall\Contracts\WareCatalog::class)->vipItem((int) $level, $ctx['type']));
    }

    /** What UserService loads of the store for the user screens (the base used to name these relations itself). */
    public static function registerUserInfoSections(): void
    {
        UserInfoSections::relations('profile_v2', 'mall', ['packs', 'eligiblePacks.ware']);
        UserInfoSections::relations('relations_list', 'mall', ['followPacks', 'packs']);
    }

    public static function registerUserExtensions(): void
    {
        UserExtensions::method('getProfileFrameWare', fn (User $u): mixed => UserPackHelper::getProfileFrameWare($u), 'mall');
        \Modules\Mall\Support\UserProfileFrame::register();
    }

    public static function registerHandleActions(): void
    {
        // the Ware entry is one: the store's own rules, and what each installed kind's add-on says its products need (StoreKindHooks 'deletePermission')
        $ware = [
            'wares' => ['get_type' => ['not_in' => [1]]],
            'wares-vips' => ['get_type' => ['in' => [1]]],
        ];
        foreach (\Modules\Mall\Services\StoreKindHooks::all('deletePermission') as $rules) {
            $ware += $rules;
        }

        HandleActionRegistry::register('mall', [
            'actions' => [
                WareDedicateAction::class => ['models' => null, 'permissions' => null],
            ],
            'deletePermissions' => [
                app(\Modules\Mall\Contracts\WareCatalog::class)->modelClass() => $ware,
            ],
        ]);
    }

    /**
     * #607: what a user wears ends by itself (a pack's clock, a VIP's end) and nothing clears users.dress_N on expiry.
     * Hourly, only the users whose column still points at something that no longer holds; each is fixed through
     * WearService::refresh. It never deletes a pack. The first run on a client is wear:reconcile (dry run) by hand.
     * CLOSED by default (Config/wear.php): the first --apply on a client rewrites real rows, so it is switched on per client
     * (WEAR_RECONCILE_SCHEDULE=true) only after the owner has reviewed the dry-run CSV.
     */
    public static function registerSchedule(\Illuminate\Console\Scheduling\Schedule $schedule): void
    {
        // Ended packs and user VIPs are deleted here, not inside GET my_pack. The reads hide ended rows themselves.
        $schedule->command('packs:delete-expired')
            ->everyFiveMinutes()
            ->withoutOverlapping(10)
            ->appendOutputTo(storage_path('logs/packs-delete-expired.log'))
            ->runInBackground();

        if (config('wear.reconcile_schedule_enabled', false)) {
            $schedule->command('wear:reconcile --only-expired --apply')
                ->hourly()
                ->withoutOverlapping(30)
                ->appendOutputTo(storage_path('logs/wear-reconcile.log'))
                ->runInBackground();
        }
    }


    /** The bag's side of the rewards: the event-prize ware granter and the unread counter of new bag items. */
    public static function registerBagRewardSurfaces(): void
    {
        app()->make(\App\Support\Counters\UnreadCounters::class)->register('mybag', fn (User $user, $since): int => Pack::whereUserId($user->id)->where('created_at', '>', $since)->count());
        app()->make(\App\Support\Counters\UnreadCounters::class)->alias('bag', 'mybag');
    }

    /** The panel's pack executors (delete a pack, edit its days) and the right to delete a pack row. */
    public static function registerBagHandleActions(): void
    {
        // the reward screens that may open the product picker are the ones whose feature registered them (PanelSlots `reward.screen`, key = the
        // screen's permission_name); a screen whose form draws the by-type grid says so with `'ware_picker' => 'by_type'`, any other draws the all-products grid
        $catalogue = app(\Modules\Mall\Contracts\WareCatalog::class);
        $all = [];
        $byType = [];
        foreach (\App\Admin\Support\PanelSlots::all('reward.screen') as $screen => $data) {
            if (($data['ware_picker'] ?? null) === 'by_type') {
                $byType[] = (string) $screen;
            } else {
                $all[] = (string) $screen;
            }
        }
        \App\Admin\Support\HandleActionRegistry::register('mall', [
            'selectables' => array_filter([
                $catalogue->picker(\Modules\Mall\Contracts\WareCatalog::PICK_ALL) => $all,
                $catalogue->picker(\Modules\Mall\Contracts\WareCatalog::PICK_BY_TYPE) => $byType,
            ]),
        ]);

    }

    /** the pack type the Packs tab was asked for (`?type=`), or null when the request carries none or not a whole number (the store reads no other feature's classes) */
    private static function requestedPackType(): ?string
    {
        $value = request()->query('type');

        return is_string($value) && ctype_digit($value) ? $value : null;
    }

    /** The data of the user profile's Packs tab. */
    public static function registerProfileTabs(): void
    {
        // the data of the Packs tab of the user profile, which the base view still draws (UserController::show used to query Pack itself)
        \App\Admin\Support\ProfileTabData::register('packs', 'mall', function (User $user, $request): array {
            $id = $user->id;
            $types = collect(\Modules\Mall\Support\WareTypes::PACK_USER);
            $packBase = Pack::with(['userVip.admin:id,name,avatar', 'admin:id,name,avatar', 'userVip', 'sender', 'ware:id,show_img'])
                ->where('user_id', $id)
                ->whereHas('ware')
                ->whereNull('deleted_at');

            $packs = (clone $packBase)
                ->where('type', self::requestedPackType() ?? 4)
                ->orderByDesc('is_used')
                ->latest()
                ->paginate(10, ['*'], 'pack_page');

            $userPackTypes = (clone $packBase)->pluck('type')->unique()->toArray();
            $types = $types->filter(fn ($_, $key) => in_array($key, $userPackTypes));
            $currentType = self::requestedPackType() ?? $types->keys()->first();

            return compact('packs', 'types', 'currentType');
        });

    }

    /** The data of the Packs tab of the country / region / BD portals' user profile. */
    public static function registerPortalProfileTabData(): void
    {
        // the Packs tab of the country / region / BD portals' user profile (the body is this feature's own view; the data is the loader below)
        \App\Admin\Support\ProfileTabs::register('packs', 'mall', 'packs', fn (User $u, $request) => view('mall::partials.profile_packs_tab', \App\Admin\Support\ProfileTabs::portalData($u, $request) + \App\Admin\Support\ProfileTabData::load('portal.packs', $u, $request)), null, 10, [\App\Admin\Support\ProfileTabs::SURFACE_PORTAL]);

        \App\Admin\Support\ProfileTabData::register('portal.packs', 'mall', function (User $user, $request): array {
            $id = $user->id;
            $type = self::requestedPackType() ?? 4;

            $packs = Pack::where('user_id', $id)->where('type', $type)->with('admin', 'userVip')->whereHas('ware')->with(['ware' => function ($q) {
                $q->select('id', 'show_img');
            }])->orderByDesc('is_used')->paginate(10, ['*'], 'pack_page');

            $typeMap = \Modules\Mall\Support\WareTypes::PACK_USER;

            $types = collect($typeMap);
            $userPackTypes = Pack::where('user_id', $id)->pluck('type')->unique()->toArray();
            $currentType = self::requestedPackType() ?? $types->keys()->first();
            if ($userPackTypes) {
                $types = collect($typeMap)->filter(function ($name, $key) use ($userPackTypes) {
                    return in_array($key, $userPackTypes);
                });
            }

            return compact('packs', 'types', 'currentType');
        });
    }

    /**
     * What a product's edit or delete does to the packs granted from it. Every grantor stamps packs.type from the ware's type at the
     * moment of the grant, and `type` is an editable admin field: so an edit keeps the packs in step (otherwise a later delete, scoped
     * to the current type, would miss the packs it granted), and a delete takes the packs with it. Registered by the bag, not by the
     * Ware model: a server without the bag has no packs to keep in step.
     */
    public static function registerWareHooks(): void
    {
        Ware::updated(function ($ware) {
            if ($ware->wasChanged('type')) {
                Pack::where('target_id', $ware->id)
                    ->where('type', $ware->getOriginal('type'))
                    ->update(['type' => $ware->type]);
            }
        });

        // a product a feature still gives as a prize cannot be deleted: asked of every feature that registered in WareUsage, at the one place every
        // row delete passes through (the panel's destroy routes are refused earlier, by WareInUseDeleteGuard, before any file is touched)
        Ware::deleting(function ($ware) {
            if ($message = \Modules\Mall\Support\WareUsage::blockingMessage([$ware->id])) {
                throw new \Modules\Mall\Exceptions\WareInUseException($message);
            }
        });
        \App\Support\Routing\ResourceDeleteGuards::register(\App\Admin\Controllers\MainController::class, \Modules\Mall\Http\Middleware\WareInUseDeleteGuard::class);
        // the same question for a feature that wants the answer without deleting: plain ids in, rows of [ware_id, feature, reward, url] out
        \App\Support\FeatureCalls::register('mall.ware_used_by', 'mall', fn (array $wareIds): array => \Modules\Mall\Support\WareUsage::usedBy($wareIds));

        // 'deleted' (not 'deleting'): a delete that a 'deleting' listener refuses must never reach here: the WareUsage guard above (a product a
        // feature still gives as a prize). WareObserver has no deleting(), the guards of other features are theirs. `type` is scoped to this ware's own type, not just target_id:
        // packs.target_id is shared across kinds of granted item (a gift pack numbered 1400 must survive deleting ware 1400).
        Ware::deleted(function ($ware) {
            $packs = Pack::where('target_id', $ware->id)->where('type', $ware->type);
            \Modules\Mall\Support\IdentityLook::around($packs, fn () => $packs->delete());

            // the pictures go with the row, read from the row (a panel delete names no kind), and only once the transaction the delete is in
            // has committed: a delete that rolls back leaves the product with its pictures
            if ($files = \Modules\Mall\Support\WarePictures::of($ware)) {
                \App\Support\AfterCommit::guarded(
                    fn () => \Modules\Mall\Support\WarePictures::wipe($files),
                    'mall.ware_pictures_not_wiped',
                    ['ware_id' => $ware->id, 'files' => $files],
                );
            }
        });
    }

    /** What the base asks of the bag through FeatureCalls: does the user hold (and wear) a pack, and the live packs of one type. */
    public static function registerBagFeatureCalls(): void
    {

        // the packs that ended are deleted (the VIP purchase asks before it writes a new pack)
        \App\Support\FeatureCalls::register('mall.delete_expired_packs', 'mall', fn () => app(\Modules\Mall\Repositories\PackRepository::class)->deleteExpirePack());

        // does the user hold (and wear) a pack of this type; a behaviour privilege is asked of the one gate (#735)
        \App\Support\FeatureCalls::register('mall.has_in_pack', 'mall', fn ($userId, $type, $useStatus = false): bool => (bool) PackAccessService::hasInPack($userId, $type, $useStatus));
        // the relations a list of users loads for their worn items (shape: packs | card | worn_ware | packs_ware | eligible), asked by key from the screens that list people
        \App\Support\UserPayload::register('bag_eager', 'mall', fn (string $path, $resource, array $ctx): array => app(\Modules\Mall\Contracts\BagItems::class)->eager($path, (string) $ctx['shape']));

        // the VIP icon the user wears ('' when none): the live team PK's friends list shows it
        // the picture of the ware a user wears in a slot ('' when he wears none): the cards of other features ask it with their own default
        \App\Support\FeatureCalls::register('mall.user_dress', 'mall', fn ($userId, $dress, $type, $item = 'img1', bool $isUsed = false) => \Modules\Mall\Services\Packs\PackAccessService::getUserDress($userId, $dress, $type, $item, $isUsed));
        // the admin positions' reward screens ask for the catalogue by name and with plain values only (ids in, ids/arrays/bool/string out):
        // wares.exists(id): bool, wares.picker(kind): string (the picker class), wares.find(id): array|null (the row's attributes), wares.grant(...): bool.
        // The model class itself is a FeatureModels key ('ware', 'package_reward'), so a relation over it is written by the asker without naming the bag.
        \App\Support\FeatureCalls::registerObject('wares', 'mall', fn () => app(\Modules\Mall\Contracts\WareCatalog::class), ['exists', 'picker']);
        \App\Support\FeatureCalls::register('wares.find', 'mall', fn (int $id): ?array => ($ware = app(\Modules\Mall\Contracts\WareCatalog::class)->find($id)) instanceof \Illuminate\Database\Eloquent\Model ? $ware->toArray() : null);
        \App\Support\FeatureCalls::register('wares.grant', 'mall', function (int $userId, int $wareId, $expire, ?int $senderId, string $receiveType): bool {
            $user = \App\Models\User::find($userId);
            $ware = app(\Modules\Mall\Contracts\WareCatalog::class)->find($wareId);

            return $user && $ware && (bool) app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, $expire, $senderId, $receiveType);
        });
        // a prize that is a product (RankingReward asks it): the user, the product, the days and the source in; given or not out. The same grant as wares.grant, nothing of its own.
        \App\Support\FeatureCalls::register('mall.grant_ware', 'mall', fn (\App\Models\User $user, int $wareId, $expireDays, string $source): bool => (bool) \App\Support\FeatureCalls::call('wares.grant', false, (int) $user->id, $wareId, $expireDays, null, $source));
        \App\Support\FeatureModels::register('ware', \Modules\Mall\Models\Ware::class);
        \App\Support\FeatureModels::register('package_reward', \Modules\Mall\Models\PackageReward::class);

        // VIP: what its level items need of the bag (plain ids/users in, plain values out; wearable() is not asked by the VIP)
        \App\Support\FeatureCalls::registerObject('vip_bag', 'mall', fn () => app(\Modules\Mall\Contracts\VipBag::class), [
            'stage', 'give', 'putOnAll', 'takeOffAll', 'takeOffOthers', 'discardAll', 'discardOf', 'lockItems',
            'moveItems', 'sweepExpired', 'switchPrivilege', 'worn', 'vipIcon', 'coloredName',
        ]);
        // VIP: the level's products. The VIP reads the model through FeatureModels 'ware', so model/hasMany/hasOne and the query helpers are not registered.
        \App\Support\FeatureCalls::registerObject('vip_wares', 'mall', fn () => app(\Modules\Mall\Contracts\WareCatalog::class), [
            'vipItem', 'vipImages', 'vipGift', 'vipItemsOf', 'vipItemCount',
            'unlinkedStoreItem', 'unlinkedStoreItems', 'deactivateVipItems',
        ]);
        \App\Support\FeatureCalls::register('vip_wares.type_label', 'mall', fn ($type, $fallback = null): string => WareType::labelFor($type, $fallback));
        \App\Support\FeatureCalls::register('vip_wares.type_options', 'mall', fn (array $only): array => \Modules\Mall\Services\StoreTypes::options($only));
        \App\Support\FeatureCalls::register('vip_wares.has_color_in_pack', 'mall', fn ($userId, int $type, bool $useStatus): string => (string) PackAccessService::hasColorInPack($userId, $type, $useStatus));
        \App\Support\FeatureCalls::register('vip_wares.resource', 'mall', fn (object $ware): array => (new \Modules\Mall\Http\Resources\WareResource($ware))->resolve());

        \App\Support\FeatureCalls::register('mall.vip_icon', 'mall', fn (\App\Models\User $user): string => \Modules\Mall\Support\UserPackHelper::getVipIcon($user));
        \App\Support\FeatureCalls::register('mall.vip_icon_media', 'mall', fn (\App\Models\User $user): array => \Modules\Mall\Support\UserPackHelper::getVipIconMedia($user));
        \App\Support\FeatureCalls::register('mall.vip_icons_media', 'mall', fn (array $userIds): array => \Modules\Mall\Support\UserPackHelper::getVipIconMediaMany($userIds));
        \App\Support\FeatureCalls::register('mall.vip_icon_catalog', 'mall', fn (): array => \Modules\Mall\Support\UserPackHelper::vipIconCatalog());

        // the user's live packs of one type, as a query the caller keeps chaining (->where('is_used', 1)->exists())
        \App\Support\UserPayload::register('pack_query', 'mall', fn ($userId, $resource, array $ctx) => Pack::query()
            ->where('user_id', $userId)
            ->where('type', $ctx['type'])
            ->where(function ($q) {
                $q->where('expire', 0)->orWhere('expire', '>=', now()->timestamp);
            }));

        // the ids of the users holding a live pack of one type (the subject), worn when ctx is_used = 1
        \App\Support\UserPayload::register('pack_holders', 'mall', fn ($type, $resource, array $ctx): array => Pack::query()
            ->select('user_id')
            ->where('type', $type)
            ->where('is_used', $ctx['is_used'] ?? 1)
            ->where(function ($q) {
                $q->where('expire', 0)->orWhere('expire', '>=', now()->timestamp);
            })
            ->pluck('user_id')
            ->all());

        // a worn pack of the type, or the behaviour privilege (#735: kick protection... is asked of the gate, not of a pack)
        \App\Support\UserPayload::register('pack_worn', 'mall', function ($userId, $resource, array $ctx): bool {
            $key = $ctx['key'];
            if (in_array((int) $key, WareType::behaviourTypes(), true)) {
                return \App\Support\FeatureCalls::call('vip.privilege_has', false, $userId, (int) $key);
            }

            return Pack::query()
                ->where('user_id', $userId)
                ->where('type', $key)
                ->where(function ($q) {
                    $q->where('expire', 0)->orWhere('expire', '>=', now()->timestamp);
                })->where('is_used', 1)->exists();
        });
    }

    /**
     * The scopes and methods the store adds to the user (what the user holds and wears).
     */
    public static function registerUserScopes(): void
    {
        // These catalogues (another user's entry banner, the VIP profile card, the bubble padding) are resolved BY ID from the app's local copy and downloaded only
        // when the app-check says so. A fresh install has no copy and no time, and an absent time reads as "nothing new" (#251): "I have no copy" must mean "send it",
        // but only to a signed-in caller (the catalogue endpoints are behind the login; a signed-out install told to fetch would be thrown out to the intro screen).
        UserPayload::extend('app_check_cache', 'mall', function ($subject, $resource, array $ctx): array {
            $check = app(\App\Http\Controllers\VersionController::class);
            $signedIn = (bool) ($ctx['signed_in'] ?? false);

            return [
                'profile_frames' => $check->isMissingOrUpdated('profile_frame_updated', @$ctx['request']->profile_frame_updated, $signedIn),
                'bubbles' => $check->isMissingOrUpdated('bubble_frame_updated_at', @$ctx['request']->bubbles_frame_time, $signedIn),
                'wabble' => $check->isMissingOrUpdated('wappel_frame_updated_at', @$ctx['request']->wabbles_frame_time, $signedIn),
            ];
        });
    }

    /**
     * Preload-only keys: the base asks for them by key (UserPayload::preload) instead of naming the pack relations itself. They belong
     * to the bag, so closing the store leaves them registered.
     */
    public static function registerUserPreloads(): void
    {
        $preloadOnly = [
            'follow_look' => fn ($q) => $q->with('followPacks'),
            'user_packs' => fn ($q) => $q->with('packs'),
            'user_packs_slim' => fn ($q) => $q->with('packs:id,user_id,is_used,type,target_id'),
            'user_items' => fn ($q) => $q->with('packs.ware'),
            'user_eligible_packs' => fn ($q) => $q->with('eligiblePacks'),
            'user_eligible_packs_ware' => fn ($q) => $q->with('eligiblePacks.ware'),
            'chat_list_packs' => fn ($q) => $q->with(['packs' => fn ($packs) => $packs->whereIn('type', [4, 18])]),
            'profile_active_packs' => fn ($q) => $q->with(['packs' => fn ($packs) => $packs->where('is_used', 1)
                ->whereIn('type', [4, 5, 6, 10, 12, 15, 17, 18, 19, 20, 22, 28])
                ->where(fn ($live) => $live->where('expire', 0)->orWhere('expire', '>=', now()->timestamp))
                ->with('ware')]),
        ];
        foreach ($preloadOnly as $key => $preload) {
            UserPayload::register($key, 'mall', fn (): array => [], $preload);
        }
        // what the found users of the user search are drawn with: the packs and the eligible packs' wares
        UserPayload::register('search_user_preload_extra', 'mall', fn (): array => [], fn ($q) => $q->with('packs')->with('eligiblePacks.ware'));
    }
    /**
     * The pack relations and readers User used to declare itself (same names, same constraints). Registered at boot, before
     * any with('packs') or relationLoaded('packs'): the relation is resolved from the model class, not from an instance.
     */
    public static function registerUserRelations(): void
    {
        UserExtensions::method('hasInPackV2', fn (User $u, int|string $type, bool $useStatus = false): bool => PackAccessService::hasInPackV2($u->packs, $type, $useStatus), 'mall');
        UserExtensions::method('hasColorInPackV2', fn (User $u, int|string $type, bool $useStatus = false): string => PackAccessService::hasColorInPackV2($u->packs, $type, $useStatus), 'mall');
        $live = fn ($q) => $q->where('expire', 0)->orWhere('expire', '>=', now()->timestamp);

        User::resolveRelationUsing('packs', fn (User $u): HasMany => $u->hasMany(Pack::class)->where($live));
        User::resolveRelationUsing('userPacks', fn (User $u): HasMany => $u->hasMany(Pack::class, 'user_id'));
        User::resolveRelationUsing('sendPacks', fn (User $u): HasMany => $u->hasMany(Pack::class, 'sender_id'));
        User::resolveRelationUsing('packsUser', fn (User $u): HasMany => $u->hasMany(Pack::class, 'user_id')
            ->whereIn('type', [4, 5, 6])->where('get_type', '!=', 1)->where('is_used', 1)->where($live));
        User::resolveRelationUsing('followPacks', fn (User $u): HasMany => $u->hasMany(Pack::class, 'user_id', 'id')
            ->whereIn('packs.type', [4, 18])
            ->where(fn ($q) => $q->where('packs.expire', 0)->orWhere('packs.expire', '>=', time())));
        User::resolveRelationUsing('eligiblePacks', fn (User $u): HasMany => $u->hasMany(Pack::class)
            ->where('is_used', 1)->where($live)->with('ware'));
        User::resolveRelationUsing('activePack20', fn (User $u): HasOne => $u->hasOne(Pack::class)
            ->where('is_used', 1)->where('type', 20)->where($live));

        // the worn items by slot (users.dress_1 frame, dress_2 bubble, dress_3 entrance): the Ware each slot points at, and the image attributes the old
        // User accessors gave (getFrameAttribute / getIntroAttribute / getBubbleAttribute)
        // the frame the user wears, in its short form (the profile reads it as `ware`)
        User::resolveRelationUsing('ware', fn (User $u): HasOne => $u->hasOne(Ware::class, 'id', 'dress_1')->where('wares.type', 4)->where('wares.enable', 1)->select('id', 'img1', 'img2'));
        User::resolveRelationUsing('dress1', fn (User $u): HasOne => $u->hasOne(Ware::class, 'id', 'dress_1')->where('wares.type', 4)->where('wares.enable', 1)->select('id', 'img1', 'img2', 'image_type'));
        User::resolveRelationUsing('dress2', fn (User $u): HasOne => $u->hasOne(Ware::class, 'id', 'dress_2')->where('wares.type', 5)->where('wares.enable', 1)->select('id', 'img1', 'img2', 'show_img', 'image_type'));
        User::resolveRelationUsing('dress3', fn (User $u): HasOne => $u->hasOne(Ware::class, 'id', 'dress_3')->where('wares.type', 6)->where('wares.enable', 1)->select('id', 'img1', 'img2', 'image_type'));
        UserExtensions::attribute('intro', fn (User $u) => User::$withoutAppends ? null : PackAccessService::getUserDress($u->id, $u->dress_3, 6, 'show_img', true), 'mall');
        UserExtensions::attribute('frame', fn (User $u) => User::$withoutAppends ? null : PackAccessService::getUserDress($u->id, $u->dress_1, 4, 'show_img', true), 'mall');
        UserExtensions::attribute('bubble', fn (User $u) => PackAccessService::getUserDress($u->id, $u->dress_2, 5, 'show_img', true), 'mall');

        UserExtensions::method('hasPackOfType', function (User $u, int $type, bool $onlyUsed = false): bool {
            if ($u->relationLoaded('packs')) {
                return $u->packs->where('type', $type)->when($onlyUsed, fn ($q) => $q->where('is_used', 1))->isNotEmpty();
            }

            return $u->packs()->when($onlyUsed, fn ($q) => $q->where('is_used', 1))->where('type', $type)->exists();
        }, 'mall');

        // "does this user hold pack type X": a behaviour type (a privilege) is answered by the privilege gate, an item type by
        // the packs. Same three readers User declared, same answers.
        $behaviour = fn ($type): bool => in_array((int) $type, WareType::behaviourTypes(), true);

        UserExtensions::method('getPackWithType', function (User $u, $type) use ($behaviour) {
            if ($behaviour($type)) {
                return \App\Support\FeatureCalls::call('vip.privilege_has', false, $u, (int) $type);
            }

            return $u->getLoadedPacks()->where('type', $type)->isNotEmpty();
        }, 'mall');
        UserExtensions::method('getPackWithTypeV2', function (User $u, $type) use ($behaviour) {
            if ($behaviour($type)) {
                return \App\Support\FeatureCalls::call('vip.privilege_has', false, $u, (int) $type);
            }

            return $u->eligiblePacks->where('type', $type)->isNotEmpty();
        }, 'mall');
        UserExtensions::method('getPackWithTypeV3', function (User $u, $type) use ($behaviour) {
            if ($behaviour($type)) {
                return \App\Support\FeatureCalls::call('vip.privilege_has', false, $u, (int) $type);
            }
            if ($u->relationLoaded('packs')) {
                return $u->packs->where('is_used', 1)->where('type', $type)->isNotEmpty();
            }

            return $u->packs()->where('is_used', 1)->where('type', $type)->exists();
        }, 'mall');

        // one read per instance, kept beside the user (the base model carries no bag state)
        UserExtensions::method('getLoadedPacks', function (User $u) {
            static $loaded = null;
            $loaded ??= new \WeakMap();

            return $loaded[$u] ??= $u->packs()->where('is_used', 1)->with('ware')->get();
        }, 'mall');
    }

    /**
     * What the API's user resources and the panel's user screens read of the bag beyond the worn look: the base asks by key (UserPayload) or
     * by name (UserExtensions) and never names a pack relation. Every answer is what the resource computed itself before, line for line.
     */
    public static function registerBagReads(): void
    {
        // the coloured-name pack (AdminsAgencyResource, ReceiverGiftLogResource)
        UserPayload::register('bag_color_name', 'mall', fn (User $u): bool => PackAccessService::hasInPackV2($u->packs, 18, true));

        // ShowUserResource / UserPackVipResource: the user's packs as the app lists them
        UserPayload::register('user_packs_list', 'mall', fn (User $u) => \Modules\Mall\Http\Resources\Api\V1\PackUserResource::collection($u->packs));
        UserPayload::register('packs_user_list', 'mall', fn (User $u) => \Modules\Mall\Http\Resources\UserPackUtdResource::collection($u->packsUser));

        // the user statistics: what the user paid for bag items (bought, and sent to others)
        \App\Admin\Support\PanelSlots::register(\App\Admin\Support\UserStatisticParts::ROW, 'packs.losed', 'mall', [
            'side' => 'losed', 'key' => 'packs', 'label' => 'packs',
            'value' => function (User $u) {
                $bought = $u->userPacks->whereIn('type', [4, 5, 6])->where('sender_id', 'null')->sum('price');
                $sent = $u->sendPacks->whereIn('type', [4, 5, 6])->sum('price');

                return ($bought ?? 0) + ($sent ?? 0);
            },
        ]);

        // does the user hold a live pack of this type (worn only when asked)
        UserExtensions::method('holdsLivePack', fn (User $u, int $type, bool $onlyUsed = false): bool => $u->packs()->where('type', $type)->when($onlyUsed, fn ($q) => $q->where('is_used', 1))->exists(), 'mall');

        // users that hold a live pack of this type (worn)
        UserExtensions::scope('holdingLivePack', fn (\Illuminate\Database\Eloquent\Builder $q, int $type) => $q->whereHas('packs', fn ($p) => $p->where('type', $type)
            ->where('is_used', 1)
            ->where(fn ($live) => $live->where('expire', 0)->orWhere('expire', '>=', now()->timestamp))), 'mall');
    }

    /**
     * What the user cards read of the worn items beyond worn_look / my_look (B3 of the inventory split). Both answer EXACTLY what the
     * base used to compute itself; the golden test tests/Feature/Api/WornItemsPayloadGoldenTest pins every value.
     */
    public static function registerWornLookParts(): void
    {
        // the raw fields of the frame / bubble / intro wares the user wears (V2 UserResource decides between img2 and img1 itself).
        // No pack or no ware: every field of the slot is '' ; otherwise the raw attribute (it may be null - do not turn it into '').
        UserPayload::register('worn_look_v2', 'mall', function (User $u): array {
            $ware = fn (int $type, $dress) => $u->packs->where('is_used', 1)->where('type', $type)->where('target_id', $dress)->first()?->ware;
            $frame = $ware(4, $u->dress_1);
            $bubble = $ware(5, $u->dress_2);
            $intro = $ware(6, $u->dress_3);

            return [
                'frame' => ['img1' => $frame ? $frame->img1 : '', 'img2' => $frame ? $frame->img2 : ''],
                'bubble' => ['show_img' => $bubble ? $bubble->show_img : ''],
                'intro' => ['img1' => $intro ? $intro->img1 : '', 'img2' => $intro ? $intro->img2 : '', 'image_type' => $intro ? $intro->image_type : ''],
            ];
        });

        // the frame of the followers / visitors lists: only for a user who holds a frame pack, the frame of the dress_1 ware (may be null: keep)
        UserPayload::register('listed_frame', 'mall', function (User $u) {
            $ability = $u->followPacks->where('type', 4)->first();

            return $ability ? (@$u->ware->img2 ?: @$u->ware->img1) : '';
        });

        // the frame an agency card draws next to its owner: the image and its type
        UserPayload::register('frame_card', 'mall', fn (User $u): array => [
            'frame' => UserPackHelper::getFrameImage($u),
            'frame_type' => UserPackHelper::getFrameType($u),
        ]);
    }

    /**
     * What the user cards read of the worn items (frame, entrance intro, bubble, wabble, coloured name): the bag's, so closing the
     * store leaves them answering. The VIP badge icon stays with the store ('worn_vip').
     */
    public static function registerUserPayload(): void
    {
        // who wears an item of a type (the charge screens' coloured-name check asks a whole page at once)
        \App\Support\UserPayload::register('worn_item_flags', 'mall', fn (array $ids, ?object $resource, array $ctx) => (new \Modules\Mall\Services\EloquentWornItems())->flags($ids, (int) $ctx['type'], (bool) ($ctx['only_used'] ?? false), (bool) ($ctx['single'] ?? false)));
        // what a user wears in a chat line (bubble, VIP icon, coloured name): the gift line draws its sender with it
        UserPayload::register('chat_decor', 'mall', fn (User $u): array => [
            'bu' => UserPackHelper::getBubbleImage($u),
            'buId' => (string) UserPackHelper::getBubbleId($u),
            'v' => UserPackHelper::getVipIcon($u),
            'c' => UserPackHelper::getColorName($u),
        ]);

        UserPayload::register('worn_pack', 'mall', function (User $u): array {
            $colorName = UserPackHelper::getColorName($u);

            return [
                'frame' => UserPackHelper::getFrameImage($u),
                'frame_id' => UserPackHelper::getFrameId($u),
                'has_color_name' => (bool) $colorName,
                'colored_name' => $colorName,
            ];
        });

        // the worn look of the user resources: frame, entrance intro, bubble (V1 UserResource)
        UserPayload::register('worn_look', 'mall', fn (User $u): array => [
            'frame' => UserPackHelper::getFrameImage($u),
            'frame_id' => UserPackHelper::getFrameId($u),
            'intro' => UserPackHelper::getIntroFile($u),
            'intro_type' => UserPackHelper::getIntroType($u),
            'intro_id' => UserPackHelper::getIntroId($u),
            'bubble' => UserPackHelper::getBubbleImage($u),
            'bubble_id' => UserPackHelper::getBubbleId($u),
        ], fn ($query) => $query->with('packs'));

        // the same plus the frame type, the wabble (type 12) and the coloured-name flag (MyDataResource)
        UserPayload::register('my_look', 'mall', function (User $u): array {
            $wabble = UserPackHelper::getWare($u, 12);

            return [
                'frame' => UserPackHelper::getFrameImage($u),
                'frame_id' => UserPackHelper::getFrameId($u),
                'frame_type' => UserPackHelper::getFrameType($u),
                'intro' => UserPackHelper::getIntroFile($u),
                'intro_type' => UserPackHelper::getIntroType($u),
                'intro_id' => UserPackHelper::getIntroId($u),
                'bubble' => UserPackHelper::getBubbleImage($u),
                'bubble_id' => UserPackHelper::getBubbleId($u),
                'wabble' => $wabble ? new \Modules\Mall\Http\Resources\Api\V1\GeneralUserWareResource($wabble) : (object) [],
                'wabble_id' => UserPackHelper::getWabbleId($u),
                'has_color_name' => (bool) UserPackHelper::getColorName($u),
            ];
        });

        // the frame of the profile page the user has chosen to show (MyDataResource)
        UserPayload::register('profile_frame_id', 'mall', fn (User $u): string => UserPackHelper::getProfileFrameId($u));
    }
}
