<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Admin;

use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * panel_room_profile_tabs: how a FEATURE adds a tab to the panel's room profile screen (admin/rooms/{id}, the live-rooms portal
 * and the rooms portal share it) without the screen naming the feature. Same shape as ProfileTabs, for rooms:
 *
 *   RoomProfileTabs::register('boxes', 'lucky_box', 'boxes', fn (object $room, Request $request) => view('luckybox::admin.room_boxes', [...]), 'browse-room', 40);
 *
 * The closure gets the room and the request and returns HTML (a View, an Htmlable or a string); it must not keep state.
 *
 * Rules:
 *  - a key the screen still renders itself (reserve()) is the screen's: a feature registering it is ignored until the base deletes
 *    its own tab (and the key from the list) in the same change;
 *  - a key is registered once: another owner taking a registered key is a LogicException at boot; the same owner again (a
 *    provider booting twice in one process) replaces quietly;
 *  - the body is rendered only when its tab is the active one (?tab=<key>);
 *  - a tab with a permission is hidden, and its body never rendered, for an admin who has neither it nor '*'. What the body can
 *    DO is still gated by its own routes/actions;
 *  - with nothing registered (the feature is off, or none is installed) the screen is exactly the base's: visibleTo() is [].
 */
final class RoomProfileTabs
{
    /** @var list<string> tabs the room profile renders itself: its feature (the voice rooms) reserves them with reserve() */
    private static array $reserved = [];

    /** the tab keys the room profile screen draws on its own; a feature registering one is ignored */
    public static function reserve(array $keys): void
    {
        self::$reserved = array_values(array_unique(array_merge(self::$reserved, $keys)));
    }

    /** @var array<string,array{owner:string,label:string,render:Closure,permission:?string,order:int,icon:string}> key => tab */
    private static array $tabs = [];

    public static function register(string $key, string $owner, string $labelKey, Closure $render, ?string $permission = null, int $order = 100, string $icon = ''): void
    {
        if (! preg_match('/^[a-z0-9][a-z0-9_-]*$/D', $key)) {
            throw new \InvalidArgumentException("not a room profile tab key: {$key}");
        }
        $taken = self::$tabs[$key]['owner'] ?? null;
        if ($taken !== null && $taken !== $owner) {
            throw new \LogicException("room profile tab '{$key}' is already registered by '{$taken}' (second registration by '{$owner}')");
        }
        self::$tabs[$key] = ['owner' => $owner, 'label' => $labelKey, 'render' => $render, 'permission' => $permission, 'order' => $order, 'icon' => $icon];
    }

    /**
     * the feature tabs this admin may see, in order
     *
     * @param  object|null  $admin  the panel user (anything with can(string): bool)
     * @return list<array{key:string,label:string,icon:string}>
     */
    public static function visibleTo(?object $admin): array
    {
        return array_map(fn ($t) => ['key' => $t['key'], 'label' => $t['label'], 'icon' => $t['icon']], self::visible($admin));
    }

    /** the body of feature tab $key, or null when it is not a feature tab this admin may see */
    public static function render(string $key, object $room, Request $request, ?object $admin): ?string
    {
        foreach (self::visible($admin) as $tab) {
            if ($tab['key'] === $key) {
                $body = ($tab['render'])($room, $request);

                return match (true) {
                    $body instanceof View => $body->render(),
                    $body instanceof Htmlable => $body->toHtml(),
                    default => (string) $body,
                };
            }
        }

        return null;
    }

    /** who registered what: for the boot report and the tests */
    public static function registered(): array
    {
        return array_map(fn ($t) => $t['owner'], self::$tabs);
    }

    /** tests only */
    public static function flush(): void
    {
        self::$tabs = [];
    }

    /** @return list<array{key:string,label:string,icon:string,order:int,render:Closure}> */
    private static function visible(?object $admin): array
    {
        $tabs = [];
        foreach (self::$tabs as $key => $tab) {
            if (in_array($key, self::$reserved, true) || ! self::allowed($tab['permission'], $admin)) {
                continue;
            }
            $tabs[] = ['key' => $key, 'label' => __($tab['label']), 'icon' => $tab['icon'], 'order' => $tab['order'], 'render' => $tab['render']];
        }
        usort($tabs, fn ($a, $b) => [$a['order'], $a['key']] <=> [$b['order'], $b['key']]);

        return $tabs;
    }

    private static function allowed(?string $permission, ?object $admin): bool
    {
        if ($permission === null) {
            return true;
        }

        return $admin !== null && ($admin->can($permission) || $admin->can('*'));
    }
}
