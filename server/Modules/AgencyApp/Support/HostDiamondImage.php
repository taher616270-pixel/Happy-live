<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Support;

use Illuminate\Http\UploadedFile;

/**
 * The picture of a host's diamond (the diamonds a host receives and is paid targets on). The admin uploads it on the agency settings page;
 * every panel screen of the agencies draws it through DiamondIcon kind `host` (the stock gem until one is uploaded).
 */
final class HostDiamondImage
{
    public const KEY = 'host_diamond_image';

    public const KIND = 'host';

    /** a save carries the picture as an uploaded file, or nothing; a typed path (a forged post) is never stored as the picture */
    public static function valid(mixed $value): bool
    {
        return $value === null || $value instanceof UploadedFile;
    }
}
