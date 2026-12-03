<?php

namespace Modules\Banners\Support;

use App\Services\SettingsService;

/** How the banner a country manager saves goes on show in his country: straight away (auto, the default) or only after an admin approves it. */
final class CountryBannerMode
{
    public const KEY = 'banner_country_approval';

    public const AUTO = 'auto';

    public const APPROVE = 'approve';

    public static function mode(): string
    {
        return SettingsService::getSettingValue(self::KEY) === self::APPROVE ? self::APPROVE : self::AUTO;
    }

    public static function needsApproval(): bool
    {
        return self::mode() === self::APPROVE;
    }
}
