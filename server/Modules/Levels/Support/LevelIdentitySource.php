<?php

declare(strict_types=1);

namespace Modules\Levels\Support;

use App\Contracts\IdentityAttributeSource;
use App\Models\User;
use App\Support\FeatureCalls;

/**
 * The `lv` attribute of the identity map that travels in the stream token: "wealth,charm,charge", the stored level numbers (the ones GET levels/identity draws),
 * "0" for a ladder the user has no level on. One read for any number of users (the users, plus the add-on's one read for the charge number). The pictures
 * of those numbers are GET levels/catalog. A user who is not found is left out of the answer: unknown, not "0,0,0".
 */
final class LevelIdentitySource implements IdentityAttributeSource
{
    public const KEY = 'lv';

    public function key(): string
    {
        return self::KEY;
    }

    public function valuesFor(array $userIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $userIds)));
        if ($ids === []) {
            return [];
        }
        $charge = (array) FeatureCalls::call('levels_charge.charge_levels', [], $ids);

        $out = [];
        foreach (User::query()->whereIn('id', $ids)->get(['id', 'sender_level', 'received_level']) as $user) {
            $out[(int) $user->id] = (int) $user->sender_level . ',' . (int) $user->received_level . ',' . (int) ($charge[$user->id] ?? 0);
        }

        return $out;
    }
}
