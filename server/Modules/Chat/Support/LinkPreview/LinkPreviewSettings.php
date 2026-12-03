<?php

namespace Modules\Chat\Support\LinkPreview;

use App\Services\SettingsService;

final class LinkPreviewSettings
{
    public const KEY = 'feature.chat.link_preview';

    public static function enabled(): bool
    {
        $value = (new SettingsService())->get(self::KEY);

        return $value === null || $value === '' || in_array((string) $value, ['1', 'true', 'on'], true);
    }
}
