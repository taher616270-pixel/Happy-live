<?php

declare(strict_types=1);

namespace Modules\Vip\Services;

use App\Admin\Support\RewardKind;
use Encore\Admin\Form;
use Modules\Vip\Entities\OVip;

/** VIP side of the super-package screen: a VIP level as a reward item (stored type 'vip', chosen in target2). */
final class VipPackageRewardKind implements RewardKind
{
    public function type(): string
    {
        return 'vip';
    }

    public function label(): string
    {
        return __('vip');
    }

    public function order(): int
    {
        return 30;
    }

    public function field(): string
    {
        return 'target2';
    }

    public function labels(array $ids): array
    {
        $out = [];
        $vips = OVip::query()->whereIn('id', $ids)->get(['id', 'level', 'name', 'img', 'image2']);
        $icons = self::levelIcons($vips->pluck('level')->all());
        foreach ($vips as $vip) {
            $out[$vip->id] = self::describe($vip, $icons[(int) $vip->level] ?? null);
        }

        return $out;
    }

    /**
     * The label of a level as a reward: `image` (the still picture, as before), `media` (the raw `img` of the level, even an animation: the screen that
     * plays it asks for it) and `badge` (the still picture of the level's badge: the VIP icon product's picture when the level has one, else the still of the level).
     *
     * @return array{name:?string,image:?string,media:?string,badge:?string}
     */
    public static function describe(OVip $vip, ?string $iconPicture): array
    {
        $img = $vip->getRawOriginal('img');
        $still = self::stillImage($img, $vip->getRawOriginal('image2'));

        return ['name' => $vip->name, 'image' => $still, 'media' => $img, 'badge' => $iconPicture ?? $still];
    }

    /**
     * The still picture of the VIP icon product (ware type 12) each level carries, one read for all the levels; a server without the store gives none.
     *
     * @param list<int|string|null> $levels
     * @return array<int,string> level => picture
     */
    public static function levelIcons(array $levels): array
    {
        $levels = array_values(array_unique(array_filter(array_map('intval', $levels))));
        if ($levels === []) {
            return [];
        }

        $out = [];
        // the product the level runs now: enabled AND active for the VIP (an old stopped icon is not the badge); the smallest id when two run
        $wares = app(\Modules\Vip\Contracts\VipWares::class)->itemsOf($levels, [12])
            ->filter(fn ($w) => (int) $w->enable === 1 && (int) $w->is_active_for_vip === 1)
            ->sortBy(fn ($w) => (int) $w->id);
        foreach ($wares as $ware) {
            $level = (int) $ware->level;
            $picture = self::stillImage($ware->show_img, null);
            if ($picture !== null && ! isset($out[$level])) {
                $out[$level] = $picture;
            }
        }

        return $out;
    }

    /** The picture of a reward goes in an <img>: `img` of a level is often an animation (.svga, .mp4 ...), then the still `image2` is the one; none of them = no picture. */
    public static function stillImage(?string $img, ?string $image2): ?string
    {
        $isStill = static fn (?string $p): bool => $p !== null && $p !== '' && preg_match('/\.(svga|mp4|webm|mov|pag|json)(\?.*)?$/i', $p) !== 1;

        return $isStill($img) ? $img : ($isStill($image2) ? $image2 : null);
    }

    public function addField(Form $form): void
    {
        $form->select($this->field(), trans('vips'))->options(function () {
            $vips = OVip::query()->select('id', 'name')->get();
            foreach ($vips as $vip) {
                $ops[$vip->id] = $vip->name;
            }

            return $ops ?? [];
        });
    }
}
