<?php

namespace Modules\Vip\Providers;

use Illuminate\Support\ServiceProvider;
use App\Admin\Support\ProfileTabs;
use Modules\Vip\Admin\UserVipsTab;
use App\Models\User;
use App\Support\UserInfoSections;
use Modules\Vip\Admin\Actions\DeleteUserVipAction;
use Modules\Vip\Admin\Actions\VipDedicateAction;
use App\Admin\Support\HandleActionRegistry;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Entities\VipPrivilege;

class VipServiceProvider extends ServiceProvider
{
    public function boot()
    {
        $this->loadTranslationsFrom(module_path('Vip', 'Resources/lang'), 'vip');
        // the identity of a user that travels in the stream token: his VIP level and the icon he wears (`vip`); every write that moves them says so (UserVip, the switches, the sweep)
        \App\Support\IdentityAttributes::source('vip', new \Modules\Vip\Support\VipIdentitySource());
        \Modules\Vip\Support\UserResourceParts::register();
        // the games open for a user who has any VIP row (running, ended or a daily gift; a deleted one does not count); nothing happens while the games are not installed
        if (class_exists(\Modules\Games\Support\UnlockConditions::class)) {
            \Modules\Games\Support\UnlockConditions::register('vip', 'vip', [
                'label' => 'games unlock: has vip',
                'hint' => 'games unlock: has vip hint',
                'check' => fn (int $userId, ?int $threshold): bool => \Modules\Vip\Entities\UserVip::query()->where('user_id', $userId)->exists(),
            ]);
        }
        // the gift lookup's own counter (20 a minute per user): a plain `throttle:20,1` counts with every other unnamed throttle of the same user
        \Illuminate\Support\Facades\RateLimiter::for('vip-recipient', fn (\Illuminate\Http\Request $r) => \Illuminate\Cache\RateLimiting\Limit::perMinute(20)->by('vip-recipient:' . ($r->user()?->id ?? $r->ip())));
        \App\Support\Rewards\PrizeKinds::register('vip', 'vip', fn () => app(\Modules\Vip\Services\VipPrizeKind::class));
        // what the user paid for VIP: a line of the user statistics
        \App\Admin\Support\PanelSlots::register(\App\Admin\Support\UserStatisticParts::ROW, 'vip_price.losed', 'vip', [
            'side' => 'losed', 'key' => 'vip_price', 'label' => 'total vip price',
            'value' => fn (\App\Models\User $u) => $u->userVips()->sum('price'),
        ]);
        // the reward type this feature owns (the reward screens offer it only while the feature is open)
        \App\Features\RewardTypes::register('vip', 'vip');
        // the extra pinned chats a VIP level allows (the chat takes the largest of its setting and every limit offered here; 0 = no extra)
        \App\Admin\Support\PanelSlots::register('chat.pin_limit', 'vip.level', 'vip', [
            'limit' => fn (User $user): int => \Modules\Vip\Services\ChatPinLimit::forUser($user),
        ]);
        // the exp a VIP purchase earns the buyer: the levels feature (when installed) reads this place; the purchase asks levels.award_exp
        \App\Admin\Support\PanelSlots::register('levels.exp_sources', 'vip.purchase', 'vip', [
            'name' => 'vip::feature.exp_purchase', 'ladder' => 'wealth', 'multiplier' => 1.0, 'fixed_amount' => null,
        ]);
        // "buy with VIP" on a store product: the store shows the field only while a feature registers this gate (its levels are the VIP levels)
        \App\Admin\Support\PanelSlots::register('mall.buy_gate', 'vip', 'vip', [
            'label' => 'buy with vip',
            'levels' => fn () => array_column(\App\Support\Rewards\PrizeKinds::of('vip')->all(), 'level'),
        ]);
        $this->loadViewsFrom(module_path('Vip', 'Resources/views'), 'vip');
        $this->loadMigrationsFrom(module_path('Vip', 'Database/Migrations'));
        self::registerHandleActions();
        $this->app->booted(fn () => self::registerHandleActions());
        self::registerUserExtensions();
        self::registerUserPayload();
        self::registerProfileTabs();
        self::registerPortalProfileTabData();
        self::registerUserInfoSections();
        self::registerLevelRewardRelations();
        self::registerPackageRewards();
        self::registerFeatureCalls();
        self::registerOfficialMessageAudience();
        // the VIP owns one privilege: its icon, on every level. Every other kind is registered by the feature that owns it (slot vip.privileges)
        // asked after the boot: a text asked for in boot() freezes the translator with an Arabic that still lacks the other features' folders
        $this->app->booted(function () {
            \Modules\Vip\Support\Privileges\PrivilegeKinds::register(\Modules\Vip\Support\Privileges\PrivilegeKinds::ICON, 'vip', ['mode' => 'item', 'default' => true, 'user_switch' => true, 'name' => 'vip::feature.privilege_icon']);
        });
        // the payload keys of the registered kinds, once every provider has registered its own
        app()->booted(fn () => \Modules\Vip\Support\Privileges\PrivilegeKinds::bindPayloads());
    }

    /** The VIPs as an audience of an official message (the job's `vips` choice of the multi-audience list moved here from OfficialMessageJob and the form: same users, same sender scope). */
    public static function registerOfficialMessageAudience(): void
    {
        \App\Support\OfficialMessageAudiences::register('multi.vips', 'vip', fn (array $f) => User::query()
            ->when(($f['scope'] ?? [0]) !== [], fn ($q) => $q->whereIn('country_id', $f['scope']))
            ->whereHas('UserVip')
            ->pluck('id')->toArray());

        \App\Admin\Support\PanelSlots::register(\App\Admin\Support\OfficialMessageForm::MULTI, 'vips', 'vip', ['label' => 'Vips', 'order' => 50]);
    }

    /** The vip item of a super package (K2): its kind on the super-package screen and the `vip` relation of a package reward row. */
    public static function registerPackageRewards(): void
    {
        \App\Admin\Support\RewardKinds::register(new \Modules\Vip\Services\VipPackageRewardKind());
        // the store registers its reward model under a key; the relation is put on it once every provider has booted
        app()->booted(function () {
            if (\App\Support\FeatureModels::has('package_reward')) {
                \App\Support\FeatureModels::of('package_reward')::resolveRelationUsing('vip', fn ($m) => $m->hasOne(OVip::class, 'id', 'target'));
            }
        });
        // the VIP tier a VIP gift asks for (gifts.vip_level is the tier's id); the gifts feature declares nothing about a tier
        app()->booted(function () {
            if (\App\Support\FeatureModels::has('gift')) {
                \App\Support\FeatureModels::of('gift')::resolveRelationUsing('vip', fn ($m) => $m->hasOne(OVip::class, 'id', 'vip_level'));
            }
        });
    }

    /** What the base asks of VIP through FeatureCalls (MiscHelperService::userVipLevel used to read users_vips itself). */
    public static function registerFeatureCalls(): void
    {
        // the VIP levels with the frame and the intro each one carries (GET images: the base's HomeService asks)
        \App\Support\UserPayload::register('membership_images', 'vip', function () {
            $vipImages = app(\Modules\Vip\Repositories\OvipRepository::class)->getOvip();

            $levels = $vipImages->pluck('level')->unique()->values()->all();
            $waresMap = app(\Modules\Vip\Contracts\VipWares::class)->vipImages([4, 6], $levels);

            foreach ($vipImages as $k => &$image) {
                $frame = $waresMap[4][$image->level] ?? null;
                $intro = $waresMap[6][$image->level] ?? null;
                $image->frame = $frame ? $frame->makeHidden(['type', 'level']) : null;
                $image->intro = $intro ? $intro->makeHidden(['type', 'level']) : null;
            }
            unset($image);

            return $vipImages;
        });
        \App\Support\UserPayload::extend('images', 'vip', fn ($subject, $resource, array $ctx): array => ($ctx['type'] ?? '') == '2' ? [] : ['vip_images' => \App\Support\UserPayload::value(null, 'membership_images', null, [])]);
        // the VIP subscriptions of a user in the admin user-detail answer (ShowUserResource), where they always were
        \App\Support\UserPayload::extend('show_user', 'vip', fn (\App\Models\User $user): array => ['vip' => \Modules\Vip\Http\Resources\Api\V1\VipUserResource::collection($user->haveVip)]);
        // the VIP card data of a user (Common::ovip_center ... wareUserVipColorV2), W6 U5
        \App\Support\FeatureCalls::register('vip.card', 'vip', fn (string $kind, $userId, array $ctx = []) => match ($kind) {
            'card' => \Modules\Vip\Services\VipCardData::ovip_center($userId),
            'cardV2' => \Modules\Vip\Services\VipCardData::ovip_center_v2($userId),
            'rank' => \Modules\Vip\Services\VipCardData::ovip_center_rank($userId),
            'rankImage' => \Modules\Vip\Services\VipCardData::ovip_center_rank_img($userId),
            'rankImageV2' => \Modules\Vip\Services\VipCardData::ovip_center_rank_img_v2($userId),
            'ware' => \Modules\Vip\Services\VipCardData::wareUserVip($userId, $ctx['type'], $ctx['item'], $ctx['isLatest']),
            'wareV2' => \Modules\Vip\Services\VipCardData::wareUserVipV2($userId, $ctx['type'], $ctx['item'], $ctx['isLatest']),
            'colorV2' => \Modules\Vip\Services\VipCardData::wareUserVipColorV2($userId, $ctx['type']),
        });
        // the keys the VIP adds to the answers of the base: the coloured name of the mini card (mini_user)
        \App\Support\UserPayload::extend('mini_user', 'vip', function (User $user, object $resource): array {
            $hasColor = \App\Support\UserPayload::value($resource, 'colored_name', $user, false);

            return [
                'colored_name' => (fn ($c) => is_string($c) ? $c : '')(
                    $hasColor
                        ? \Modules\Vip\Services\VipCardData::wareUserVipV2($resource, 18, 'color', false)
                        : null
                ),
                'has_color_name' => $hasColor,
            ];
        });

        // the bag's admin grant tells the user about a VIP it granted: the message is this feature's
        \App\Support\FeatureCalls::register('vip.announce_grant', 'vip', fn (\App\Models\User $user, $duration, $img) => app(\Modules\Vip\Services\VipNotifier::class)->vips($user, $duration, $img));
        \App\Support\FeatureCalls::register('vip.ovip_options', 'vip', fn () => \Modules\Vip\Entities\OVip::query()->orderBy('id')->pluck('level', 'id')->all());
        // what the bag asks about a VIP (the bag names no VIP class)
        \App\Support\FeatureModels::register('user_vip', \Modules\Vip\Entities\UserVip::class);
        \App\Support\FeatureCalls::register('vip.never_activated', 'vip', fn (int $userVipId): bool => ($uv = \Modules\Vip\Entities\UserVip::query()->find($userVipId)) !== null
            && \Modules\Vip\Helpers\VipCommon::isNeverActivated($uv));
        \App\Support\FeatureCalls::register('vip.activate_on_first_wear', 'vip', fn (\App\Models\User $user, int $userVipId) => \Modules\Vip\Helpers\VipCommon::activateOnFirstWear($user, $userVipId));
        \App\Support\FeatureCalls::register('vip.level_prices', 'vip', fn (string $cacheKey, int $seconds) => \Illuminate\Support\Facades\Cache::remember($cacheKey, $seconds, fn () => \Modules\Vip\Entities\OVip::query()->select(['id', 'price'])->get()));
        \App\Support\FeatureCalls::register('vip.dedicate_level', 'vip', fn (\Illuminate\Database\Eloquent\Model $model, \Illuminate\Http\Request $request, \App\Models\User $user) => (new \Modules\Vip\Admin\Actions\DedicateVipLevelAction())->handle($model, $request, $user));
        // the VIP level dropdown of the user grids: the grid draws what is registered in the place
        \App\Admin\Support\PanelSlots::register('users.filter', 'vip', 'vip', [
            'kind' => 'select',
            'column' => 'UserVip.vip_id',
            'label' => 'vip',
            'options' => fn (): array => [0 => 'no ovip'] + \Modules\Vip\Entities\OVip::query()->orderBy('id')->pluck('level', 'id')->all(),
            'grids' => ['users', 'portal-users', 'free-users'],
        ]);

        // the bag lists a user's own VIP rows as its type-22 tab (with the level they stand for), and clears the ones that ended on its schedule
        \App\Support\FeatureCalls::register('vip.user_vips', 'vip', fn ($userId) => app(\Modules\Vip\Repositories\UserVipRepository::class)->getByUserId($userId, ['OVip']));
        \App\Support\FeatureCalls::register('vip.delete_expired', 'vip', fn () => app(\Modules\Vip\Repositories\UserVipRepository::class)->deleteExpireUserVip());

        // the bag asks which of these users' VIPs are on (not deleted, switched ON with the main button, not past their end; 0 = no end): userId => [vipId => true]
        $validRows = fn () => \Illuminate\Support\Facades\DB::table('users_vips')->whereNull('deleted_at')->where('is_used', 1)
            ->where(fn ($q) => $q->where('expire', 0)->orWhere('expire', '>', time()));
        \App\Support\FeatureCalls::register('vip.valid_ids', 'vip', function (array $userIds) use ($validRows): array {
            $out = [];
            foreach ($validRows()->whereIn('user_id', $userIds)->get(['id', 'user_id']) as $r) {
                $out[(int) $r->user_id][(int) $r->id] = true;
            }

            return $out;
        });
        // the same rows as a query of ids, for a caller that filters its own table by them (a sub-select): the one condition, written once
        \App\Support\FeatureCalls::register('vip.valid_ids_query', 'vip', fn () => $validRows()->select('id'));
        // wearing an item of a VIP nobody switched on yet starts the whole subscription (#700; the bag's WearService calls it inside its transaction)
        \App\Support\FeatureCalls::register('vip.activate_on_first_wear', 'vip', fn (User $user, int $userVipId) => \Modules\Vip\Helpers\VipCommon::activateOnFirstWear($user, $userVipId));

        // the gifts feature asks it by the feature call; the base asks the place
        \App\Support\FeatureCalls::register('vip.holds_level', 'vip', fn ($userId, $level): bool => \Modules\Vip\Entities\UserVip::where(['user_id' => $userId])->where('level', '>=', $level)->active()->exists());
        \App\Support\UserPayload::register('membership_held', 'vip', fn ($userId, $resource, array $ctx): bool => \Modules\Vip\Entities\UserVip::where(['user_id' => $userId])->where('level', '>=', $ctx['level'])->active()->exists());
    }

    /** The vip behind a level reward row (RewardLevelInterval.target when type is vip): the base model does not name OVip. */
    public static function registerLevelRewardRelations(): void
    {
        \App\Support\ModelExtensions::relation('level_reward', 'vip', fn ($m) => $m->hasOne(OVip::class, 'id', 'target'));
    }

    /** What UserService loads of VIP for the user screens (the base used to name these relations itself). */
    public static function registerUserInfoSections(): void
    {
        \App\Support\UserInfoSections::relations('my_data', 'vip', ['UserVip' => fn ($q) => $q->with('OVip:id,img'), 'haveVip']);
        \App\Support\UserInfoSections::relations('users_details', 'vip', ['UserVip' => fn ($q) => $q->with('OVip:id,img')]);
        \App\Support\UserInfoSections::relations('profile_data', 'vip', ['UserVip']);
        \App\Support\UserInfoSections::relations('users_card', 'vip', ['UserVip']);
        \App\Support\UserInfoSections::relations('users_search', 'vip', ['UserVip']);
        UserInfoSections::relations('profile_v2', 'vip', ['UserVip.OVip', 'userVips']);
        UserInfoSections::relations('relations_list', 'vip', ['UserVip']);
    }

    /** The data of the VIPs tab of the country / region / BD portals' user profile (Screens\PortalUsersController used to query UserVip itself). */
    public static function registerPortalProfileTabData(): void
    {
        // the VIPs tab of the country / region / BD portals' user profile
        // the privilege questions the other features ask the VIP feature (nothing registered = no privilege: false / ''):
        // does the user hold it and has he not switched it off, does he hold it, the colour it gives
        \App\Support\FeatureCalls::register('vip.privilege_has', 'vip', fn ($user, $type): bool => $user instanceof \App\Models\User ? \Modules\Vip\Services\PrivilegeGate::make()->has($user, $type) : \Modules\Vip\Services\PrivilegeGate::make()->hasForId($user, $type));
        \App\Support\FeatureCalls::register('vip.privilege_holds', 'vip', fn ($user, $type): bool => $user instanceof \App\Models\User ? \Modules\Vip\Services\PrivilegeGate::make()->holds($user, $type) : \Modules\Vip\Services\PrivilegeGate::make()->holdsForId($user, $type));
        \App\Support\FeatureCalls::register('vip.privilege_color', 'vip', fn ($user, $type): string => \Modules\Vip\Services\PrivilegeGate::make()->color($user, $type));
        // the product an item privilege gives a user: {img, type} of the highest running level that has one, null without
        \App\Support\FeatureCalls::register('vip.privilege_item', 'vip', fn ($user, $type): ?array => \Modules\Vip\Services\PrivilegeGate::make()->item($user instanceof \App\Models\User ? $user->id : $user, $type));
        // the membership rows of the people on a list (the user repository's paginated list)
        \App\Support\UserExtensions::scope('withMembership', fn (\Illuminate\Database\Eloquent\Builder $q) => $q->with('UserVip'), 'vip');
        ProfileTabs::register('vips', 'vip', 'vips', fn (User $u, \Illuminate\Http\Request $r) => view('vip::partials.profile_vips_tab', ProfileTabs::portalData($u, $r) + \App\Admin\Support\ProfileTabData::load('portal.vips', $u, $r)), null, 20, [ProfileTabs::SURFACE_PORTAL]);

        \App\Admin\Support\ProfileTabData::register('portal.vips', 'vip', fn (User $user, $request): array => [
            'userVips' => UserVip::where('user_id', $user->id)->paginate(10, ['*'], 'vip_page'),
        ]);
    }

    /** the "vips" tab of the panel's user screens (profile, free-users, users-family) is the VIP feature's own */
    public static function registerProfileTabs(): void
    {
        ProfileTabs::register(
            UserVipsTab::KEY,
            'vip',
            'vips',
            fn (\App\Models\User $u, \Illuminate\Http\Request $r, string $surface) => UserVipsTab::render($u, $r, $surface),
            null,
            30,
            [ProfileTabs::SURFACE_ALL],
        );
    }

    /**
     * How VIP/levels add to User without User naming them (wave5 W5-3). Registered under the names User used to declare, so
     * what a caller can do with a user does not change (UserSurfaceGoldenTest, VipUserRelationsTest).
     */
    public static function registerUserExtensions(): void
    {
        $active = fn ($q) => $q->where('is_used', 1)->where(fn ($q) => $q->where('expire', 0)->orWhere('expire', '>=', now()->timestamp));

        $userVip = fn (User $u) => $u->hasOne(UserVip::class, 'user_id')->where($active)->with('OVip')->orderByDesc('level');
        User::resolveRelationUsing('UserVip', $userVip);
        // the old `public function UserVip()` also answered $user->userVip (PHP method names ignore case); a resolver key does not (#1286)
        User::resolveRelationUsing('userVip', $userVip);
        User::resolveRelationUsing('userHaveVip', fn (User $u) => $u->hasMany(UserVip::class, 'user_id')->where($active)->with('OVip')->orderByDesc('level'));
        User::resolveRelationUsing('Ovip', fn (User $u) => $u->hasOneThrough(OVip::class, UserVip::class, 'user_id', 'id', 'id', 'vip_id')->with('privilegs'));
        \Modules\Vip\Support\UserVipData::register();
        User::resolveRelationUsing('haveVip', fn (User $u) => $u->hasMany(UserVip::class, 'user_id'));
        User::resolveRelationUsing('userVips', fn (User $u) => $u->hasMany(UserVip::class, 'user_id'));
    }

    /** The VIP badge icon and the coloured name inside the 'vip' block of a user payload. Owned by the VIP feature (it was registered by the store): a base without the VIP gets the caller's empty default. */
    public static function registerUserPayload(): void
    {
        \App\Support\UserPayload::register('worn_vip', 'vip', function (User $u): array {
            $icon = app(\Modules\Vip\Contracts\VipBag::class)->vipIcon($u);
            // the animated picture and the shape of the badge, for the identity row (only for who wears an icon: the others cost no read)
            $media = $icon === '' ? [] : (array) \App\Support\FeatureCalls::call('mall.vip_icon_media', [], $u);

            return [
                'vip_img' => $icon,
                ...($icon === '' ? [] : [
                    'vip_anim' => (string) ($media['anim'] ?? ''),
                    'vip_anim_type' => (string) ($media['anim_type'] ?? ''),
                    'vip_aspect' => isset($media['aspect']) ? (float) $media['aspect'] : null,
                ]),
                'colored_name' => app(\Modules\Vip\Contracts\VipBag::class)->coloredName($u),
            ];
        });
    }

    /** what the panel's shared executors may run for the VIP screens (moved from HandleActionPolicy, values unchanged) */
    public static function registerHandleActions(): void
    {
        // the screens that open the level picker are the ones the reward forms registered (slot reward.screen), not a list written here
        $screens = \Modules\Vip\Support\RewardScreens::names();
        HandleActionRegistry::register('vip', [
            'selectables' => ($screens === [] ? [] : [\Modules\Vip\Admin\Selectables\OVips::class => $screens]) + [
                \Modules\Vip\Admin\Selectables\Privileges::class => ['VIPs'],
            ],
            'actions' => [
                DeleteUserVipAction::class => ['models' => [UserVip::class], 'permissions' => ['edit-free-users', 'edit-users-family']],
                VipDedicateAction::class => ['models' => null, 'permissions' => null],
            ],
            'deletePermissions' => [
                OVip::class => 'VIPs',
                UserVip::class => 'free-users',
                VipPrivilege::class => 'vip-privilege',
            ],
        ]);
    }

    /**
     * Register the service provider.
     *
     * @return void
     */
    public function register()
    {
        $this->app->register(RouteServiceProvider::class);
        // the VIP level as a reward kind: the ONE kind of the engine (Rewards::give); the two registrations below are the older ports, kept for the callers that still ask them by name until P3
        $this->callAfterResolving(\App\Rewards\RewardKinds::class, fn (\App\Rewards\RewardKinds $kinds) => $kinds->register(new \Modules\Vip\Services\VipKind()));
        // K1: a level reward of type vip is given through the reward port, by this feature's granter
        $this->callAfterResolving(\App\Services\Rewards\RewardGrant::class, fn (\App\Services\Rewards\RewardGrant $grants) => $grants->register(new \Modules\Vip\Services\VipRewardGrant()));
        // K1: the level-reward form offers a vip target (posted as target2, picked from the OVips selectable)
        $this->callAfterResolving(\App\Support\Rewards\RewardPickers::class, fn (\App\Support\Rewards\RewardPickers $pickers) => $pickers->register('vip', 'vips', \Modules\Vip\Admin\Selectables\OVips::class, 'target2'));
        $this->app->singleton(\Modules\Vip\Support\Privileges\PrivilegeReader::class, \Modules\Vip\Services\GatePrivilegeReader::class);
        // request-scoped: its per-user answers never outlive a request (was registered by the base AppServiceProvider)
        $this->app->scoped(\Modules\Vip\Services\PrivilegeGate::class, fn () => new \Modules\Vip\Services\PrivilegeGate());
        $this->app->bind(\Modules\Vip\Support\Privileges\PrivilegeSwitches::class, \Modules\Vip\Services\EloquentPrivilegeSwitches::class);
        // what the level items go into and which products a level shows: asked of the store through feature calls, nothing without it
        $this->app->bind(\Modules\Vip\Contracts\VipBag::class, \Modules\Vip\Services\AskedVipBag::class);
        $this->app->bind(\Modules\Vip\Contracts\VipWares::class, \Modules\Vip\Services\AskedVipWares::class);
        // bind, not bindIf: wins over the base's Null whatever the boot order
        $this->app->bind(\Modules\Vip\Contracts\VipCatalog::class, \Modules\Vip\Services\EloquentVipCatalog::class);
        // #1276: the VIP level itself is given and taken back by this feature (the store's PackGrant is for wares and packs)
        $this->app->bind(\Modules\Vip\Support\VipGrant::class, \Modules\Vip\Services\EloquentVipGrant::class);
    }
}
