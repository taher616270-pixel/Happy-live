<?php

namespace App\Http\Middleware;

use Closure;
use Encore\Admin\Facades\Admin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use InvalidArgumentException;

class AuthenticateWeb
{
    /**
     * One row per admin panel, all sharing the `admin_users` table and the
     * `admin` guard — the only difference between panels is `type`.
     *
     * Want to add a 7th panel? Add ONE row here with:
     *   - segment  : the URI's first path segment for this panel, no slashes.
     *                Matched exactly (not startsWith/contains) so a segment
     *                like 'orders' can't also swallow /orders-archive/{id} or an
     *                /admin/orders-* page.
     *   - login    : the panel's login path (e.g. 'staff/login'), or null if the
     *                panel has no "already logged in, redirect off the login
     *                page" behaviour of its own.
     *   - types    : every admin_users.type this panel owns. Primary type
     *                first, then its sub-type if it has one.
     *   - kind     : the name PortalScope::kind() answers for this panel's accounts.
     *   - tenant   : true when types[0] owns a tree of accounts and the other types are its
     *                sub-accounts (PortalScope root helpers); owner_scoped: true when the
     *                panel is bounded by who OWNS a row, not by a territory.
     *   - user_profile_path : optional, the panel-relative path of an app user's profile inside this panel ('users/profile'), reached by the panel's primary
     *                account type only (userProfileUrl()); a panel with none sends its accounts to the platform panel's page.
     *   - owner_role : optional, the slug of a role whose accounts are mirrors of a row owner (the account that stands for the owner of an
     *                entity-like record): the sub-account lists and writes of the panels never include an account that holds it (ownerRoleSlugs()).
     *   - locale_path : optional, the panel's own language-switch endpoint (the language menu posts there; a panel with none uses the platform's).
     *   - menu_prefix : optional, the uri prefix of the platform admin's menu rows that belong to this panel's accounts only (menuPrefixes()): the
     *                sidebar hides such a row from anyone whose account type this panel does not own.
     *   - profile  : optional, how the panel's user profile page draws the features' tabs: ['manager_tabs' => bool (default true: the
     *                manager-only tabs too), 'opens_on' => ?string (the tab it opens on when the URL names none),
     *                'editable' => bool (default true: the profile offers an Edit link; false for a panel with no user edit form)] (portalProfile()).
     *   - home     : where a correctly-typed, already-logged-in user is sent
     *                if they open this panel's own login page. null if
     *                `login` is null.
     *   - message  : the error shown to a user of this panel's type when
     *                they get force-logged-out of a *different* panel.
     *   - message_overrides : [type => different message], only for a
     *                sub-type whose message genuinely differs from the
     *                primary type's (kept byte-for-byte, typo included; this
     *                refactor moves the logic, it does not correct panel copy).
     *   - shares_admin_base_path : true only if this panel is mounted at
     *                Encore's own admin_base_path() (today: 'admin')
     *                rather than its own hard prefix. That panel doesn't need a
     *                guest-redirect override below: admin_base_path() already
     *                resolves to the right login for it, prefix included.
     *
     * Adding the row here is not enough on its own:
     *   1. The panel's own route file/config still has to mount 'admin.auth'
     *      on its route group — this table only fires once a request reaches
     *      that middleware.
     *   2. If the panel needs the same per-request isolation as the
     *      registered panels, register `portal.type:<types>` on its route
     *      group too (see EnsureAdminPortalType).
     *   3. Widen AdminLoginGateTypeMatrixTest — its GATES and HOME_GATE
     *      constants — to cover the new panel. That matrix is what proves no
     *      type can cross into a panel it doesn't own.
     *   4. If step 2 applies, widen PortalTypeSeparationTest::PORTALS too.
     */
    private const PORTALS = [   // the platform panel: the one panel the base owns
        'admin' => [
            'segment' => 'admin',
            'login'   => 'admin/login',
            'types'   => ['employee'],
            'home'    => '/admin',
            'message' => 'Please login through Admin portal.',
            'shares_admin_base_path' => true,
        ],
    ];

    /** @var array<string,array<string,mixed>> the panels the features own: key => the same row shape as PORTALS */
    private static array $registered = [];

    /**
     * A feature that owns a panel (its own login, home and account types) registers one row here from its provider; the row has the
     * keys PORTALS documents. The same key again (a provider booting twice in one process) replaces the row.
     */
    public static function registerPortal(string $key, array $row): void
    {
        foreach (['segment', 'login', 'types', 'home', 'message'] as $required) {
            if (! array_key_exists($required, $row)) {
                throw new InvalidArgumentException("portal '{$key}' lacks '{$required}'");
            }
        }
        self::$registered[$key] = $row;
    }

    /**
     * The `kind` a registered panel names itself with, for the account type it owns (PortalScope::kind()); null when no registered
     * panel owns the type or the panel names no kind.
     */
    public static function kindOwning(?string $type): ?string
    {
        $type = self::normaliseType($type);
        foreach (self::$registered as $row) {
            if (isset($row['kind']) && in_array($type, $row['types'], true)) {
                return $row['kind'];
            }
        }

        return null;
    }

    /**
     * The account types of every registered panel that declares `tenant => true`: a scoped panel's primary type (types[0]) owns a tree
     * of accounts, and its other types are the sub-accounts of that root (PortalScope::tenantRootId()).
     *
     * @return list<string>
     */
    public static function tenantTypes(): array
    {
        $types = [];
        foreach (self::$registered as $row) {
            if (! empty($row['tenant'])) {
                array_push($types, ...$row['types']);
            }
        }

        return array_values(array_unique($types));
    }

    /** The key of every scoped panel. @return list<string> */
    public static function tenantPortalKeys(): array
    {
        return array_keys(array_filter(self::$registered, fn (array $row) => ! empty($row['tenant'])));
    }

    /** The delegate types of every scoped panel (its types after the primary): a sub account that rolls up to its parent. @return list<string> */
    public static function tenantSubTypes(): array
    {
        return array_values(array_diff(self::tenantTypes(), self::tenantRootTypes()));
    }

    /** The primary type of every scoped panel: the account that is its own tree root. @return list<string> */
    public static function tenantRootTypes(): array
    {
        $types = [];
        foreach (self::$registered as $row) {
            if (! empty($row['tenant'])) {
                $types[] = $row['types'][0];
            }
        }

        return array_values(array_unique($types));
    }

    /** The registered row of the scoped panel that names this kind, or null. @return array<string,mixed>|null */
    public static function tenantPortalOfKind(?string $kind): ?array
    {
        foreach (self::$registered as $row) {
            if (! empty($row['tenant']) && ($row['kind'] ?? null) === $kind) {
                return $row;
            }
        }

        return null;
    }

    /** The role slugs the registered panels declare as `owner_role`: the accounts holding one are not sub-accounts of anybody. @return list<string> */
    public static function ownerRoleSlugs(): array
    {
        $slugs = [];
        foreach (self::$registered as $row) {
            foreach ((array) ($row['owner_role'] ?? []) as $slug) {
                $slugs[] = (string) $slug;
            }
        }

        return array_values(array_unique($slugs));
    }

    /** Whether the panel of this kind is bounded by who OWNS a row (`owner_scoped => true`), not by a territory. */
    public static function isOwnerScopedKind(?string $kind): bool
    {
        foreach (self::$registered as $row) {
            if (! empty($row['owner_scoped']) && ($row['kind'] ?? null) === $kind) {
                return true;
            }
        }

        return false;
    }

    /** The row of the panel with this key (the base's or a registered one), or null. @return array<string,mixed>|null */
    public static function portal(string $key): ?array
    {
        return self::portals()[$key] ?? null;
    }

    /** The key of the panel that owns this account type (its primary type or its sub type), or null. */
    public static function portalKeyOwning(?string $type): ?string
    {
        $type = self::normaliseType($type);
        foreach (self::portals() as $key => $row) {
            if (in_array($type, $row['types'], true)) {
                return (string) $key;
            }
        }

        return null;
    }

    /** The URL segment of every scoped panel. @return list<string> */
    public static function tenantSegments(): array
    {
        $segments = [];
        foreach (self::$registered as $row) {
            if (! empty($row['tenant'])) {
                $segments[] = $row['segment'];
            }
        }

        return $segments;
    }

    /** A URL of the panel that owns this account type, from the path it registered under $what ('settings_path', 'logout_path'); null when it registered none. */
    public static function panelUrlFor(?string $type, string $what): ?string
    {
        $type = self::normaliseType($type);
        foreach (self::$registered as $key => $row) {
            if (isset($row[$what]) && in_array($type, $row['types'], true)) {
                return portal_url($key, $row[$what]);
            }
        }

        return null;
    }
    /**
     * The page of an app user inside the panel whose PRIMARY account type is $type (the row key `user_profile_path`, panel-relative, e.g. 'users/profile'),
     * or null when that account's panel names none: the caller falls back to the platform panel's own page.
     */
    public static function userProfileUrl(?string $type, int|string $id): ?string
    {
        $type = self::normaliseType($type);
        foreach (self::$registered as $row) {
            if (isset($row['user_profile_path']) && ($row['types'][0] ?? null) === $type) {
                return url($row['segment'] . '/' . ltrim($row['user_profile_path'], '/') . "/{$id}");
            }
        }

        return null;
    }

    /** The URL segment of every panel the installed features registered. @return list<string> */
    public static function registeredSegments(): array
    {
        return array_values(array_unique(array_map(fn (array $row) => (string) $row['segment'], self::$registered)));
    }

    /** Every account type the installed features' panels own: none of them sees the platform admin's menu tree. @return list<string> */
    public static function registeredTypes(): array
    {
        $types = [];
        foreach (self::$registered as $row) {
            array_push($types, ...$row['types']);
        }

        return array_values(array_unique($types));
    }

    /** The admin menu uri prefix each registered panel keeps for its own accounts. @return array<string,string> portal key => prefix */
    public static function menuPrefixes(): array
    {
        $out = [];
        foreach (self::$registered as $key => $row) {
            if (is_string($row['menu_prefix'] ?? null) && $row['menu_prefix'] !== '') {
                $out[$key] = $row['menu_prefix'];
            }
        }

        return $out;
    }

    /** How a panel's user profile page draws the features' tabs (see the row key `profile`); the defaults when the panel names nothing. @return array{manager_tabs:bool,opens_on:?string,editable:bool} */
    public static function portalProfile(string $key): array
    {
        $p = self::portal($key)['profile'] ?? [];

        return ['manager_tabs' => (bool) ($p['manager_tabs'] ?? true), 'opens_on' => is_string($p['opens_on'] ?? null) ? $p['opens_on'] : null, 'editable' => (bool) ($p['editable'] ?? true)];
    }

    /** The primary account type of a panel (the base's or a registered one), or null when there is no such panel. */
    public static function primaryTypeOf(string $key): ?string
    {
        return self::portal($key)['types'][0] ?? null;
    }


    /** @return array<string,array<string,mixed>> */
    private static function portals(): array
    {
        return self::PORTALS + self::$registered;
    }

    /** tests only */
    public static function flushRegisteredPortals(): void
    {
        self::$registered = [];
    }

    /**
     * Every admin_users.type the named panel owns, straight off PORTALS.
     *
     * This exists so a caller outside the routing layer -- a blade condition,
     * a sidebar filter -- can ask "is this actor one of mine?" without naming
     * a type. Spelling the token at the call site is what killed a
     * portal's bell and the platform panel's bell for as long as
     * accounts have carried a type at all: a stale spelling does not throw, it
     * just stops being true, silently, for everyone.
     *
     * Unknown panel keys throw rather than answering []. An empty allow-list
     * would make the caller's condition false for every user, which is exactly
     * the failure mode this accessor is here to remove.
     *
     * @return array<int, string>
     */
    public static function typesOwnedBy(string $portal): array
    {
        if (!isset(self::portals()[$portal])) {
            throw new InvalidArgumentException(
                "No panel '{$portal}' is registered in " . self::class . '::PORTALS.'
            );
        }

        return self::portals()[$portal]['types'];
    }

    /**
     * How a stored admin_users.type reads to every gate in this file. An account with NO type (NULL) belongs to no panel: the sign-in gate
     * admits type 'employee' only, so no other gate reads a blank type as the platform panel's own.
     */
    public static function normaliseType(?string $type): string
    {
        return $type ?? '';
    }

    public static function panelOwnsType(string $portal, ?string $type): bool
    {
        return in_array(self::normaliseType($type), self::typesOwnedBy($portal), true);
    }

    /**
     * A typed account the platform panel does not own belongs to a feature (a BD has no panel and no registered type, so no list of the
     * registered panels' types could name it). Asked the other way round on purpose: a feature added tomorrow is covered without a line here,
     * where a list that goes stale would let its accounts through silently. A blank type is no feature's account.
     */
    public static function ownedByAFeature(?string $type): bool
    {
        $type = self::normaliseType($type);

        return $type !== '' && ! self::panelOwnsType('admin', $type);
    }

    /**
     * Handle an incoming request.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure                 $next
     *
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        // From here to the end of the request, the bare auth() helper IS the
        // 'admin' guard: AuthManager::guard(null) re-reads the default guard
        // name on every single call, and shouldUse() sets it. ~100 bare
        // auth() calls across the portals depend on this
        // one line -- config/auth.php still says 'web' and always will.
        //
        // This used to be a raw write to the default-guard config key. It did
        // exactly the same thing, but no search for the Auth API could find
        // it, and that invisibility once produced a false "the
        // portals read the wrong guard" report that cost a full agent.
        // Equivalence of the two spellings is measured, not assumed, in
        // tests/Feature/Auth/GuardSwapIsLegibleTest.php, which also fails if
        // any middleware goes back to the invisible spelling.
        //
        // The switch is per-request: it writes to the config repository, not
        // to disk. Under Octane -- where the application object outlives the
        // request -- what keeps it per-request is Octane's own
        // CreateConfigurationSandbox listener, which hands each request a
        // clone of that repository. Same test pins that listener in place.
        Auth::shouldUse('admin');

        // decodedPath() for the same reason AdminRbacGuard uses it: the router
        // matches on the decoded path, so /%61dmin/... reaches the platform
        // panel while the raw path reads '%61dmin' and matches no portal rule
        // below -- no redirect, no forced logout, so a portal
        // session walks into /admin with its own cookie. The portal boundary
        // has to be computed from the same string the router routed on.
        $uri = $request->decodedPath();

        $user = Admin::user();

        // A session opened under an older password is over, whichever session driver stores it (redis on every real
        // deployment, so deleting rows from the sessions table revoked nothing). Only the device that changed the password
        // re-stamps its own session. See PanelSessionBinding.
        if ($user && $request->hasSession() && (!$this->recallerMatchesPassword($request, $user) || !\App\Support\PanelSessionBinding::holds($request->session(), $user))) {
            Admin::guard()->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $user = null;
        }

        // Panel staff carry type='employee'; an account with no type belongs to no panel.
        $userType = self::normaliseType($user?->type);

        if ($user) {
            foreach (self::portals() as $portal) {
                if (
                    $portal['login'] !== null
                    && Str::is($uri, $portal['login'])
                    && in_array($userType, $portal['types'], true)
                ) {
                    return redirect($portal['home']);
                }
            }

            // Known bug (found via the roles-screen login-page links):
            // the block below force-logs-out any session whose type doesn't match
            // the portal segment — but it ran on the login pages themselves too.
            // A logged-in employee simply visiting a portal's login page (e.g. to sign
            // into a portal account in a new tab) got its OWN session killed
            // before ever seeing the login form, since the types differ.
            // The login routes must stay visitable by anyone without touching
            // their existing session; only pages INSIDE a portal are guarded.
            // The "correct type on its own login page" redirect above is
            // untouched — this only widens the exclusion.
            $loginPaths = array_values(array_filter(array_column(self::portals(), 'login')));
            $isLoginPath = in_array($uri, $loginPaths, true);

            // Exact first-segment match: a portal's segment is its prefix,
            // and startsWith() would also swallow longer names that merely begin with it
            // and any admin page named after it.
            $portalSegment = explode('/', $uri)[0] ?? '';

            $currentPortal = null;
            foreach (self::portals() as $portal) {
                if ($portal['segment'] === $portalSegment) {
                    $currentPortal = $portal;
                    break;
                }
            }

            if (
                !$isLoginPath
                && $currentPortal !== null
                && !in_array($userType, $currentPortal['types'], true)
            ) {
                Admin::guard()->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                // Where the CURRENT SESSION's own type belongs — not the panel
                // it just got kicked out of. Falls back to 'admin' for any type
                // that owns none of these panels (e.g. 'administrator'), same
                // as the old bare `else` branch.
                $own = self::PORTALS['admin'];
                foreach (self::portals() as $portal) {
                    if ($portal['message'] === null) {
                        continue;
                    }
                    if (in_array($userType, $portal['types'], true)) {
                        $own = $portal;
                        break;
                    }
                }

                $message = __($own['message_overrides'][$userType] ?? $own['message']);

                return redirect('/' . $own['login'])->withErrors(['error' => $message]);
            }
        }

        $redirectTo = admin_base_path(config('admin.auth.redirect_to', 'auth/login'));
        $test = $request->getRequestUri();

        // Portal guests go to their own login. Prefix match on the FIRST segment
        // only — a portal's name appears inside many /admin/* page URIs,
        // and a contains() check sent
        // those guests to the portal login instead of /admin/login.
        $firstSegment = explode('/', $uri)[0] ?? '';
        foreach (self::portals() as $portal) {
            if (
                $portal['login'] !== null
                && empty($portal['shares_admin_base_path'])
                && $portal['segment'] === $firstSegment
            ) {
                $redirectTo = '/' . $portal['login'];
                break;
            }
        }

        if (Admin::guard()->guest() && !$this->shouldPassThrough($request)) {
            return redirect()->to($redirectTo . '?redirect_url=' . urlencode($test));
        }

        return $next($request);
    }
    /**
     * A session rebuilt from a remember-me cookie is good only while the cookie was made under the account's CURRENT password:
     * the guard checks the cookie's id and token only, and the Login event it then fires stamps the current digest, so the
     * session binding alone would bless a stolen cookie after a password change (wherever remember_token was not cleared).
     * The third segment of the recaller is the password hash the cookie was made under (Laravel's AuthenticateSession compares
     * the same).
     */
    private function recallerMatchesPassword($request, $user): bool
    {
        $guard = Admin::guard();
        if (!$guard->viaRemember()) {
            return true;
        }

        $cookie = $request->cookies->get($guard->getRecallerName());
        $hash = is_string($cookie) ? (explode('|', $cookie, 3)[2] ?? null) : null;

        return is_string($hash) && $hash !== '' && hash_equals((string) $user->getAuthPassword(), $hash);
    }

    /**
     * Determine if the request has a URI that should pass through verification.
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return bool
     */
    protected function shouldPassThrough($request)
    {
        // 下面的路由不验证登陆
        $excepts = config('admin.auth.excepts', []);

        array_delete($excepts, [
            '_handle_action_',
            '_handle_form_',
            '_handle_selectable_',
            '_handle_renderable_',
        ]);

        return collect($excepts)
            ->map('admin_base_path')
            ->contains(function ($except) use ($request) {
                if ($except !== '/') {
                    $except = trim($except, '/');
                }

                return $request->is($except);
            });
    }
}
