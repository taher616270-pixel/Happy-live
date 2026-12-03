<?php

declare(strict_types=1);

namespace App\Admin\Support;

use App\Models\User;
use App\Support\IdSearch;
use App\Support\Identity\UserNumber;

/**
 * Which user a UID typed into a panel form names (<x-panel.user-picker>, rule PanelUser). The panel's people know a user by the number the app shows
 * (the UID); `users.id` is what the server stores and acts on. This is the one place that turns the first into the second, so a form never asks an admin for an id.
 *
 * Exact only (no fragments): the UID where the server has one (else the id is the number shown), then the number a feature lets people wear in
 * its place, asked through the DisplayId port (the base never names that feature). An account scoped to areas finds users of its own areas only.
 */
final class PanelUserLookup
{
    /** a typed value longer than this names nobody */
    public const MAX_INPUT = 64;

    public static function find(mixed $typed): ?User
    {
        $key = IdSearch::normalize($typed);
        if ($key === '' || mb_strlen($key) > self::MAX_INPUT) {
            return null;
        }

        $candidates = [];
        if (UserNumber::hasUid()) {
            $candidates[] = User::query()->where('users.uid', $key)->orderBy('users.id')->value('users.id');
        } elseif (ctype_digit($key) && mb_strlen($key) <= 18) {
            $candidates[] = (int) $key;
        }
        $candidates[] = app(\App\Contracts\DisplayId::class)->resolveSearch($key);

        // an account bound to areas finds the users of its own areas only; where the area lives is the AdminRecordScope's to say (the base has no such column), and a
        // server that names areas but no column leaves such an account nobody (fail closed)
        $areas = AccountPickers::tenantAreaIds();
        $column = $areas === [] ? null : app(\App\Contracts\AdminRecordScope::class)->territoryColumn();
        if ($areas !== [] && $column === null) {
            return null;
        }
        foreach ($candidates as $id) {
            if ($id === null || (int) $id < 1) {
                continue;
            }
            $user = User::query()->whereKey((int) $id)->when($areas, fn ($q) => $q->whereIn('users.' . $column, $areas))->first();
            if ($user) {
                return $user;
            }
        }

        return null;
    }

    /** the least a screen needs to show who it is: id (goes to the hidden field), name, the UID, the picture */
    public static function card(User $user): array
    {
        return [
            'id' => (int) $user->getKey(),
            'name' => (string) ($user->name ?? ''),
            'uid' => UserNumber::of($user),
            'avatar' => getImagePath($user->avatar ?: null),
        ];
    }
}
