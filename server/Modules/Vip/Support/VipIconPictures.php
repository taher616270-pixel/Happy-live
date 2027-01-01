<?php

declare(strict_types=1);

namespace Modules\Vip\Support;

use App\Support\FeatureCalls;

/**
 * The picture of a VIP icon: the ONE place that shapes it. GET vip/identity (the icon each user of a screen wears) and GET vip/catalog (every icon product,
 * read once and kept by the app) both shape their rows here, so the picture the catalog gives for the product id inside a user's `vip` attribute is the
 * picture the identity answer gives for that user (VipCatalogMatchesIdentityTest guards it). The store answers the rows (`mall.vip_icons_media`,
 * `mall.vip_icon_catalog`); a server without the store has none and every user is "no icon".
 */
final class VipIconPictures
{
    /** @return array{img:string,anim:string,anim_type:string,aspect:?float} */
    public static function shape(?array $row): array
    {
        return [
            'img' => (string) ($row['img'] ?? ''),
            'anim' => (string) ($row['anim'] ?? ''),
            'anim_type' => (string) ($row['anim_type'] ?? ''),
            'aspect' => isset($row['aspect']) ? (float) $row['aspect'] : null,
        ];
    }

    /** the identity answer of one user: the shape with the keys the identity row reads */
    public static function identityRow(?array $row): array
    {
        $s = self::shape($row);

        return ['vip_img' => $s['img'], 'vip_anim' => $s['anim'], 'vip_anim_type' => $s['anim_type'], 'vip_aspect' => $s['aspect']];
    }

    /** @return array<string,array{img:string,anim:string,anim_type:string,aspect:?float}> product id => picture */
    public static function catalog(): array
    {
        $out = [];
        foreach ((array) FeatureCalls::call('mall.vip_icon_catalog', []) as $id => $row) {
            $out[(string) $id] = self::shape((array) $row);
        }

        return $out;
    }
}
