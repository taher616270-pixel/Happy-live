<?php

namespace App\Support;

use App\Support\Identity\UserNumber;
use App\Models\User;
use Closure;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The one place that turns "which number does this user show" into API fields. Every user resource spreads this instead of rebuilding the
 * keys on its own: `uid` is the person's number (his public number when the add-on is on, else his ID). A feature that adds fields of its own (a
 * special ID's value and its colour) contributes them here from its provider; with no such feature `uid` is all there is.
 */
final class UserIdFields
{
    /** @var array<string, Closure(?User): array<string, mixed>> */
    private static array $contributors = [];

    /** @param Closure(?User): array<string, mixed> $fn the user (null for a row with no user behind it); its keys are merged over `uid` */
    public static function contribute(string $owner, Closure $fn): void
    {
        self::$contributors[$owner] = $fn;
    }

    /** @return array<string, Closure> the contributors whose feature is switched on */
    private static function on(): array
    {
        return array_filter(self::$contributors, fn (string $owner) => \App\Support\FeatureSwitch::ownerOn($owner), ARRAY_FILTER_USE_KEY);
    }

    public static function fields(mixed $user): array
    {
        if ($user instanceof JsonResource) {
            $user = $user->resource;
        }
        if (! $user instanceof User) {
            return self::none('');
        }

        $out = ['uid' => UserNumber::of($user)];
        foreach (self::on() as $fn) {
            $out = array_merge($out, $fn($user));
        }

        return $out;
    }

    /** The same keys for a row that has no user behind it (placeholders in charge reports and the like). */
    public static function none(string $uid = ''): array
    {
        $out = ['uid' => $uid];
        foreach (self::on() as $fn) {
            $out = array_merge($out, $fn(null));
        }

        return $out;
    }
}
