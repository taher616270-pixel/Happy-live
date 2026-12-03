<?php

declare(strict_types=1);

namespace Modules\Mall\Services;

use Modules\Mall\Contracts\BagItems;

final class EloquentBagItems implements BagItems
{
    public function eager(string $path, string $shape): array
    {
        $at = $path === '' ? '' : $path . '.';

        return match ($shape) {
            self::PACKS => [$at . 'packs'],
            self::WORN_WARE => [$at . 'packs' => fn ($q) => $q->where('is_used', 1)->with('ware')],
            self::CARD => [$at . 'packs' => fn ($q) => $q->whereIn('type', [4, 18])
                ->where(fn ($live) => $live->where('expire', 0)->orWhere('expire', '>=', now()->timestamp))
                ->where('is_used', 1)
                ->with(['ware:id,img1,img2,show_img,color,value'])],
            self::PACKS_WARE => [$at . 'packs.ware'],
            self::ELIGIBLE => [$at . 'eligiblePacks.ware'],
            default => throw new \InvalidArgumentException("not a bag shape: {$shape}"),
        };
    }
}
