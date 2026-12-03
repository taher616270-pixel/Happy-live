<?php

declare(strict_types=1);

namespace Modules\Profile\PersonalData\Services;

use Modules\Profile\Entities\Profile;
use App\Models\User;
use Modules\Profile\PersonalData\Rules\AtLeast18;

/** Writes the personal data of a profile (the date of birth; the gender is a column of the user) and the user's country unless auto mode locked it. */
final class PersonalDataWriter
{
    public const FIELDS = ['birthday', 'country'];

    /** @param array<string,mixed> $data */
    public function save(User $user, array $data): void
    {
        // the country of the user (a column of the user): ignored when auto mode locked it
        if (! empty($data['country_id']) && ! CountryMode::lockedFor($user)) {
            $user->update(['country_id' => $data['country_id']]);
        }

        $data = array_intersect_key($data, array_flip(self::FIELDS));
        if ($data === []) {
            return;
        }
        if (! empty($data['birthday'])) {
            // only a real Y-m-d date of someone who is 18 is stored (the app may type Arabic digits); the last line before the column, so no other caller can put '-30 years' or 0000-00-00 there
            $stored = is_string($data['birthday']) ? AtLeast18::storable($data['birthday']) : null;
            if ($stored === null) {
                throw new \App\Exceptions\CValidationException(__('Please select your date of birth'));
            }
            $data['birthday'] = $stored;
        }

        $profile = Profile::query()->firstOrNew(['user_id' => $user->id]);
        $profile->fill($data);
        $profile->save();
    }
}
