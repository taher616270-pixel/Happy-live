<?php

declare(strict_types=1);

namespace Modules\Profile\PersonalData\Services;

use App\Models\User;
use App\Support\Avatar;

/**
 * What the details screen ("tell us about yourself") still lacks of a person, by the names the app knows: the name, the photo, the date of
 * birth, the gender (until a sign-up call has named it) and the country (unless the panel lets a new account go on without one).
 * The base asks nothing itself; the profile registers this with FirstInfo.
 */
final class FirstInfoMissing
{
    /** @return list<string> */
    public static function of(User $user): array
    {
        $missing = [];
        if (trim((string) $user->name) === '') {
            $missing[] = 'name';
        }
        if (Avatar::of($user) === null) {
            $missing[] = 'photo';
        }
        if (trim((string) ($user->profile?->birthday ?? '')) === '') {
            $missing[] = 'birthday';
        }
        $attributes = $user->getAttributes();
        if (array_key_exists('gender_chosen', $attributes) && ! (bool) $attributes['gender_chosen']) {
            $missing[] = 'gender';
        }
        if ((int) $user->country_id <= 0 && ! CountryMode::optional()) {
            $missing[] = 'country';
        }

        return $missing;
    }
}
