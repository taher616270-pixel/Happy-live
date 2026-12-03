<?php

namespace Modules\Profile\PersonalData\Support;

use App\Models\User;
use Modules\Profile\PersonalData\Contracts\CountryCatalog;
use Modules\Profile\PersonalData\Entities\Country;
use Modules\Profile\PersonalData\Services\CountryMode;
use App\Support\FeatureCalls;

/**
 * The country keys of the user answers (country, have_country, lang, country_name, country_id), moved as they were from the base resources: the same
 * names, shape and values. A user who wears the hide-country privilege shows an empty country (`vip.privilege_has` 13: he holds it
 * and has not switched it off; nobody answering means nobody hides).
 */
final class CountryResourceParts
{
    /** what the app needs to know of the country mode: `country_required` (auto mode and none yet: the user must pick one) and `country_locked` (auto mode and set: it cannot be edited) */
    private static function mode(User $user): array
    {
        return ['country_required' => CountryMode::requiredFor($user), 'country_locked' => CountryMode::lockedFor($user)];
    }

    /** screen => the keys it adds (ProfileParts registers them with the other parts of the profile) */
    public static function screens(): array
    {
        $country = fn (User $user, ?object $resource, mixed $none): mixed => FeatureCalls::call('vip.privilege_has', false, $user, 13)
            ? (object) []
            : (Country::forApi($user->country) ?? $none);

        return [
            'user_v1' => fn (User $user, ?object $resource): array => [
                'lang' => $user->lang,
                'country' => $country($user, $resource, (object) []),
                'have_country' => ! is_null($user->country),
            ] + self::mode($user),
            'user_v2' => fn (User $user, ?object $resource): array => [
                'lang' => @$user->lang,
                'country' => $country($user, $resource, (object) []),
                'have_country' => $user->country != null,
            ] + self::mode($user),
            'user_search_v1' => fn (User $user, ?object $resource): array => [
                'country' => $country($user, $resource, (object) []),
            ],
            'online_user' => fn (User $user, ?object $resource): array => [
                'country' => $country($user, $resource, null),
            ],
            'show_user' => fn (User $user): array => [
                'country_id' => @$user->country_id ?? 0,
            ],
            'my_data' => fn (User $user): array => [
                'country_name' => $user->country ? app(CountryCatalog::class)->nameOf($user->country) : '',
                'country' => $user->country ? [
                    'id' => $user->country->id,
                    'name' => $user->country->transName() ?? $user->country->name,
                    'flag' => $user->country->flag,
                    'language' => $user->country->language,
                    'e_name' => $user->country->transName(),   // the old key, same text as `name`: the app's country model still reads it
                    'phone_code' => $user->country->phone_code,
                    'iso' => substr($user->country->iso, 0, 2),
                ] : null,
            ] + self::mode($user),
        ];
    }
}
