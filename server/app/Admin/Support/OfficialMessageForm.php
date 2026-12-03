<?php

declare(strict_types=1);

namespace App\Admin\Support;

/**
 * TRANSITIONAL. The names of the places of the Send page's form that features still draw into (agencies, bd, family, vip, user_country). A place nobody draws is never read. Remove when those features name the places through the add-on (feature-upgrade-backlog.md).
 */
final class OfficialMessageForm
{
    public const AUDIENCE = 'official_message.audience';
    public const MULTI = 'official_message.multi';
    public const SENDER = 'official_message.sender';
    public const BASE_AUDIENCE = 'users';
}
