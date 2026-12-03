<?php

namespace Modules\Profile\Providers;

use App\Support\UserPayload;
use Illuminate\Support\ServiceProvider;
use Modules\Profile\PersonalData\Providers\PersonalDataServiceProvider;
use Modules\Profile\Social\Providers\SocialServiceProvider;
use Modules\Profile\Support\ProfileFields;
use Modules\Profile\Uid\Providers\UserUidServiceProvider;

/**
 * The profile feature (slug `profile`).
 *
 * What it plugs into the base: the routes of the profile screen, and the `extensions`
 * key of the signed-in user's own answer (the fields the other features add to a profile). A server without it never loads this
 * provider: the base has no profile endpoints and its answers carry no `extensions`.
 */
class ProfileServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        foreach ([PersonalDataServiceProvider::class, SocialServiceProvider::class, UserUidServiceProvider::class] as $part) {
            $this->app->register($part);
        }
    }

    public function boot(): void
    {
        $this->loadJsonTranslationsFrom(module_path('Profile', 'Resources/lang'));
        $this->loadTranslationsFrom(module_path('Profile', 'Resources/lang'), 'profile');
        $this->loadViewsFrom(module_path('Profile', 'Resources/views'), 'profile');
        // the fields of this feature on the app's edit-my-profile call (the base writes the name): the same checks and the same refusal shape
        \Modules\Profile\Support\ProfileParts::editRequest(
            [
                'rules' => fn (\App\Models\User $me, \Illuminate\Http\Request $request): array => [
                    'bio' => ['nullable'],
                    'image' => ['nullable'], 'old_multi_image' => ['nullable'], 'new_multi_image' => ['nullable'],
                    'delete_multi_image' => ['nullable', 'array'], 'delete_multi_image.*' => ['integer'],
                ],
                'save' => fn (\App\Models\User $me, array $validated, \Illuminate\Http\Request $request) => app(\Modules\Profile\Services\ProfileService::class)->updateProfile($request),
                'checks' => fn (\App\Models\User $me, \Illuminate\Http\Request $request): array => [
                    'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif', new \App\Rules\ImageSizeRule()],
                ],
            ],
            \Modules\Profile\PersonalData\Providers\PersonalDataServiceProvider::editRequest(),
        );
        // a photo added to the user's own gallery (scope profile) is an activity a counting feature may count
        \App\Events\Users\UserActivity::registerKind('images', 'images', 'profile');
        $this->loadMigrationsFrom(module_path('Profile', 'Database/Migrations'));
        // five reports a minute per person, counted apart from every other throttle
        \Illuminate\Support\Facades\RateLimiter::for('profile-report', fn (\Illuminate\Http\Request $request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(5)->by('profile-report:' . ($request->user()?->id ?? $request->ip())));
        $this->commands([\Modules\Profile\Console\MoveUploadsToAvatars::class, \Modules\Profile\Console\DropDeadTables::class, \Modules\Profile\Console\FirstInfoReport::class]);

        // the user's profile row: the relation, its creation with the user and its removal with a hard delete live with this feature
        \App\Models\User::resolveRelationUsing('profile', fn (\App\Models\User $user) => $user->hasOne(\Modules\Profile\Entities\Profile::class, 'user_id')->chaperone());
        \Illuminate\Support\Facades\Event::listen(\App\Events\Users\UserCreated::class, \Modules\Profile\Listeners\CreateProfileRowOfNewUser::class);
        \Illuminate\Support\Facades\Event::listen(\App\Events\Users\UserDeleting::class, \Modules\Profile\Listeners\DeleteProfileRowOfRemovedUser::class);

        // the VIP privileges this feature reads (the list of a VIP level is built from what the installed features register; nothing here names VIP, and
        // without VIP the registration is never read): the visitor's hide-visits (Social/Services/EloquentProfileVisits), hide-country (the country
        // shown on a profile, PersonalData/Support/CountryResourceParts) and the animated profile picture (ProfileAvatarStore, ProfileService)
        // The texts are asked for once everything has booted: a __() inside boot() makes the translator keep the Arabic it knows at that moment,
        // before the base has added the JSON folders of the other features, and the texts of every feature then come out in English.
        $this->app->booted(function (): void {
            foreach ([
                '19' => ['hide_visits', ['payload' => 'hide_visits', 'card_flag' => 'visit_hidden', 'user_switch' => true]],
                '13' => ['hide_country', ['payload' => 'hide_country', 'card_flag' => 'country_hidden', 'user_switch' => true]],
                '22' => ['animated_avatar', ['card_flag' => 'vip_upload_gif', 'user_switch' => true]],
            ] as $kind => [$key, $extra]) {
                \App\Admin\Support\PanelSlots::register('vip.privileges', $kind, 'profile', [
                    'mode' => 'switch',
                    'name' => "profile::vip.{$key}",
                    'description' => "profile::vip.{$key}_page",
                ] + $extra);
            }
        });

        // the table the avatar commands (letter-avatar:backfill, images:optimize) read the users' pictures from
        \App\Admin\Support\PanelSlots::register('user_avatar.model', 'model', 'profile', ['model' => \Modules\Profile\Entities\Profile::class]);

        // the cover pictures of a user (profile_gallaries): the relation, and the covers on the panel's user forms and user page
        \App\Models\User::resolveRelationUsing('images', fn (\App\Models\User $user) => $user->hasMany(\Modules\Profile\Entities\ProfileGallary::class, 'user_id'));
        // the covers on the panel's user form: the pictures the user has, each with a remove button (removed by id), and a field to add more, drawn with the kit's file field; not columns, so the form ignores them and they are written on save
        \App\Admin\Support\PanelSlots::register('users.form_field', 'cover_photos', 'profile', [
            'apply' => function (\Encore\Admin\Form $form, string $screen): void {
                $form->ignore(['cover_files', 'delete_cover']);
                $form->html(fn () => \Modules\Profile\Support\CoverPhotos::formField($this));
                $form->saved(function (\Encore\Admin\Form $saved) use ($screen): void {
                    $user = $saved->model();
                    \Modules\Profile\Services\CoverGallery::remove($user, array_keys((array) request()->input('delete_cover', [])));
                    if (request()->hasFile('cover_files')) {
                        $files = (array) request()->file('cover_files');
                        // the portal screen is open to agency owners and BDs, not staff only: there an animated cover is the VIP privilege (22) of the user it goes to
                        if ($screen === 'portal-users') {
                            $files = array_values(array_filter($files, fn ($f) => !($f instanceof \Illuminate\Http\UploadedFile) || !\Modules\Profile\Support\AnimatedPicture::refusedFile($user, $f)));
                        }
                        \Modules\Profile\Services\CoverGallery::add($user, $files);
                    }
                });
            },
            'screens' => ['users', 'portal-users'],
            'order' => 6,
            'section' => 'profile',
        ]);
        // all the cover pictures of the user, newest first, are the banner behind the avatar on the panel's user page (a carousel; `url` keeps an
        // older base drawing the newest one)
        \App\Admin\Support\PanelSlots::register('profile.cover', 'cover', 'profile', [
            'urls' => fn (\App\Models\User $user): array => \Modules\Profile\Support\CoverPhotos::all($user),
            'url' => fn (\App\Models\User $user): ?string => \Modules\Profile\Support\CoverPhotos::all($user)[0] ?? null,
            'order' => 10,
            'screens' => ['profile', 'portal-profile'],
            'preload' => fn ($query) => $query->with('images'),
        ]);

        // the Profile tab of Account Settings: the cover a person without cover photos is shown; the app reads its link with its settings
        \App\Admin\Support\PanelSlots::register('account_settings.tab', 'profile', 'profile', [
            'label' => 'Profile page',
            'icon' => 'fa-user',
            'view' => 'profile::settings.profile',
            'view_data' => [],
            'order' => 10,
            'permission' => 'profile.browse-profile-settings',
            'visible' => fn (): bool => (bool) \App\Services\AppFeatureService::isEnable('profile'),
        ]);
        UserPayload::extend('app_settings', 'profile', fn (): array => ['profile_default_cover' => \Modules\Profile\Support\DefaultCover::url()]);

        // the user page (profile_v2) loads the profile row with the user
        \App\Support\UserInfoSections::relations('profile_v2', 'profile', ['profile']);
        \App\Support\UserInfoSections::relations('my_data', 'profile', ['images']);
        \App\Support\UserInfoSections::relations('profile_data', 'profile', ['images']);

        // the picture on the profile row: a photo posted with a user form, the letter picture of a user with a name and none, the picture a
        // sign-up brings (FeatureCalls profile.store_avatar),
        \App\Models\User::saving(fn (\App\Models\User $user) => \Modules\Profile\Services\ProfilePicture::storePostedPhoto($user));
        \App\Models\User::saved(fn (\App\Models\User $user) => \Modules\Profile\Services\ProfilePicture::ensureLetter($user));
        \App\Support\FeatureCalls::register('profile.store_avatar', 'profile', fn (array $fields, \App\Models\User $user) => app(\Modules\Profile\Services\ProfileAvatarStore::class)->store($fields, [], $user));
        // the profile photo field of the panel's user forms (a photo posted as `photo` is stored by ProfilePicture on saving)
        \App\Admin\Support\PanelSlots::register('users.form_field', 'photo', 'profile', [
            'apply' => function (\Encore\Admin\Form $form, string $screen): void {
                $form->image('photo', __('Profile photo'))->help(__('PNG or JPG. The current photo stays when none is chosen.'))
                    ->customFormat(fn () => getImagePath(\App\Support\Avatar::of($form->model())));
            },
            'screens' => ['users', 'portal-users'],
            'order' => 5,
            'section' => 'media',
        ]);
        \App\Admin\Support\PanelSlots::register('users.form_field', 'avatar', 'profile', [
            'apply' => function (\Encore\Admin\Form $form, string $screen): void {
                $form->image('profile.avatar', __('Profile photo'));
            },
            'screens' => ['shared-users'],
            'order' => 5,
            'section' => 'media',
        ]);

        // the bio on the panel's user page (a row of the general information) and its field on the user forms; the base page names neither
        \App\Admin\Support\PanelSlots::register(\App\Admin\Support\ProfileFacts::FACT, 'bio', 'profile', [
            'label' => fn (): string => __('bio'),
            'value' => fn (\App\Models\User $user): ?string => $user->bio,
            'kind' => 'long',
            'order' => 10,
            'preload' => fn ($query) => \App\Support\UserColumns::ensure($query, 'bio'),
        ]);
        \App\Admin\Support\PanelSlots::register('users.form_field', 'bio', 'profile', [
            'apply' => function (\Encore\Admin\Form $form, string $screen): void {
                $form->textarea('bio', __('bio'))->rows(3)->rules(['nullable', 'string', 'max:2000']);
            },
            'screens' => ['users', 'portal-users', 'shared-users'],
            'order' => 20,
            'section' => 'identity',
        ]);

        // what the profile adds to the user answers: its own card, the extra pictures, and the parts of the other folders (the country, the follow numbers)
        \Modules\Profile\Support\ProfileParts::screens(
            [
                // a user found by the app's search carries the profile card (the picture among it)
                'search_user' => fn ($user): array => ['profile' => new \App\Http\Resources\Api\V1\ProfileResource(@$user->profile)],
                // the `profile` card of the user answers (the base's resources do not name it): the signed-in user's own, a user's, the search card
                'user_v1' => fn ($user): array => ['profile' => new \App\Http\Resources\Api\V1\ProfileResource($user->profile)],
                'user_v2' => fn ($user): array => ['profile' => new \App\Http\Resources\Api\V1\ProfileResource(@$user->profile)],
                'user_search_v1' => fn ($user): array => ['profile' => new \Modules\Profile\Http\Resources\ProfileResourceSerche(@$user->profile)],
                // the picture inside the small user cards (the base's mini and short user resources do not name the `profile` key)
                'mini_user' => fn ($user): array => ['profile' => ['image' => \App\Support\Avatar::of($user) ?: '']],
                'short_user' => fn ($user): array => ['profile' => ['image' => \App\Support\Avatar::of($user) ?: '']],
                // the day the user joined (the day his account was made), on the profile card the apps read
                'profile_card' => fn ($profile): array => ['joined_at' => $profile->user?->created_at?->format('Y-m-d')],
                // the signed-in user's own answer carries the fields the other features put on a profile, as that user sees them
                'my_data' => fn ($user): array => [
                    'profile' => $user->profile ? new \App\Http\Resources\Api\V1\ProfileResource($user->profile) : null,
                    'extensions' => ProfileFields::forUser($user, (int) $user->getKey()),
                ],
            ],
            \Modules\Profile\Support\UserResourceParts::screens(),
            \Modules\Profile\PersonalData\Support\CountryResourceParts::screens(),
            \Modules\Profile\PersonalData\Providers\PersonalDataServiceProvider::screens(),
            \Modules\Profile\Social\Support\UserPayloadParts::screens(),
        );

        // the picture of a user (what the base's cards, lists, pushes and answers show): the path as profiles.avatar stores it
        UserPayload::register('avatar', 'profile', fn ($user): ?string => $user->profile?->avatar, fn ($query) => $query->with('profile'));
    }
}
