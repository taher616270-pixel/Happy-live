<?php

namespace App\Admin\Controllers\Concerns;

use App\Http\Middleware\EnhancedMultiLanguage;
use App\Models\Language;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Http\Request;

/**
 * The part of a portal's login door that does not depend on how its accounts
 * are found or what its settings form asks:
 * the login page, where a successful login lands, logout, and the
 * locale switch. AuthPortalTrait (the scoped portals) uses it, and so do the other
 * portal Super Admin controllers, which keep their own postLogin() and
 * settings flow: those carry different security semantics (a single generic
 * failure message instead of 'unknown e-mail' / 'password incorrect', and
 * no current-password gate on the settings form) that are a product decision,
 * not something a refactor may pick.
 *
 * Pinned for all five portals by
 * tests/Feature/Portal/PortalAuthCharacterizationTest.
 */
trait PortalSessionAuthTrait
{
    public function locale()
    {
        $locale = request()->input('locale');

        if (Language::isEnabled(is_string($locale) ? $locale : null)) {
            return response('ok')->cookie(EnhancedMultiLanguage::COOKIE, $locale);
        }
    }

    /**
     * An 'employee' (Developer/staff) visiting this
     * login page must SEE the login form, not get bounced into the portal -
     * the roles-screen eye button opens this exact URL so an employee can
     * sign into a real scoped account. Only a session already of
     * THIS portal's own type gets redirected (it's already logged in here).
     */
    public function showLoginForm()
    {
        $user = AdminFacade::user();
        $uri = request()->path();

        if ($user && str_contains($uri, $this->ownLoginPathSegment()) && $user->type === $this->ownAccountType()) {
            return redirect($this->portalRootUrl());
        }

        $test = request()->query('redirect_url');
        $languages = Language::nativeNames();
        $current = app()->getLocale();

        return view($this->loginView(), compact('languages', 'current', 'test'));
    }

    public function sendLoginResponse(Request $request)
    {
        admin_toastr(trans('admin.login_successful'));

        $request->session()->regenerate();

        $user = $this->guard()->user();

        if (!$user) {
            return back()->withInput()->withErrors([
                $this->username() => $this->getFailedLoginMessage(),
            ]);
        }

        $type = $user->type;

        if ($type == $this->ownAccountType()) {
            return redirect()->route($this->homeRouteName());
        }

        if ($this->subAccountType() !== null && $type == $this->subAccountType()) {
            // A sub-manager is not guaranteed 'browse-dashboard', and the
            // home route aborts 403 when it is missing - unconditionally
            // sending every sub-account login there dead-ends restricted
            // accounts on an error page right after a successful login.
            return $this->redirectSubManager($user, $request);
        }

        $this->guard()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return back()->withInput()->withErrors([
            $this->username() => $this->getFailedLoginMessage(),
        ]);
    }

    public function logout(Request $request)
    {
        $this->getLogout($request);
        return redirect($this->portalUrl('login'));
    }

    /**
     * The vendor default (Encore\Admin\Controllers\AuthController::
     * getLogout()) also invalidates the session; both twins now match it
     * explicitly rather than depending on a vendor default neither advertises
     * depending on.
     */
    public function getLogout(Request $request)
    {
        $this->guard()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect($this->logoutFallbackUrl());
    }

    /** Own account type, e.g. a scoped panel's primary type. */
    abstract protected function ownAccountType(): string;

    /** Delegate account type, e.g. 'sub-account type'; null for a portal that has none. */
    abstract protected function subAccountType(): ?string;

    /** Named route for this portal's dashboard. */
    abstract protected function homeRouteName(): string;

    /**
     * Send a delegate (sub-account) login to the first screen its role
     * actually grants. The permission -> URL maps genuinely differ per portal, so
     * each portal supplies its own (the portal login screen's
     * subLandingMap(), data keyed by portal); this hook is where they are walked.
     */
    abstract protected function redirectSubManager($user, Request $request);

    /** This portal's URL helper (portal_url('<portal key>', ...)). */
    abstract protected function portalUrl(string $path = ''): string;

    /** The path substring identifying this portal's own login page. */
    abstract protected function ownLoginPathSegment(): string;

    /** Where an already-logged-in own-type session lands on the login page. */
    abstract protected function portalRootUrl(): string;

    abstract protected function loginView(): string;

    /** Where getLogout() sends the browser (the route prefix of the portal). */
    abstract protected function logoutFallbackUrl(): string;
}
