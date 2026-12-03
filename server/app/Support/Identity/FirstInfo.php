<?php

declare(strict_types=1);

namespace App\Support\Identity;

use App\Models\User;
use App\Support\FeatureSwitch;

/**
 * The details a person gives on the way in ("tell us about yourself") belong to the features that ask for them (the profile), not to the base:
 * the base asks for nothing itself. Every feature that wants something at first entry registers:
 *
 *   FirstInfo::register('my_feature', fn (User $user): array => ['birthday', 'country']);   // from the feature's service provider
 *
 * the closure answers the names of the fields THIS feature still lacks for the user (an empty list when none). Any number of features may
 * register (the answers are joined, a shared name once); a feature that is closed is not asked. The base never learns what the fields are, it
 * passes the names on to the app. The same owner again replaces quietly. With no feature registered nothing is ever missing: the person
 * goes straight in.
 *
 * A person must give the details (the screen cannot be skipped: `needs_info`) whenever anything is missing, whatever the first-login flag says
 * (every account has an age and a gender, however it was made); the flag only decides whether sign-in lowers it.
 * Two readers, two failure rules:
 *  - SHOWING (missing, answer: my-data, the sign-in replies): a feature that throws is reported and left out, nobody is held by a bug;
 *  - LOWERING the flag (stillMissing: sign-in, profile/update): a feature that throws counts as "still missing", so the flag stays up (fail
 *    closed: a failure never lets someone past the details it could not check).
 */
final class FirstInfo
{
    /** @var array<string,\Closure> owner => what that feature still lacks for a user */
    private static array $checks = [];

    /** @param \Closure(User): array<int,string> $missing */
    public static function register(string $owner, \Closure $missing): void
    {
        self::$checks[$owner] = $missing;
    }

    /** tests only */
    public static function flush(): void
    {
        self::$checks = [];
    }

    /** @return list<string> the names of what the features say is missing; a feature that throws is reported and left out */
    public static function missing(User $user): array
    {
        return self::collect($user)[0];
    }

    /** whether the flag must stay up: something is missing, or a feature could not say (fail closed) */
    public static function stillMissing(User $user): bool
    {
        [$missing, $failed] = self::collect($user);

        return $missing !== [] || $failed;
    }

    /**
     * The keys the answers carry so the app can decide: `needs_info` (something missing: the screen cannot be skipped),
     * `is_first` (the old key, the same value) and `missing_info` (the names, empty when none).
     *
     * @return array{is_first:bool,needs_info:bool,missing_info:list<string>}
     */
    public static function answer(User $user): array
    {
        $missing = self::missing($user);

        return ['is_first' => $missing !== [], 'needs_info' => $missing !== [], 'missing_info' => $missing];
    }

    /** @return array{0:list<string>,1:bool} the names, and whether a feature failed */
    private static function collect(User $user): array
    {
        $missing = [];
        $failed = false;
        foreach (self::$checks as $owner => $check) {
            if (! FeatureSwitch::ownerOn((string) $owner)) {
                continue;
            }
            try {
                $fromFeature = $check($user);
            } catch (\Throwable $e) {
                report($e);
                $failed = true;

                continue;
            }
            foreach (is_array($fromFeature) ? $fromFeature : [] as $field) {
                if (is_string($field) && $field !== '' && ! in_array($field, $missing, true)) {
                    $missing[] = $field;
                }
            }
        }

        return [$missing, $failed];
    }
}
