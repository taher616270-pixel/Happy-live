<?php

declare(strict_types=1);

namespace App\Support\Identity;

use App\Contracts\DisplayId;
use App\Models\User;
use App\Support\IdSearch;

/**
 * The person a typed number names, for every place that gives something of value away by a typed number: the VIP's recipient lookup and dedicate form,
 * and the store's dedicate form (owner 2026-11-29, tracker 144: one way of gifting, one resolver). The number is his public number, the special id he
 * wears, or one he changed away from while he still holds it (scope searchByUid). A gift is money, so the scope's own fallback to the internal id
 * (users.id) is dropped, and two matches name nobody (never a guess).
 */
final class GiftRecipient
{
    public const MAX_LENGTH = 20;

    /** a typed number normalised like a stored one (trim, Arabic digits, UPPERCASE), or '' when it cannot be an id (letters and digits only) */
    public static function normalize(mixed $typed): string
    {
        $key = is_string($typed) ? IdSearch::normalize($typed) : '';

        return preg_match('/\A[A-Z0-9]{1,' . self::MAX_LENGTH . '}\z/', $key) === 1 ? $key : '';
    }

    public static function find(mixed $typed): ?User
    {
        $key = self::normalize($typed);
        if ($key === '') {
            return null;
        }
        $special = app(DisplayId::class)->resolveSearch($key);
        $found = User::query()->searchByUid($key)->orderBy('users.id')->limit(3)->get()
            ->filter(fn (User $u): bool => strcasecmp(UserNumber::hasUid() ? (string) $u->uid : UserNumber::of($u), $key) === 0 || ($special !== null && (int) $u->id === (int) $special))
            ->values();

        return $found->count() === 1 ? $found->first() : null;
    }
}
