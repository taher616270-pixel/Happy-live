<?php

declare(strict_types=1);

namespace Modules\Vip\Support;

use App\Contracts\IdentityAttributeSource;
use App\Support\FeatureCalls;
use Illuminate\Support\Facades\DB;

/**
 * The `vip` attribute of the identity map that travels in the stream token: "level,productId", the level of the VIP the user runs now and the product of the
 * icon he wears (the one GET vip/identity draws; its picture is GET vip/catalog), "0" for a user with no VIP and no icon. A level with no worn icon is
 * "level,0". Two reads for any number of users (the VIPs, then the worn icons in chunks of the store's 50).
 * A user not asked about by id is never in the answer; the base treats a key that is not there as "unknown".
 */
final class VipIdentitySource implements IdentityAttributeSource
{
    public const KEY = 'vip';

    private const ICON_CHUNK = 50;

    public function key(): string
    {
        return self::KEY;
    }

    public function valuesFor(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), fn (int $id) => $id > 0)));
        if ($ids === []) {
            return [];
        }

        // the running VIP: switched on, not deleted, no end or an end ahead (the rule PrivilegeGate and the UserVip relation read)
        $levels = DB::table('users_vips')
            ->whereIn('user_id', $ids)
            ->where('is_used', 1)
            ->whereNull('deleted_at')
            ->where(fn ($q) => $q->where('expire', 0)->orWhere('expire', '>=', now()->timestamp))
            ->groupBy('user_id')
            ->pluck(DB::raw('MAX(level)'), 'user_id');

        $icons = [];
        foreach (array_chunk($ids, self::ICON_CHUNK) as $chunk) {
            $icons += (array) FeatureCalls::call('mall.vip_icons_media', [], $chunk);
        }

        $out = [];
        foreach ($ids as $id) {
            $level = (int) ($levels[$id] ?? 0);
            $icon = (int) ($icons[$id]['id'] ?? 0);
            $out[$id] = $level === 0 && $icon === 0 ? '0' : $level . ',' . $icon;
        }

        return $out;
    }
}
