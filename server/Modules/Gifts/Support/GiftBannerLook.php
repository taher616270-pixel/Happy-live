<?php

declare(strict_types=1);

namespace Modules\Gifts\Support;

use App\Support\FeatureCalls;
use Illuminate\Support\Facades\Cache;
use Modules\Gifts\Entities\GiftBannerRange;

/**
 * The strip a costly gift draws across the app (owner 2026-11-11/12). The place that announces the gift decides WHETHER it does, with
 * the threshold it has always had (`total_gift_price`); this decides what the strip looks like, in the owner's order:
 *
 *   1. the sender's VIP strip, when the level he holds has one (the privilege this feature registers in the VIP levels, VIP_KIND);
 *   2. the range of coins the gift is worth falls in (screen "Gift banner ranges");
 *   3. the default strip an admin uploaded in Gift Settings;
 *   4. null: the app draws the strip it carries.
 *
 * The VIP answer comes through the feature call `vip.privilege_item` (owned by the VIP feature): without VIP nobody answers and step 1 is
 * skipped. Paths are returned as stored, the way the gift picture is on the same payload.
 */
final class GiftBannerLook
{
    /** the kind number of the "gift banner" privilege in the VIP levels (40: a read of the wares and packs types on the demo, nuo and appgo-test on 2026-11-18 found it in none, and no code registers it; 29 is the chat's read receipts, 30 and 31 belong to the store's backgrounds and seats) */
    public const VIP_KIND = 40;

    /** the one strip type the app draws (the avatars and the price are drawn into it by name) */
    public const TYPE = 'svga';

    public const DEFAULT_IMAGE_KEY = 'gift_banner_default_image';

    public const DEFAULT_TYPE_KEY = 'gift_banner_default_type';

    /** the VIP answer is kept this long per sender: a costly gift is rare, and a level change need not show on the very next gift */
    private const VIP_SECONDS = 60;

    /** @return array{img:string,type:string}|null */
    public static function for(int|float $total, int $senderId): ?array
    {
        return self::vip($senderId) ?? self::range((int) $total) ?? self::default();
    }

    /** @return array{img:string,type:string}|null */
    private static function vip(int $senderId): ?array
    {
        if ($senderId <= 0 || ! FeatureCalls::has('vip.privilege_item')) {
            return null;
        }

        $answer = Cache::remember(
            'gift_banner:vip:' . $senderId,
            self::VIP_SECONDS,
            fn (): array => ['item' => FeatureCalls::call('vip.privilege_item', null, $senderId, self::VIP_KIND)],
        )['item'] ?? null;

        return self::clean($answer);
    }

    /** @return array{img:string,type:string}|null */
    private static function range(int $total): ?array
    {
        foreach (GiftBannerRange::active() as $range) {
            if ($total >= $range['min'] && ($range['max'] === null || $total <= $range['max'])) {
                return self::clean($range);
            }
        }

        return null;
    }

    /** @return array{img:string,type:string}|null */
    private static function default(): ?array
    {
        return self::clean([
            'img' => \App\Services\SettingsService::getSettingValue(self::DEFAULT_IMAGE_KEY),
            'type' => \App\Services\SettingsService::getSettingValue(self::DEFAULT_TYPE_KEY),
        ]);
    }

    /** a strip is an SVGA path: anything without a path, or of another type (a picture-only VIP product), is "none" and the next step answers */
    private static function clean(mixed $item): ?array
    {
        if (! is_array($item)) {
            return null;
        }
        $img = trim((string) ($item['img'] ?? ''));
        $type = strtolower(trim((string) ($item['type'] ?? '')));

        return ($img === '' || $type !== self::TYPE) ? null : ['img' => $img, 'type' => self::TYPE];
    }
}
