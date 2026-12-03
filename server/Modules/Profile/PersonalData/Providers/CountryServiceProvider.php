<?php

declare(strict_types=1);

namespace Modules\Profile\PersonalData\Providers;

use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Support\ServiceProvider;
use Modules\Profile\PersonalData\Events\CountryChanged;
use Modules\Profile\PersonalData\Services\CountryOfUsers;
use Modules\Profile\PersonalData\Services\NewAccountCountry;

/**
 * The country part of the profile (its list of countries, flags and panel places): its own list of countries, the country a new account gets (optional), who lives in
 * which country by ISO (for the regions), and the country-changed event. The base and the other features never read its table.
 */
class CountryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(module_path('Profile', 'Config/country.php'), 'profile.country');
        $this->app->bind(\Modules\Profile\PersonalData\Contracts\CountryCatalog::class, \Modules\Profile\PersonalData\Services\EloquentCountryCatalog::class);
    }

    public function boot(): void
    {
        // admin_positions records the Countries page rows as its own when its migration runs after the profile's take-over: take them back at the end of every migrate run (up, not rollback and not --pretend: those write nothing)
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Database\Events\MigrationsEnded::class, fn (\Illuminate\Database\Events\MigrationsEnded $e) => $e->method === 'up' && ! ($e->options['pretend'] ?? false) ? \Modules\Profile\PersonalData\Services\CountriesPageOwnership::claim() : null);

        // the permissions of the change-country request screens (the screens are gone) are removed from an install that still holds them
        \App\Support\FeatureRegistrations::retiredPermissions('profile', ['browse-change-country-request', 'status-switch-change-country-request', 'history-switch-change-country-request', 'all-status-switch-change-country-request']);

        // the country a sign-up gives the new account: asked by the sign-in methods that create accounts (fields: iso, phone)
        UserPayload::extend('new_account_fields', 'profile', fn (array $fields): array => app(NewAccountCountry::class)->fieldsFor($fields));

        // the country model by key: what the payment gateways ask about the paying country (they name no profile class)
        \App\Support\FeatureModels::register('country', \Modules\Profile\PersonalData\Entities\Country::class);

        // the name and the flag of countries by id (what a ledger row or a card prints of a country): [id => ['name' => ..., 'flag' => ...]], like regions.names
        // the enabled countries in the same shape, by English name: the platform header's country picker
        \App\Support\FeatureCalls::register('countries.enabled', 'profile', fn () => ($catalog = app(\Modules\Profile\PersonalData\Contracts\CountryCatalog::class))->enabled()->mapWithKeys(fn ($c) => [(int) $c->id => ['name' => $catalog->nameOf($c), 'flag' => (string) ($c->flag ?: '')]])->all());
        \App\Support\FeatureCalls::register('countries.names', 'profile', fn (array $ids) => app(\Modules\Profile\PersonalData\Services\CountryNames::class)->of($ids));

        // who lives in which country, by ISO: what the regions ask about the players of their area
        UserPayload::register('country_of_users', 'profile', fn ($subject, $resource, array $ctx): array => app(CountryOfUsers::class)->iso((array) ($ctx['ids'] ?? [])));

        // the Send page is the customer_service add-on's: the audiences below are offered to it only when it is installed (nothing here names it otherwise)
        if (class_exists(\Modules\CustomerService\Support\OfficialMessageAudiences::class) && \Nwidart\Modules\Facades\Module::isEnabled('CustomerService')) {
            // "users of a country" as an audience of an official message (the sender's scope still applies)
            \Modules\CustomerService\Support\OfficialMessageAudiences::register('users_country', 'profile', fn (array $f) => \Modules\CustomerService\Support\OfficialMessageAudiences::scoped(User::query(), $f)->pluck('id')->toArray());
            // the ways a message is addressed BY COUNTRY: the picked countries, the countries of the sender's area, the sender's own. The picked
            // ids select WITHIN the sender scope (withinScope), never replace it; the base only knows ids / logout / all
            $audiences = \Modules\CustomerService\Support\OfficialMessageAudiences::class;
            foreach ([
                'country' => fn (array $f): array => $f['feature_ids'] ?? [],
                'area_country' => fn (array $f): array => $f['area_ids'] ?? [],
                'your_country' => fn (array $f): array => [$f['admin_area_id'] ?? 0],
            ] as $name => $requested) {
                $audiences::registerSubFeature($name, 'profile', fn ($query, array $f) => $query->whereIn(
                    'country_id',
                    $audiences::withinScope($requested($f), $f['scope'] ?? $audiences::REACHES_NOBODY)
                ), $name === 'country');
            }
            \App\Admin\Support\PanelSlots::register(\Modules\CustomerService\Admin\Support\OfficialMessageForm::AUDIENCE, 'users_country', 'profile', [
                'label' => 'Users in Specific Country',
                'order' => 32,
                'single' => function (\Encore\Admin\Form $form, \Closure $field, array $ctx) {
                    $form->select($field('sub_feature', 'users_country'), __('users scope'))->options(['country' => __('Users in Specific Country')])->default('country')
                        ->when('country', function (\Encore\Admin\Form $form) use ($field) {
                            $form->select($field('feature_ids', 'users_country'), __('users country'))
                                ->options('/api/search/countries')
                                ->ajax('/api/search/countries', 'id', 'name');
                        });
                },
                'manager' => function (\Encore\Admin\Form $form, \Closure $field, array $ctx) {
                    $form->select($field('sub_feature', 'users_country'), __('users scope'))->options(['country' => __('Users in Specific Country')])->default('country')
                        ->when('country', function (\Encore\Admin\Form $form) use ($field, $ctx) {
                            $form->select($field('feature_ids', 'users_country'), __('users country'))->options(($ctx['areas'])());
                        });
                },
            ]);
        }

        // a country as the apps read it (id, name in the reader's language, flag, language, phone code, iso): what the user cards and the countries endpoint print
        UserPayload::register('country', 'profile', fn ($country) => new \Modules\Profile\PersonalData\Http\Resources\CountryResource($country));

        // the country card the user answers carry (id, iso, name in the reader's language, flag, phone code...): null for a user with none
        UserPayload::register('user_country_card', 'profile', fn ($country) => \Modules\Profile\PersonalData\Entities\Country::forApi($country));

        // where the app says the user is, on every presence ping
        // a side note of the ping: if it fails it is reported and the call (my-data) goes on
        \App\Support\PresenceUpdates::register('profile', function (User $user, \Illuminate\Http\Request $request): void {
            try {
                app(\Modules\Profile\PersonalData\Services\PresenceLocation::class)->apply($user, $request);
            } catch (\Throwable $e) {
                report($e);
            }
        });

        $this->registerPanelPlaces();
        $this->registerWhatTheBaseDoesNotHold();

        // country.changed
        User::updated(function (User $user): void {
            if ($user->wasChanged('country_id')) {
                $from = $user->getOriginal('country_id');
                $to = $user->country_id;
                event(new CountryChanged((int) $user->id, $from ? (int) $from : null, $to ? (int) $to : null));
            }
        });
    }

    /** The user's country relation, its flag and language, the option lists, the flag library, the country names' translations. */
    private function registerWhatTheBaseDoesNotHold(): void
    {
        \Encore\Admin\Form::extend('countrySelect', \Modules\Profile\PersonalData\Admin\Fields\CountrySelect::class);
        \Encore\Admin\Form::extend('countryFlag', \Modules\Profile\PersonalData\Admin\Fields\FlagImage::class);

        User::resolveRelationUsing('country', fn (User $user) => $user->belongsTo(\Modules\Profile\PersonalData\Entities\Country::class, 'country_id')->select('id', 'name', 'flag', 'language', 'e_name', 'phone_code', 'iso', 'iso_numeric', 'currency_numeric', 'translations'));
        \App\Support\UserExtensions::attribute('flag', function (User $user) {
            if (User::$withoutAppends) {
                return null;
            }

            return @$user->country()->first()->flag ?: '';
        }, 'profile');
        \App\Support\UserExtensions::attribute('lang', function (User $user) {
            if (User::$withoutAppends) {
                return null;
            }

            return @$user->country()->language ?: 'en';
        }, 'profile');

        foreach (['my_data', 'profile_data'] as $screen) {
            \App\Support\UserInfoSections::relations($screen, 'profile', ['country']);
        }

        // the country list of a select (ids: only those, with_none: a "no country" choice first) and the name of a user's country, for the panel's screens
        UserPayload::register('scoped_area_options', 'profile', function ($subject, $resource, array $ctx): array {
            $catalog = app(\Modules\Profile\PersonalData\Contracts\CountryCatalog::class);
            $ids = array_values(array_filter((array) ($ctx['ids'] ?? []), fn ($id) => $id !== null && $id !== ''));
            $options = \Modules\Profile\PersonalData\Entities\Country::query()->when($ids !== [], fn ($q) => $q->whereIn('id', $ids))->get()
                ->mapWithKeys(fn ($c) => [$c->id => $catalog->nameOf($c)])->sort()->all();

            return ! empty($ctx['with_none']) ? [null => __('no country')] + $options : $options;
        });
        // what a user card of the panel draws of the user's country (the flag): the lists ask for it by this key, so the base names no relation
        $preloadCountry = function ($query): void {
            \App\Support\UserColumns::ensure($query, 'country_id');
            $query->with('country');
        };
        UserPayload::register('user_card', 'profile', fn ($user) => null, $preloadCountry);

        // the country in the header of the profile pages, and its field in the admin's quick edit (the base's own fields come around it)
        \App\Admin\Support\PanelSlots::register(\App\Admin\Support\ProfileFacts::META, 'country', 'profile', [
            'icon' => ['profile' => 'fa fa-globe', '*' => 'fa fa-map-marker'],
            'value' => fn (User $user): ?string => $user->country ? $user->country->transName() : null,
            'order' => 20,
            'preload' => $preloadCountry,
        ]);

        \App\Support\PublicAssetPaths::register('profile', '~^images/(flags/[A-Za-z0-9_-]+\.svg|profile-default-cover\.jpg)$~D');
        \App\Support\I18n\TranslatableRegistry::writer('countries', 'translations', function (int $id, string $language, string $text): void {
            $country = \Modules\Profile\PersonalData\Entities\Country::query()->find($id);
            if ($country === null) {
                return;
            }
            $names = (array) $country->translations;
            if ($text === '') {
                unset($names[$language]);   // an emptied translation: the country answers in the default language again
            } else {
                $names[$language] = $text;
            }
            $country->translations = $names;
            $country->save();
        });
        \App\Admin\Support\HandleActionRegistry::register('profile', [
            'actions' => [\Modules\Profile\PersonalData\Admin\Actions\DeleteCountryAction::class => ['models' => [\Modules\Profile\PersonalData\Entities\Country::class], 'permissions' => ['delete-country']]],
            'deletePermissions' => [\Modules\Profile\PersonalData\Entities\Country::class => 'country'],
        ]);
    }

    /** What the panel's user lists and forms show of a user's country: the base draws none of it, the places below are filled here. */
    private function registerPanelPlaces(): void
    {
        $catalog = fn () => app(\Modules\Profile\PersonalData\Contracts\CountryCatalog::class);

        // country settings: a tab of the base's Account Settings page
        \App\Admin\Support\PanelSlots::register('account_settings.tab', 'country', 'profile', [
            'label' => 'Country settings',
            'icon' => 'fa-globe',
            'view' => 'profile::country.countryMode',
            'view_data' => [],
            'order' => 20,
            'permission' => 'profile.browse-country-settings',
            'visible' => fn (): bool => (bool) \App\Services\AppFeatureService::isEnable('profile'),
        ]);

        // the filter of the users list
        \App\Admin\Support\PanelSlots::register('users.filter', 'country', 'profile', [
            'kind' => 'select',
            'column' => 'country_id',
            'label' => 'Country',
            'options' => fn (): array => $catalog()->enabled()->mapWithKeys(fn ($c) => [$c->id => $catalog()->nameOf($c)])->sort()->all(),
            'grids' => ['users'],
        ]);

        // the country field of the users forms (admin users and the shared lists), after the base's own fields
        \App\Admin\Support\PanelSlots::register('users.form_field', 'country', 'profile', [
            'apply' => function (\Encore\Admin\Form $form, string $screen): void {
                $form->countrySelect('country_id', trans('country'));
            },
            'screens' => ['users', 'shared-users'],
            'order' => 10,
        ]);

        // the flag beside the user's name on the panel's user cards (the base prints none); the same picture and title the cards always had
        // the memo lives in the request's attribute bag, not in a closure: under Octane the closure outlives the request
        $memo = fn (): \Symfony\Component\HttpFoundation\ParameterBag => request()->attributes;
        \App\Admin\Support\PanelSlots::register('user.card_marker', 'country', 'profile', [
            'marker' => function (User $user) use ($catalog, $memo): ?array {
                $country = $user->relationLoaded('country') ? $user->country : null;
                if ($country === null && $user->country_id) {
                    $key = 'profile.country_flag.' . (int) $user->country_id;
                    if (! $memo()->has($key)) {
                        $memo()->set($key, $catalog()->find((int) $user->country_id) ?: false);
                    }
                    $country = $memo()->get($key) ?: null;
                }
                if (empty($country?->flag)) {
                    return null;
                }

                return [
                    'src' => (string) (getImagePath($country->flag) ?? ''),
                    'title' => $catalog()->nameOf($country),
                ];
            },
        ]);


        // the column of the users list, next to the user's name
        \App\Admin\Support\UserGridColumns::register('country_id', 'profile', 'Country', function () use ($catalog, $memo) {
            $id = (int) $this->country_id;
            if ($id === 0) {
                return '';
            }
            $key = 'profile.country_name.' . $id;
            if (! $memo()->has($key)) {
                $country = $catalog()->find($id);
                $memo()->set($key, $country ? e($catalog()->nameOf($country)) : '');
            }

            return $memo()->get($key);
        }, null, ['users'], 25, null, 'name');
    }
}
