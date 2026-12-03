<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The statistics sections of the dashboard's Overview and each administrator's choice of them: which show, in what
 * order, and where each card stands and which cards are hidden.
 *
 * A section is the base's own (Users) or one a FEATURE adds through the PanelSlots 'dashboard.section' place (view, and optionally
 * label, icon, order, visible, desc); the Overview knows none of them by name. An administrator's choice is the keys of the sections in the order he
 * dragged them and the keys he hid, plus - for the board (x-panel.board) - the order of the cards inside every container and the cards he hid. A section
 * his choice does not mention (a feature installed after) shows at its default place, and a key that is no section any more is ignored.
 */
final class DashboardSections
{
    public const USERS = 'users';

    /** @return array<string, array{label:string, desc:?string, icon:string, view:string, order:int}> key => section, in the default order */
    public static function available(): array
    {
        $sections = [
            self::USERS => ['label' => 'Users', 'desc' => 'Everyone with an account, and how active they are', 'icon' => 'fa fa-users', 'view' => 'admin.dashboard.sections.users', 'order' => 10],
        ];

        foreach (PanelSlots::all('dashboard.section') as $key => $slot) {
            if (isset($slot['visible']) && ! ($slot['visible'])()) {
                continue;
            }
            $sections[(string) $key] = [
                'label' => (string) ($slot['label'] ?? Str::headline((string) $key)),
                'desc' => isset($slot['desc']) ? (string) $slot['desc'] : null,
                'icon' => 'fa ' . str_replace(['fas ', 'fa-solid ', 'fa '], '', (string) ($slot['icon'] ?? 'fa-bar-chart')),
                'view' => (string) $slot['view'],
                'order' => (int) ($slot['order'] ?? 100),
            ];
        }

        uasort($sections, fn (array $a, array $b) => $a['order'] <=> $b['order']);

        return $sections;
    }

    /**
     * @param  string|null  $base  the dashboard that asks (admin, a registered panel key, or a feature's statistics page): a section that names its bases is for those only
     * @return list<array{key:string, label:string, icon:string, view:string, hidden:bool}> the sections as this administrator arranged them
     */
    public static function for(?int $adminId, ?string $base = null): array
    {
        $available = array_filter(self::available(), fn (array $section, string $key) => self::allowed($key, $section, $base), ARRAY_FILTER_USE_BOTH);
        [$order, $hidden] = $adminId !== null ? self::stored($adminId) : [[], []];

        $keys = array_values(array_unique(array_merge(
            array_values(array_filter($order, fn ($k) => isset($available[$k]))),
            array_keys($available)
        )));

        return array_map(fn (string $key) => ['key' => $key, 'hidden' => in_array($key, $hidden, true)] + $available[$key], $keys);
    }

    /** where this administrator put each card and which he hid: the board's data-layout */
    public static function layout(?int $adminId): array
    {
        [, , $cards, $hiddenCards] = $adminId !== null ? self::stored($adminId) : [[], [], [], []];

        return ['cards' => (object) $cards, 'hidden_cards' => $hiddenCards];
    }

    /**
     * @param  list<string>  $order
     * @param  list<string>  $hidden
     * @param  array<string, mixed>  $cards  container => the keys of its cards, in order
     * @param  list<mixed>  $hiddenCards
     */
    public static function save(int $adminId, array $order, array $hidden, array $cards = [], array $hiddenCards = []): void
    {
        $known = array_keys(self::available());
        $order = array_values(array_unique(array_values(array_intersect($order, $known))));
        $hidden = array_values(array_unique(array_values(array_intersect($hidden, $known))));

        // a card or a container is a short plain key; anything else is dropped, and the amount is capped (it is this administrator's own row)
        $plain = fn ($v) => is_string($v) && preg_match('~^[A-Za-z0-9_.:/-]{1,100}$~', $v) === 1;
        $kept = [];
        foreach (array_slice($cards, 0, 200, true) as $container => $keys) {
            if ($plain((string) $container) && is_array($keys)) {
                $kept[(string) $container] = array_values(array_unique(array_filter(array_slice($keys, 0, 100), $plain)));
            }
        }
        $hiddenCards = array_values(array_unique(array_filter(array_slice($hiddenCards, 0, 300), $plain)));

        // one statement (ON DUPLICATE KEY UPDATE on the unique admin_user_id): two requests of the same administrator at once cannot collide
        DB::table('admin_dashboard_sections')->upsert(
            [[
                'admin_user_id' => $adminId, 'order' => json_encode($order), 'hidden' => json_encode($hidden),
                'cards' => json_encode((object) $kept), 'hidden_cards' => json_encode($hiddenCards), 'created_at' => now(), 'updated_at' => now(),
            ]],
            ['admin_user_id'],
            ['order', 'hidden', 'cards', 'hidden_cards', 'updated_at']
        );
    }

    /** whether a section is drawn on the dashboard that asks: the bases it names */
    private static function allowed(string $key, array $section, ?string $base): bool
    {
        if ($base !== null && isset($section['bases']) && ! in_array($base, $section['bases'], true)) {
            return false;
        }
        return true;
    }

    /**
     * @return array{0: list<string>, 1: list<string>, 2: array<string, list<string>>, 3: list<string>}
     */
    private static function stored(int $adminId): array
    {
        if (! Schema::hasTable('admin_dashboard_sections')) {
            return [[], [], [], []];
        }

        $row = DB::table('admin_dashboard_sections')->where('admin_user_id', $adminId)->first();
        if ($row === null) {
            return [[], [], [], []];
        }

        $strings = fn ($v) => is_array($v) ? array_values(array_filter($v, 'is_string')) : [];
        $cards = json_decode((string) ($row->cards ?? ''), true);

        return [
            $strings(json_decode((string) $row->order, true)),
            $strings(json_decode((string) $row->hidden, true)),
            is_array($cards) ? array_map($strings, array_filter($cards, 'is_array')) : [],
            $strings(json_decode((string) ($row->hidden_cards ?? ''), true)),
        ];
    }
}
