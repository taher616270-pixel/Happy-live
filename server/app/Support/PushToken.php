<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * A push token belongs to ONE phone, so to one account at a time. When an account stores the token it signed in with, every other
 * account that still holds the same token (the person left without signing out, or the app was wiped) loses it, so what is sent to
 * that other account never reaches a phone somebody else now holds.
 */
final class PushToken
{
    /** the push token as another person may see it: only its owner gets the value, the key stays for everybody ('' for the rest) */
    public static function shownTo(mixed $viewerId, mixed $ownerId, mixed $token): string
    {
        return $viewerId !== null && (int) $viewerId === (int) $ownerId ? (string) ($token ?: '') : '';
    }

    /** every account except $userId stops holding $token */
    public static function releaseFromOthers(?string $token, int $userId): void
    {
        $token = trim((string) $token);
        if ($token === '') {
            return;
        }

        DB::table('users')->where('notification_id', $token)->where('id', '!=', $userId)->update(['notification_id' => null]);
    }
}
