<?php

namespace App\Admin\Controllers\Concerns;

use App\Services\Admin\PortalRoleHolders;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * The single definition of "which admin_users row, of which type, may sign
 * into which of the panels that share this guard and this table":
 *
 *   - /admin/login          App\Admin\Controllers\AuthController          (employee)
 *   - every other portal's login (/<portal>/login): the controller of the feature that registers the portal (AuthenticateWeb::registerPortal)
 *
 * /admin is the platform's own surface (its own pricing and payout screens);
 * every other kind of account owns a portal of its own instead and signs in there.
 *
 * The gates had drifted apart: one called guard()->attempt() with no type condition, so every portal account walked into the full panel
 * through it; each role portal
 * authenticated first and only rejected the wrong type afterwards, in
 * sendLoginResponse(), by logging the session straight back out. Routing
 * every gate's candidate lookup through findPanelStaffByEmail() - with each
 * gate naming its OWN accepted types at the call site - is the point of this
 * trait: a future change to who counts as panel staff cannot reach one door
 * and miss another, and no gate ever establishes a session for a type it
 * does not own in the first place.
 */
trait AuthenticatesPanelStaff
{
    /** the one field every panel's sign-in form posts: the account's e-mail */
    protected function username()
    {
        return 'email';
    }

    /**
     * The login form's validator: both fields are text, so a field posted as an array (email[]=1) is a validation
     * message on the form like any other wrong input, not a conversion error.
     */
    protected function loginValidator(array $data)
    {
        return \Illuminate\Support\Facades\Validator::make($data, [
            $this->username() => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);
    }

    /**
     * The panel-staff row with this e-mail (the sign-in of every panel's accounts) whose type is one of $types, or null when the account
     * does not exist or belongs to a different portal. The address is compared in lower case, the way it is stored.
     *
     * Every login gate across the panels passes ITS OWN accepted types explicitly - never inferred, never defaulted: a gate can only
     * ever admit the types it names, and that list is readable at the call site. A caller must not tell the client which part failed
     * (no such row, a row of another portal): either answer would confirm that the address has an account.
     */
    protected function findPanelStaffByEmail(string $email, array $types): ?object
    {
        $email = mb_strtolower(trim($email));
        if ($email === '') {
            return null;
        }

        // Legacy rows may contain mixed-case or padded addresses. Compare
        // normalized values so the login lookup agrees with postLogin() and
        // the diagnostic query, without rewriting any stored account data.
        return DB::table('admin_users')
            ->whereRaw('LOWER(TRIM(email)) = ?', [$email])
            ->whereIn('type', $types)
            ->whereNull('deleted_at')
            ->first();
    }

    /**
     * Is $password the one of $staff? Always costs one hash comparison, also when there is no such account (against a fixed
     * throw-away hash): the answer time must not say whether the address has an account.
     */
    protected function passwordMatches(?object $staff, string $password): bool
    {
        // the hash of a random string nobody knows; computed once per process with the app's own hasher cost
        static $dummy = null;
        $dummy ??= Hash::make(bin2hex(random_bytes(16)));

        $matches = Hash::check($password, $staff?->password ?? $dummy);

        return $staff !== null && $matches;
    }

    /**
     * Open the session for a row whose type and password the gate has already
     * checked. A portal account missing its role gets it first
     * (PortalRoleHolders): whatever path created it without one, it heals the
     * moment it signs in instead of landing in a portal where every write
     * silently fails.
     */
    protected function signInPanelStaff(object $staff, bool $remember): void
    {
        PortalRoleHolders::ensureFor((int) $staff->id);

        Auth::guard('admin')->loginUsingId($staff->id, $remember);
    }

    /**
     * Where a login is allowed to send the browser.
     *
     * Both gates accept a hidden `url` field / query param and used to hand it
     * straight to redirect()->intended(), which is an open redirect: the login
     * form will bounce the visitor anywhere the attacker names.
     *
     * Only a deep link that actually points inside this panel is honoured;
     * anything else - empty, off-site, protocol-relative, or the panel root -
     * falls back to $fallback.
     *
     * $prefix is the panel root without a trailing slash ('/admin'). Requiring the trailing slash is what rejects both the
     * bare root and lookalikes such as '/adminevil.com'.
     */
    protected function safeRedirectTarget(?string $requested, string $prefix, string $fallback): string
    {
        $requested = (string) $requested;

        return str_starts_with($requested, $prefix . '/') ? $requested : $fallback;
    }
}
