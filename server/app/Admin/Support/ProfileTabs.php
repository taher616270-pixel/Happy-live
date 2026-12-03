<?php

declare(strict_types=1);

namespace App\Admin\Support;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * panel_profile_tabs: how a FEATURE adds a tab to the panel's user profile screens without the screen naming the feature.
 *
 *   ProfileTabs::register('things', 'things', 'things', fn (User $u, Request $r, string $surface) => ..., 'browse-some-screen', 40);
 *   ProfileTabs::register('things', 'owner', 'things', fn (User $u, Request $r, string $surface) => ..., null, 30, [ProfileTabs::SURFACE_ALL]);
 *
 * Surfaces (the screens a tab can appear on, named by the screen's permission_name):
 *  - 'user_profile': admin/users/{id} (UserController::show, resources/views/user_profile.blade.php); the default when
 *    $surfaces is null, so every tab registered before surfaces existed is unchanged;
 *  - SURFACE_ALL ('*'): every platform user screen: user_profile and each screen of a feature that draws these tabs under its own name;
 *  - a screen of a feature names itself (its permission_name, lower case): the feature that owns the screen asks forSurface(<its name>)
 *    and a tab registered for that name is drawn there;
 *  - 'portal-profile': the profile of a user in the tenant / feature portals (Screens\PortalUsersController::show, one page for the three),
 *    drawn from the panel kit; 'portal-profile-manager' is the same page for the tenant only (a panel whose registration says manager_tabs=false never gets these tabs).
 *    Both open on ?tab=<key>, draw only the active tab's body, and hand the closure the portal's name in $request->attributes 'portal'
 *  - ProfileTabs::portalData() is the view data every such body starts from.
 * The closure gets the profile's user (loaded with the profile's own columns), the request, and the surface it is drawn
 * on, so one registration can render a different body per screen. It must not keep state.
 *
 * Rules:
 *  - a key the base still renders itself on a surface (BASE_KEYS_BY_SURFACE) is the base's there: a feature registering it
 *    is ignored on that surface until the base deletes its own tab (and the key from the list) in the same change;
 *  - a key is registered once per surface: another owner taking a registered key is a LogicException at boot; the same
 *    owner again (a provider booting twice in one process) replaces quietly;
 *  - on user_profile the body is rendered only when its tab is the active one (?tab=<key>); on the widget surfaces every
 *    visible tab's body is rendered with the page, like the base tabs there;
 *  - a tab with a permission is hidden, and its body never rendered, for an admin who has neither it nor '*'. The same
 *    permission applies on every surface; what the body can DO is still gated by its actions/routes.
 */
final class ProfileTabs
{
    public const SURFACE_PROFILE = 'user_profile';
    public const SURFACE_ALL = '*';
    public const SURFACE_PORTAL = 'portal-profile';
    public const SURFACE_PORTAL_MANAGER = 'portal-profile-manager';
    /** the portals' user profile: a feature that has a tab there names it on purpose */
    public const PORTAL_SURFACES = [self::SURFACE_PORTAL, self::SURFACE_PORTAL_MANAGER];

    /** the tabs of the portal profile the base draws itself: none */
    public const PORTAL_BASE_KEYS = [];

    /** tabs the base user_profile renders itself (resources/views/user_profile.blade.php) */
    public const BASE_KEYS = ['overview', 'devices', 'bans'];

    /** per surface: the tabs the base screen still renders itself */
    public const BASE_KEYS_BY_SURFACE = [
        self::SURFACE_PROFILE => self::BASE_KEYS,
        self::SURFACE_PORTAL => self::PORTAL_BASE_KEYS,
        self::SURFACE_PORTAL_MANAGER => self::PORTAL_BASE_KEYS,
    ];

    /** base tab buttons of user_profile after which the view draws the feature tabs registered with that $after (the rest go at the end) */
    public const ANCHORS = [];

    /** @var array<string,array<string,array{owner:string,label:string,render:Closure,permission:?string,order:int,after:?string}>> surface => key => tab */
    private static array $tabs = [];

    /** @var array<string,string> an old tab key => the key it was renamed to (an old bookmark still lands on a tab) */
    private static array $renamed = [];

    /** the tab an old bookmark's key was renamed to: a feature that renames its tab says so, so the profile page redirects instead of drawing nothing */
    public static function renamed(string $old, string $new): void
    {
        self::$renamed[$old] = $new;
    }

    /** the key a (possibly old) tab key now has, null when it was never renamed */
    public static function renamedTo(?string $key): ?string
    {
        return $key === null ? null : (self::$renamed[$key] ?? null);
    }

    /**
     * @param list<string>|null $surfaces null = ['user_profile']
     * @param string|null $after user_profile only: a base tab key from ANCHORS; the tab button is drawn right after that base button
     *                           (where the base tab used to be) instead of at the end. Any other value: at the end, as without it.
     * @param Closure|null $visibleFor the portal profile only: (User) => bool, false hides the tab for that user
     * @param bool $opensFirst the portal profile only: the page opens on this tab when the URL names none and the portal names no tab of its own
     */
    public static function register(string $key, string $owner, string $labelKey, Closure $render, ?string $permission = null, int $order = 100, ?array $surfaces = null, ?string $after = null, ?Closure $visibleFor = null, bool $opensFirst = false): void
    {
        if (! preg_match('/^[a-z0-9][a-z0-9_-]*$/D', $key)) {
            throw new \InvalidArgumentException("not a profile tab key: {$key}");
        }
        $surfaces ??= [self::SURFACE_PROFILE];
        if ($surfaces === []) {
            throw new \InvalidArgumentException("profile tab '{$key}': an empty surface list would show the tab nowhere; pass null for the user profile");
        }
        foreach ($surfaces as $surface) {
            if (! in_array($surface, [self::SURFACE_PROFILE, self::SURFACE_ALL, ...self::PORTAL_SURFACES], true) && ! preg_match('/^[a-z][a-z0-9_-]*$/D', (string) $surface)) {
                throw new \InvalidArgumentException("profile tab '{$key}': not a surface name '{$surface}' (user_profile, SURFACE_ALL, a portal surface, or the permission_name of a feature's screen)");
            }
            $taken = self::$tabs[$surface][$key]['owner'] ?? null;
            if ($taken !== null && $taken !== $owner) {
                throw new \LogicException("profile tab '{$key}' on '{$surface}' is already registered by '{$taken}' (second registration by '{$owner}')");
            }
        }
        foreach ($surfaces as $surface) {
            self::$tabs[$surface][$key] = ['owner' => $owner, 'label' => $labelKey, 'render' => $render, 'permission' => $permission, 'order' => $order, 'after' => $after, 'visibleFor' => $visibleFor, 'opensFirst' => $opensFirst];
        }
    }

    /**
     * the feature tabs this admin may see on a surface, in order; each with a render closure (User, Request) => string
     *
     * @param  object|null  $admin  the panel user (anything with can(string): bool)
     * @return list<array{key:string,label:string,render:Closure,order:int}>
     */
    public static function forSurface(string $surface, ?object $admin): array
    {
        $tabs = [];
        foreach (self::tabsOn($surface) as $key => $tab) {
            if (! \App\Support\FeatureSwitch::ownerOn($tab['owner']) || in_array($key, self::BASE_KEYS_BY_SURFACE[$surface] ?? [], true) || ! self::allowed($tab['permission'], $admin)) {
                continue;
            }
            $tabs[] = ['key' => $key, 'label' => __($tab['label']), 'order' => $tab['order'], 'after' => $surface === self::SURFACE_PROFILE && in_array($tab['after'], self::ANCHORS, true) ? $tab['after'] : null, 'render' => self::renderer($tab['render'], $surface), 'visibleFor' => $tab['visibleFor'] ?? null, 'opensFirst' => (bool) ($tab['opensFirst'] ?? false)];
        }
        usort($tabs, fn ($a, $b) => [$a['order'], $a['key']] <=> [$b['order'], $b['key']]);

        return array_map(fn ($t) => ['key' => $t['key'], 'label' => $t['label'], 'render' => $t['render'], 'order' => $t['order']] + ($t['after'] !== null ? ['after' => $t['after']] : []) + ($t['visibleFor'] !== null ? ['visibleFor' => $t['visibleFor']] : []) + ($t['opensFirst'] ? ['opensFirst' => true] : []), $tabs);
    }

    /**
     * the feature tabs of the portal profile this admin may see in $portal (a registered panel), in order: the tabs of every portal and, for a
     * panel that draws them, the manager-only ones too
     *
     * @return list<array{key:string,label:string,render:Closure,order:int}>
     */
    public static function forPortal(string $portal, ?object $admin): array
    {
        $tabs = self::forSurface(self::SURFACE_PORTAL, $admin);
        if (\App\Http\Middleware\AuthenticateWeb::portalProfile($portal)['manager_tabs']) {
            $tabs = array_merge($tabs, self::forSurface(self::SURFACE_PORTAL_MANAGER, $admin));
        }
        usort($tabs, fn ($a, $b) => [$a['order'], $a['key']] <=> [$b['order'], $b['key']]);

        return $tabs;
    }

    /**
     * user_profile: the feature tabs this admin may see, in order
     *
     * @return list<array{key:string,label:string,after?:string}>
     */
    public static function visibleTo(?object $admin): array
    {
        return array_map(fn ($t) => ['key' => $t['key'], 'label' => $t['label']] + (isset($t['after']) ? ['after' => $t['after']] : []), self::forSurface(self::SURFACE_PROFILE, $admin));
    }

    /** user_profile: the body of feature tab $key, or null when it is not a feature tab this admin may see */
    public static function render(string $key, User $user, Request $request, ?object $admin): ?string
    {
        foreach (self::forSurface(self::SURFACE_PROFILE, $admin) as $tab) {
            if ($tab['key'] === $key) {
                return ($tab['render'])($user, $request);
            }
        }

        return null;
    }

    /** the view data every body of the portal profile starts from: the user and the portal it is drawn in (links out stay on that portal) */
    public static function portalData(User $user, Request $request): array
    {
        return ['user' => $user, 'profilePortalPrefix' => (string) $request->attributes->get('portal', '')];
    }

    /** who registered what on a surface: for the boot report and the tests */
    public static function registered(string $surface = self::SURFACE_PROFILE): array
    {
        return array_map(fn ($t) => $t['owner'], self::tabsOn($surface));
    }

    /** tests only */
    public static function flush(): void
    {
        self::$tabs = [];
        self::$renamed = [];
    }

    /** the tabs registered for this surface by name, and (off the portals) the ones registered for every user screen; the named one wins on a shared key */
    private static function tabsOn(string $surface): array
    {
        $own = self::$tabs[$surface] ?? [];
        if (! in_array($surface, self::PORTAL_SURFACES, true) && $surface !== self::SURFACE_ALL) {
            $own += self::$tabs[self::SURFACE_ALL] ?? [];
        }

        return $own;
    }

    private static function renderer(Closure $render, string $surface): Closure
    {
        return function (User $user, Request $request) use ($render, $surface): string {
            $body = $render($user, $request, $surface);

            return match (true) {
                $body instanceof View => $body->render(),
                $body instanceof Htmlable => $body->toHtml(),
                default => (string) $body,
            };
        };
    }

    private static function allowed(?string $permission, ?object $admin): bool
    {
        if ($permission === null) {
            return true;
        }

        return $admin !== null && ($admin->can($permission) || $admin->can('*'));
    }
}
