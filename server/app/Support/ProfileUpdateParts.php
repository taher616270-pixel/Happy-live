<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;

/**
 * profile.rules: how a FEATURE adds its own fields to the app's "edit my profile" request without the request naming the feature: the
 * rules that judge them, and what is done with them once the base's own fields are written.
 *
 *   ProfileUpdateParts::register('some_feature',
 *       rules: fn (User $me, Request $request): array => ['handle' => ['nullable', 'string', 'max:30', Rule::unique('handles')->ignore($me->id, 'user_id')]],
 *       save: fn (User $me, array $validated): void => Handle::updateOrCreate(['user_id' => $me->id], ['value' => $validated['handle']]));
 *
 * Rules:
 *  - rules() answers Laravel validation rules keyed by the request field; they are merged into the request's own rules, and a field the
 *    base's request judges itself, or another owner already judges, is a LogicException when the request is built (never a silent override);
 *  - save() runs after the base's own fields are written, with ONLY the validated fields of that owner's rules that the request carried,
 *    and not at all when it carried none; it runs inside the request, its exception reaches the caller (the profile answer is a failure);
 *  - an owner is registered once: the same owner again replaces quietly (a provider booting twice in one process);
 *  - a feature that is not installed registers nothing: the request is exactly the base's.
 */
final class ProfileUpdateParts
{
    /** @var array<string,array{rules:Closure,save:?Closure,checks:?Closure}> */
    private static array $parts = [];

    /**
     * @param Closure(User, Request): array<string, mixed> $rules
     * @param (Closure(User, array<string, mixed>, Request): void)|null $save
     * @param (Closure(User, Request): array<string, mixed>)|null $checks rules answered in the profile's own refusal shape, judged before anything is written
     */
    public static function register(string $owner, Closure $rules, ?Closure $save = null, ?Closure $checks = null): void
    {
        self::$parts[$owner] = ['rules' => $rules, 'save' => $save, 'checks' => $checks];
    }

    /**
     * The features' checks, merged.
     *
     * @return array<string, mixed>
     */
    public static function checks(User $me, Request $request): array
    {
        $out = [];
        foreach (self::$parts as $owner => $part) {
            if ($part['checks'] === null || ! \App\Support\FeatureSwitch::ownerOn((string) $owner)) {
                continue;
            }
            foreach (($part['checks'])($me, $request) as $field => $rules) {
                if (isset($out[$field])) {
                    throw new \LogicException("profile check '{$field}' of '{$owner}' is already judged by another owner");
                }
                $out[$field] = $rules;
            }
        }

        return $out;
    }

    /**
     * The features' rules, to be merged into the request's own.
     *
     * @param array<string, mixed> $baseRules the fields the base's request already judges
     * @return array<string, mixed>
     */
    public static function rules(User $me, Request $request, array $baseRules = []): array
    {
        $out = [];
        $owners = [];
        foreach (self::$parts as $owner => $part) {
            if (! \App\Support\FeatureSwitch::ownerOn((string) $owner)) {
                continue;
            }
            foreach (($part['rules'])($me, $request) as $field => $rules) {
                if (array_key_exists($field, $baseRules) || isset($owners[$field])) {
                    throw new \LogicException("profile field '{$field}' of '{$owner}' is already judged by " . (isset($owners[$field]) ? "'{$owners[$field]}'" : 'the base'));
                }
                $owners[$field] = $owner;
                $out[$field] = $rules;
            }
        }

        return $out;
    }

    /**
     * Hand each feature the validated fields it judged, after the base wrote its own.
     *
     * @param array<string, mixed> $validated everything the request validated
     */
    public static function saved(User $me, Request $request, array $validated): void
    {
        foreach (self::$parts as $owner => $part) {
            if ($part['save'] === null || ! \App\Support\FeatureSwitch::ownerOn((string) $owner)) {
                continue;
            }
            $mine = array_intersect_key($validated, ($part['rules'])($me, $request));
            if ($mine !== []) {
                ($part['save'])($me, $mine, $request);
            }
        }
    }

    /** tests only */
    public static function flush(): void
    {
        self::$parts = [];
    }
}
