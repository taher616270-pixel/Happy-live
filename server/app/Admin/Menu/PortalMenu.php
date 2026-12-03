<?php

namespace App\Admin\Menu;

use App\Features\FeatureScreens;
use App\Http\Middleware\AuthenticateWeb;
use Encore\Admin\Facades\Admin;

/**
 * The portals' sidebars, from one definition each (registered by the feature that owns the portal)
 * instead of hand-written arrays and near-identical loops in
 * sidebar.blade.php.
 *
 * What a menu shows is decided in exactly two places, both here:
 *   - the account: a portal that enforces permissions shows an item only when
 *     the account can browse-<permission>; a portal that does not enforce draws every item;
 *   - the feature: an item whose screen belongs to a closed feature is not drawn
 *     (FeatureScreens), and a group left without children goes with them.
 *
 * Nothing here is cached across requests: it is read per render, so it is safe
 * under Octane.
 */
class PortalMenu
{
    /** @var array<string,array{enforce:bool,items:list<array<string,mixed>>,url:?\Closure,applies:\Closure,order:int}> */
    private static array $menus = [];

    /**
     * A feature that owns a portal registers its sidebar here from its provider (the same key again replaces it).
     *
     *   enforce  bool    show an item only when the account can browse-<permission> (false: every item is drawn)
     *   items    list    the portal's own items; its 'uri' is portal-relative (the features' PanelSlots 'portal.menu' entries join them)
     *   url      ?Closure(string $uri): string   how a link is built in this portal (default: the platform panel's admin_url)
     *   applies  Closure(string $type): bool   whose sidebar it is
     *   order    int     the drawing order
     */
    public static function registerMenu(string $portal, array $menu): void
    {
        self::$menus[$portal] = $menu + ['enforce' => false, 'items' => [], 'url' => null, 'order' => 100];
    }

    public function __construct(private readonly FeatureScreens $features)
    {
    }

    /**
     * The menus to draw for this account, in drawing order. They are independent of each other.
     *
     * @return list<array{portal: string, items: list<array<string, mixed>>}>
     */
    public function sections(?string $type): array
    {
        // An account with no type (NULL, or '' after a form save) belongs to no panel: no gate reads it as the platform panel's.
        $type = AuthenticateWeb::normaliseType($type);
        $menus = self::$menus;
        uasort($menus, fn (array $x, array $y) => $x['order'] <=> $y['order']);
        $portals = [];

        foreach ($menus as $portal => $menu) {
            if (($menu['applies'])($type)) {
                $portals[] = $portal;
            }
        }

        return array_map(fn (string $portal) => ['portal' => $portal, 'items' => $this->items($portal)], $portals);
    }

    /** @return list<array<string, mixed>> */
    public function items(string $portal): array
    {
        $enforce = self::$menus[$portal]['enforce'];
        $drawn = [];

        foreach ($this->withFeatureItems($portal, self::$menus[$portal]['items']) as $item) {
            if (isset($item['children'])) {
                $children = array_values(array_filter(
                    $item['children'],
                    fn (array $child) => $this->visible($child, $enforce)
                ));

                if ($children === []) {
                    continue;
                }

                $item['children'] = array_map(fn (array $child) => $this->withOpenLink($child), $children);
                $drawn[] = $item;

                continue;
            }

            if ($this->visible($item, $enforce)) {
                $drawn[] = $this->withOpenLink($item);
            }
        }

        return $drawn;
    }

    /**
     * The base items of a portal plus the entries the features registered (PanelSlots 'portal.menu').
     *
     * @param  list<array<string, mixed>>  $base
     * @return list<array<string, mixed>>
     */
    private function withFeatureItems(string $portal, array $base): array
    {
        $own = array_values(array_filter(\App\Admin\Support\PanelSlots::all('portal.menu'), fn (array $slot) => ($slot['portal'] ?? null) === $portal));
        usort($own, fn (array $a, array $b) => ($a['order'] ?? 100) <=> ($b['order'] ?? 100));

        foreach ($own as $slot) {
            $at = count($base);
            if (isset($slot['after'])) {
                foreach ($base as $i => $item) {
                    if (($item['uri'] ?? null) === $slot['after'] || ($item['title'] ?? null) === $slot['after']) {
                        $at = $i + 1;
                        break;
                    }
                }
            }
            array_splice($base, $at, 0, [$slot['item']]);
        }

        return $base;
    }

    /** The href of a portal-relative uri in this portal. */
    public function url(string $portal, string $uri): string
    {
        $url = self::$menus[$portal]['url'] ?? null;

        return $url !== null ? $url($uri) : admin_url($uri);
    }

    /** A link whose query selects a closed feature's content opens what is still open instead. */
    private function withOpenLink(array $item): array
    {
        if (isset($item['uri'])) {
            $item['uri'] = $this->features->withoutClosedParameters($item['uri']);
        }

        return $item;
    }

    private function visible(array $item, bool $enforce): bool
    {
        if ($this->features->closedFeatureForUri($item['uri'] ?? null) !== null) {
            return false;
        }

        return ! $enforce || $this->canBrowse($item['permission'] ?? null);
    }

    private function canBrowse(?string $permission): bool
    {
        $user = Admin::user();

        if ($user->can('*') || $permission === null) {
            return true;
        }

        return $user->can('browse-' . $permission);
    }
}
