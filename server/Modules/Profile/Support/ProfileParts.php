<?php

declare(strict_types=1);

namespace Modules\Profile\Support;

use App\Models\User;
use App\Support\ProfileUpdateParts;
use App\Support\UserPayload;
use Closure;
use Illuminate\Http\Request;

/**
 * The profile is one owner on two base registries that keep one entry per owner (the app's edit-profile request, and the extras of each
 * user answer): the folders of the profile hand their pieces here, and each registry gets ONE entry that runs them in the order given.
 */
final class ProfileParts
{
    /**
     * @param array{rules:Closure(User, Request): array<string,mixed>, save?:?Closure(User, array<string,mixed>, Request): void, checks?:?Closure(User, Request): array<string,mixed>} ...$parts
     *   each part keeps its own contract: its save gets only the validated fields of its own rules, and not at all when the request carried none
     */
    public static function editRequest(array ...$parts): void
    {
        ProfileUpdateParts::register(
            'profile',
            static function (User $me, Request $request) use ($parts): array {
                $rules = [];
                foreach ($parts as $part) {
                    $rules = [...$rules, ...($part['rules'])($me, $request)];
                }

                return $rules;
            },
            static function (User $me, array $validated, Request $request) use ($parts): void {
                foreach ($parts as $part) {
                    $mine = array_intersect_key($validated, ($part['rules'])($me, $request));
                    if ($mine !== [] && ($part['save'] ?? null) !== null) {
                        ($part['save'])($me, $mine, $request);
                    }
                }
            },
            static function (User $me, Request $request) use ($parts): array {
                $checks = [];
                foreach ($parts as $part) {
                    if (($part['checks'] ?? null) !== null) {
                        $checks = [...$checks, ...($part['checks'])($me, $request)];
                    }
                }

                return $checks;
            }
        );
    }

    /** @param array<string, Closure> ...$sets screen => what the profile adds to that user answer; the sets of one screen are merged in the order given */
    public static function screens(array ...$sets): void
    {
        $bySlot = [];
        foreach ($sets as $set) {
            foreach ($set as $screen => $extra) {
                $bySlot[$screen][] = $extra;
            }
        }
        foreach ($bySlot as $screen => $extras) {
            UserPayload::extend($screen, 'profile', static function (...$args) use ($extras): array {
                $out = [];
                foreach ($extras as $extra) {
                    $out = array_merge($out, $extra(...$args));
                }

                return $out;
            });
        }
    }
}
