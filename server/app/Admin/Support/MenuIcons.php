<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Illuminate\Support\Facades\DB;

/**
 * The icons the sidebar editor (Menu Order) offers: Font Awesome names the panel's font carries in both of its versions (a menu row stores
 * "fa-users"; the sidebar draws it with the `fa` class). A row keeps the icon it already has even when it is not in this list, and "none" is
 * the bullet the pages of a section use.
 */
final class MenuIcons
{
    public const NONE = '•';

    private const NAMES = [
        'fa-home', 'fa-tachometer', 'fa-users', 'fa-user', 'fa-user-plus', 'fa-user-circle', 'fa-id-card', 'fa-id-badge', 'fa-shield', 'fa-lock', 'fa-key',
        'fa-cog', 'fa-cogs', 'fa-sliders', 'fa-wrench', 'fa-bars', 'fa-th', 'fa-th-large', 'fa-list', 'fa-table', 'fa-file-text', 'fa-file',
        'fa-folder', 'fa-bar-chart', 'fa-pie-chart', 'fa-line-chart', 'fa-area-chart', 'fa-dashboard', 'fa-calendar', 'fa-clock-o', 'fa-history',
        'fa-bell', 'fa-envelope', 'fa-comment', 'fa-comments', 'fa-commenting', 'fa-paper-plane', 'fa-bullhorn', 'fa-inbox', 'fa-flag', 'fa-globe',
        'fa-language', 'fa-map-marker', 'fa-gift', 'fa-star', 'fa-heart', 'fa-trophy', 'fa-diamond', 'fa-money', 'fa-credit-card', 'fa-shopping-cart',
        'fa-shopping-bag', 'fa-tag', 'fa-tags', 'fa-ticket', 'fa-life-ring', 'fa-question-circle', 'fa-info-circle', 'fa-exclamation-triangle',
        'fa-ban', 'fa-trash', 'fa-image', 'fa-camera', 'fa-video-camera', 'fa-music', 'fa-microphone', 'fa-headphones', 'fa-gamepad', 'fa-rocket',
        'fa-bolt', 'fa-fire', 'fa-magic', 'fa-paint-brush', 'fa-mobile', 'fa-desktop', 'fa-plug', 'fa-database', 'fa-server', 'fa-cloud',
        'fa-code', 'fa-terminal', 'fa-book', 'fa-search', 'fa-link', 'fa-share-alt', 'fa-handshake-o', 'fa-briefcase', 'fa-building', 'fa-university',
        'fa-sitemap', 'fa-random', 'fa-exchange', 'fa-refresh', 'fa-download', 'fa-upload', 'fa-eye', 'fa-check-circle', 'fa-lightbulb-o',
    ];

    /** @return list<string> the offered icons, plus the ones the menu rows use today, plus $keep */
    public static function all(?string $keep = null): array
    {
        $used = DB::table('admin_menu')->distinct()->pluck('icon')->all();
        $names = array_merge(self::NAMES, array_filter($used, fn ($i) => self::valid((string) $i)), $keep !== null && self::valid($keep) ? [$keep] : []);

        return array_values(array_unique($names));
    }

    /** a stored icon is the bullet or a Font Awesome class name */
    public static function valid(string $icon): bool
    {
        return $icon === self::NONE || preg_match('/^fa-[a-z0-9]+(-[a-z0-9]+)*$/D', $icon) === 1;
    }

    /** every offered name is in the panel's font; a name the font lacks would draw an empty square */
    public static function offered(): array
    {
        return self::NAMES;
    }
}
