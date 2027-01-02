<?php

namespace Modules\Family\Providers;

use Modules\Family\Events\FeatureNotificationRequested;
use App\Events\Users\UserDeleting;
use App\Admin\Support\HandleActionRegistry;
use App\Admin\Support\UserRowActions;
use App\Models\User;
use App\Services\Notifications\NotificationTypes;
use App\Support\FeatureCalls;
use App\Support\OfficialMessageAudiences;
use App\Support\UserExtensions;
use App\Support\UserInfoSections;
use App\Support\UserPayload;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Family\Admin\Actions\KickOfFamilyAction;
use Modules\Family\Console\BackfillFamilyLetterAvatars;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyLevel;
use Modules\Family\Entities\FamilyUser;
use Modules\Family\Jobs\UpdateFamilyLevelJob;
use Modules\Family\Listeners\DeleteFamilyUsersOfDeletedUser;
use Modules\Family\Listeners\SendFamilyNotification;
use Modules\Family\Observers\FamilyObserver;
use Modules\Family\Observers\FamilyUserObserver;
use Modules\Family\Selectables\Families;
use Modules\Family\Services\FamilyNotifications;
use Modules\Family\Services\FamilyPayloads;

/**
 * The families as a feature: everything a family is lives under Modules/Family, and the base reaches it only through the ports
 * below (user payload keys, feature calls, the user-row button, the relations registered on User). Without the module
 * the base answers as if there were no families.
 */
class FamilyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // jobs queued or failed under the old name App\Jobs\UpdateFamilyLevelJob carry it in their payload and must
        // still run
        if (! class_exists('App\Jobs\UpdateFamilyLevelJob', false)) {
            class_alias(UpdateFamilyLevelJob::class, 'App\Jobs\UpdateFamilyLevelJob');
        }
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(module_path('Family', 'Resources/lang'), 'family');
        $this->loadTranslationsFrom(module_path('Family', 'Resources/lang'), 'families');
        // users.family_id is the families' column: 0 (no family) reads as null, as the user model's own accessor did
        \App\Support\UserExtensions::cast('family_id', \Modules\Family\Support\FamilyIdCast::class, 'families');
        // the columns and relations of the platform admin's users list that this feature's cells and buttons read
        \App\Admin\Support\PanelSlots::register('users.scope', 'users_list_family', 'families', [
            'apply' => function (object $model): void {
                $model->addSelect(['family_id']);
            },
            'screens' => ['users'],
        ]);
        // the user lists of this feature: a role that holds delete-<something> still cannot delete an account through them (AdminRbacGuard)
        \App\Admin\Support\PanelSlots::register('user_account.path', 'family_users', 'families', ['path' => 'family-users']);
        $this->loadMigrationsFrom(module_path('Family', 'Database/Migrations'));
        $this->loadViewsFrom(module_path('Family', 'Resources/views'), 'family');

        if (! $this->app->routesAreCached()) {
            \Illuminate\Support\Facades\Route::prefix('api')
                ->middleware('api')
                ->group(module_path('Family', 'Routes/api.php'));
            \Illuminate\Support\Facades\Route::group([], module_path('Family', 'Routes/web.php'));
        }

        Family::observe(FamilyObserver::class);
        FamilyUser::observe(FamilyUserObserver::class);

        \App\Admin\Support\PanelSlots::register('media.dir', 'families', 'family', ['dir' => 'families']);
        // the price of a family: a purchase, so the shared group-chat settings saver takes only a positive whole number for it
        \App\Admin\Support\PanelSlots::register('config.writable_key', 'family_price', 'family', ['key' => 'family_price', 'positive' => true]);
        // a public price, not a secret: the app may ask it through POST config/keys-values
        \App\Support\UserPayload::extend('public_config_keys', 'family', fn (): array => ['family_price' => true]);
        self::registerRelations();
        self::registerTextFields();
        self::registerHandleActions();
        self::registerOfficialMessageAudiences();
        self::registerOfficialMessageForm();
        Event::listen(UserDeleting::class, DeleteFamilyUsersOfDeletedUser::class);
        Event::listen(FeatureNotificationRequested::class, SendFamilyNotification::class);
        if ($this->app->runningInConsole()) {
            $this->commands([BackfillFamilyLetterAvatars::class]);
        }
        self::registerUserInfoSections();
        self::registerNotificationTypes();
        self::registerFeatureCalls();
        self::registerUserPayloads();
        self::registerUserRowActions();
    }

    /** What a person types when a family is made or edited, for the word filter (no forbidden word): the name, the introduction and the notice. Told to the filter; it refuses the request with 422 `word_filter.banned_word`. */
    public static function registerTextFields(): void
    {
        \App\Admin\Support\PanelSlots::register('text.fields', 'families', 'families', ['routes' => [
            'POST api/families/create' => ['name', 'introduce', 'notice'],
            'POST api/families/edit/*' => ['name', 'introduce', 'notice'],
        ]]);
    }

    /**
     * The relations the families add to User (the base asks for them through KnownRelations, so a base without the
     * families never names them).
     */
    public static function registerRelations(): void
    {
        User::resolveRelationUsing('family', fn (User $u) => $u->belongsTo(Family::class, 'family_id'));
        User::resolveRelationUsing('hasFamily', fn (User $u) => $u->belongsTo(Family::class, 'family_id'));
        User::resolveRelationUsing('user_family', fn (User $u) => $u->hasOne(Family::class, 'user_id'));
        User::resolveRelationUsing('familyType', fn (User $u) => $u->hasOne(FamilyUser::class, 'user_id', 'id'));
        // the row that makes him a member (status 1): the members list asks it once for the page, the flag below reads it when it was asked
        User::resolveRelationUsing('activeFamilyUser', fn (User $u) => $u->hasOne(FamilyUser::class, 'user_id', 'id')->where('status', 1));

        // the columns the families' own user list draws itself
        \App\Admin\Support\UserGridColumns::reserve(['family_id', 'family_user_type', 'profile.avatar'], 'family');
        // the user search's "not in a family yet" filter (GET users/search?family=)
        UserExtensions::scope('searchFilters', fn (\Illuminate\Database\Eloquent\Builder $q) => request()->input('family') === null ? $q : $q->where(function ($q) {
            $q->where('users.family_id', null)->orWhere('users.family_id', 0);
        }), 'family');

        // the two flags the member list shows; on the User model they were accessors
        UserExtensions::attribute('is_family_admin', function (User $u) {
            if (User::$withoutAppends) {
                return null;
            }
            $familyUser = $u->relationLoaded('activeFamilyUser') ? $u->getRelation('activeFamilyUser') : FamilyUser::query()->where('user_id', $u->id)->where('status', 1)->first();

            return $familyUser !== null && $familyUser->user_type === 1;
        }, 'families');
        UserExtensions::attribute('is_family_owner', function (User $u) {
            if (User::$withoutAppends) {
                return null;
            }

            return Family::query()->where('user_id', $u->id)->exists();
        }, 'families');
    }

    /** The push / in-app types a user can switch off for the families (FamilyNotifications sends through them). */
    public static function registerNotificationTypes(): void
    {
        foreach (['membership' => FamilyNotifications::MEMBERSHIP, 'join_request' => FamilyNotifications::JOIN_REQUEST, 'level_up' => FamilyNotifications::LEVEL_UP] as $label => $key) {
            if (! NotificationTypes::has($key)) {
                NotificationTypes::register($key, 'notification_types.families_' . $label, 'families');
            }
        }
    }

    /** What the base asks of the families feature through FeatureCalls. */
    public static function registerFeatureCalls(): void
    {
        // the "Family ID or Name" box of the user grids (users, portal users): the grid draws what is registered in the place
        \App\Admin\Support\PanelSlots::register('users.filter', 'family', 'families', [
            'kind' => 'where',
            'label' => 'Family ID or Name',
            'apply' => fn ($query, string $input) => $query->where('family_id', $input)
                ->orWhereHas('family', fn ($q) => $q->where('name', 'like', "%{$input}%")),
            'grids' => ['users', 'portal-users'],
        ]);

        // GiftLogService: the receivers of a committed gift earn their families the coins (level and rank), off the request, on the heavy queue
        FeatureCalls::register('family.gifts_received', 'families', function ($receivedUsers, $coins): void {
            UpdateFamilyLevelJob::dispatch($receivedUsers, $coins)
                ->onQueue(getLeastBusyQueue('heavyProcessing') ?? 'default');
        });

        // MilestoneJob: who holds the "family-owner" milestone when the milestones are re-applied (a query the milestones page runs in chunks)
        FeatureCalls::register('family.owners', 'families', fn ($default = null) => User::whereHas('hasFamily'));

        // the one read offered to other features: the family a user belongs to (null without one)
        FeatureCalls::register('family.card', 'families', fn (int $userId) => FamilyPayloads::card($userId));
    }

    /** What the user resources ask the families for, by key. */
    public static function registerUserPayloads(): void
    {
        UserPayload::extend('my_data', 'families', fn (User $u): array => FamilyPayloads::myData($u));
        UserPayload::extend('data_user', 'families', fn (User $u): array => FamilyPayloads::profile($u));
        UserPayload::extend('user_v1', 'families', fn (User $u): array => FamilyPayloads::userV1($u));
        UserPayload::extend('user_v2', 'families', fn (User $u): array => FamilyPayloads::userV2($u));
    }

    /** What UserService loads of the family for the profile screen. */
    public static function registerUserInfoSections(): void
    {
        \App\Support\UserInfoSections::relations('user_data', 'families', ['family']);
        \App\Support\UserInfoSections::relations('my_data', 'families', ['family']);
        \App\Support\UserInfoSections::relations('profile_data', 'families', ['family']);
    }

    /** The "kick from family" button on the panel's user lists (the agencies' provider drew it until the families took the key). */
    public static function registerUserRowActions(): void
    {
        $inFamily = fn ($row) => (int) $row->family_id >= 1;
        $kickFamily = fn ($row, \Illuminate\Http\Request $r) => new KickOfFamilyAction();

        UserRowActions::register('kick-family', 'families', $kickFamily, 'kick-family-switch', 11, $inFamily, ['users', 'hosts']);
        UserRowActions::register('kick-family-open', 'families', $kickFamily, null, 11, $inFamily, ['free-users', 'users-family']);
    }

    /**
     * Confine a set of picked families to the sender scope.
     *
     * A family belongs to families.country_id, an attribute of the family itself, not to whoever owns it today. A
     * NULL row, and ONLY a NULL row, falls back to its owner's country.
     */
    private static function limitFamiliesToScope($query, array $scope)
    {
        if ($scope === []) {
            return $query;
        }

        return $query->where(function ($q) use ($scope) {
            $q->whereIn('country_id', $scope)
                ->orWhere(function ($nullCountry) use ($scope) {
                    $nullCountry->whereNull('country_id')
                        ->whereHas('owner', fn ($owner) => $owner->whereIn('country_id', $scope));
                });
        });
    }

    /** Who an official message reaches when it is addressed to families. */
    public static function registerOfficialMessageAudiences(): void
    {
        OfficialMessageAudiences::register('family', 'families', function (array $f): array {
            $familyQuery = Family::query();
            $subFeature = $f['sub_feature'];
            $featureIds = $f['feature_ids'];

            if ($subFeature === 'ids' || ($subFeature === null && $featureIds !== [])) {
                // No portal form renders a sub_feature select for feature=family - they render belongsToMany('feature_ids',
                // Families) and nothing else - so a family message that carries picked ids means those families.
                $familyQuery->whereIn('id', $featureIds ?: OfficialMessageAudiences::REACHES_NOBODY);
                self::limitFamiliesToScope($familyQuery, $f['scope']);
            } elseif (in_array($subFeature, ['country', 'area_country', 'your_country'], true)) {
                OfficialMessageAudiences::scoped($familyQuery, $f);
            } else {
                $familyQuery->whereRaw('1 = 0');
            }

            $ids = [];

            foreach ($familyQuery->get() as $family) {
                if ($f['member_title'] === 'owner') {
                    $ids[] = $family->user_id;
                } elseif ($f['member_title'] === 'admin') {
                    $ids = array_merge($ids, $family->admins->pluck('user_id')->toArray());
                } elseif ($f['member_title'] === 'members') {
                    $ids = array_merge($ids, $family->members->pluck('user_id')->toArray());
                }
            }

            return $ids;
        }, Families::class);

        OfficialMessageAudiences::register('multi.families', 'families', fn (array $f) => User::query()
            ->when(($f['scope'] ?? [0]) !== [], fn ($q) => $q->whereIn('country_id', $f['scope']))
            ->whereHas('user_family')
            ->pluck('id')->toArray());
    }

    /** The family audience of the official message form (admin/official_msgs/create): the base form has none. */
    public static function registerOfficialMessageForm(): void
    {
        $members = fn () => ['owner' => __('owner'), 'admin' => __('admins'), 'members' => __('members')];

        \App\Admin\Support\PanelSlots::register(\App\Admin\Support\OfficialMessageForm::AUDIENCE, 'family', 'families', [
            'label' => 'family',
            'order' => 20,
            'single' => function (\Encore\Admin\Form $form, \Closure $field, array $ctx) use ($members) {
                $form->belongsToMany('family_ids', Families::class, trans('families'));
                $form->select($field('member_title', 'family'), __('recipients within family'))->options($members())->default('owner');
            },
            'manager' => function (\Encore\Admin\Form $form, \Closure $field, array $ctx) use ($members) {
                $form->belongsToMany('feature_ids', Families::class, trans('families'));
                $form->select($field('member_title', 'family'), __('recipients within family'))->options($members())->default('owner');
            },
        ]);

        \App\Admin\Support\PanelSlots::register(\App\Admin\Support\OfficialMessageForm::MULTI, 'families', 'families', ['label' => 'families', 'order' => 35]);
    }

    public static function registerHandleActions(): void
    {
        HandleActionRegistry::register('families', [
            'actions' => [
                KickOfFamilyAction::class => [
                    'models' => [User::class],
                    'permissions' => ['kick-family-switch-users', 'kick-family-switch-hosts', 'edit-free-users', 'edit-users-family'],
                ],
            ],
            // the pickers the panel's official-message form hands to _handle_selectable_
            'selectables' => [
                Families::class => ['official-messages'],
            ],
            'deletePermissions' => [
                Family::class => 'families',
                FamilyLevel::class => 'families-level',
            ],
        ]);
    }
}
