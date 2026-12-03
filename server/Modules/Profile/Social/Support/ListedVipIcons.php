<?php

namespace Modules\Profile\Social\Support;

use App\Support\FeatureCalls;

/**
 * The worn VIP icon (picture and shape) of the people of a list (following, followers, friends, visitors), so the app draws the badge in
 * its own shape and never stretched. The store answers `mall.vip_icons_media` (the same call as `GET vip/identity`) in a fixed number of reads:
 * the list asks once for everybody on the page ([preload]); a row asked without a preload reads its own one id. A server without the store
 * answers nothing and the rows carry no VIP icon keys.
 */
final class ListedVipIcons
{
    private const ATTRIBUTE = 'profile.listed_vip_icons';

    public static function available(): bool
    {
        return FeatureCalls::has('mall.vip_icons_media');
    }

    /** @param iterable<int|string|null> $userIds */
    public static function preload(iterable $userIds): void
    {
        if (! self::available()) {
            return;
        }
        $ids = [];
        foreach ($userIds as $id) {
            $ids[(int) $id] = (int) $id;
        }
        $ids = array_values(array_filter($ids));
        $rows = [];
        foreach (array_chunk($ids, 50) as $chunk) {
            foreach (self::read($chunk) as $id => $row) {
                $rows[$id] = $row;
            }
        }
        request()->attributes->set(self::ATTRIBUTE, ['ids' => array_flip($ids), 'rows' => $rows]);
    }

    /** @return array{vip_img: string, vip_aspect: ?float} */
    public static function of(int $userId): array
    {
        $loaded = request()->attributes->get(self::ATTRIBUTE);
        if (is_array($loaded) && isset($loaded['ids'][$userId])) {
            $row = $loaded['rows'][$userId] ?? null;
        } else {
            $row = self::read([$userId])[$userId] ?? null;
        }

        return ['vip_img' => $row['img'] ?? '', 'vip_aspect' => $row['aspect'] ?? null];
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{img: string, aspect: ?float}>
     */
    private static function read(array $ids): array
    {
        $out = [];
        foreach ((array) FeatureCalls::call('mall.vip_icons_media', [], $ids) as $id => $row) {
            $out[(int) $id] = [
                'img' => (string) ($row['img'] ?? ''),
                'aspect' => isset($row['aspect']) ? (float) $row['aspect'] : null,
            ];
        }

        return $out;
    }
}
