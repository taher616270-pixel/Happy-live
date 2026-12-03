<?php

namespace App\Admin\Controllers\Screens;

use App\Admin\Controllers\Concerns\AuthenticatesPanelStaff;
use App\Admin\Controllers\Concerns\PortalSessionAuthTrait;
use Encore\Admin\Controllers\AuthController as BaseAuthController;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * The login gate of a single-account-type portal (a feature's own panel, registered with AuthenticateWeb::registerPortal): one class
 *. The feature's AuthControllers were line-for-line copies apart from the portal's names (account type, URL helper, route
 * and view names), and had already drifted
 * once (a portal copy forgot to null the remember token on a password change, see PanelPasswordChangeRevokesRememberTokenTest).
 *
 * Each gate lets through ONE account type and has no sub account. The login page, where a login lands, logout and the locale switch are
 * PortalSessionAuthTrait, shared with tenant; postLogin and the settings flow are here, not AuthPortalTrait's (the
 * scoped portals have a sub account and a password recovery flow, these two do not).
 *
 * The portal is a property of the CLASS, never read from the request or the account: a subclass that forgets it fails on first use
 * (a typed property without a default) instead of letting one portal's accounts into another's gate.
 */
abstract class PortalStaffAuthController extends BaseAuthController
{
    use AuthenticatesPanelStaff;
    use PortalSessionAuthTrait;

    /** the key the owning feature registered the panel under: the first segment of its URLs and the prefix of its route names */
    protected string $portalSegment;

    /** the one account type this gate lets through */
    protected string $accountType;

    /** the view of the portal's login page (the feature's view namespace) */
    protected string $loginViewName;

    public function postLogin(Request $request)
    {
        $this->loginValidator($request->all())->validate();

        // The type check itself lives in AuthenticatesPanelStaff so this gate cannot drift from the others.
        $staff = $this->findPanelStaffByEmail((string) $request->input($this->username()), [$this->ownAccountType()]);

        if (!$staff || !Hash::check((string) $request->input('password'), $staff->password)) {
            return back()->withInput()->withErrors([
                $this->username() => $this->getFailedLoginMessage(),
            ]);
        }

        $this->signInPanelStaff($staff, $request->boolean('remember'));

        return $this->sendLoginResponse($request);
    }

    public function putSetting()
    {
        $user = Admin::user();

        // The settings form can change the password, so it asks for the CURRENT one (as the scoped forms do):
        // a stolen session alone must not be able to change it and lock the owner out. Checked before anything is touched,
        // and the type of the value is checked too (current_password[]= is a refusal, not a 500).
        // 5 wrong values in 15 minutes lock the form (CurrentPasswordAttempts): a stolen session cannot guess the password here
        $refusal = \App\Support\CurrentPasswordAttempts::refusal($user->getAuthIdentifier(), (string) session()->getId(), request('current_password'), $user->getAuthPassword(), trans('admin.password_incorrect'));
        if ($refusal !== null) {
            return back()->withInput()->withErrors(['current_password' => $refusal]);
        }

        $passwordChanges = \App\Admin\Fields\Password::changes(request('password'), $user->getAuthPassword());
        $userId = $user->getAuthIdentifier();
        $hashBefore = $user->getAuthPassword();

        $response = parent::putSetting();

        // a refused form (confirmation mismatch, ...) revokes nothing; session('errors') is not trusted for this: it also carries
        // the previous request's flash
        if ($passwordChanges) {
            \App\Support\PanelSessionBinding::endOtherSessionsIfThePasswordChanged($userId, $hashBefore);
        }

        if (session('errors')) {
            return $response;
        }

        return redirect($this->portalUrl('/'));
    }

    public function getSetting(Content $content)
    {
        $form = $this->settingForm();
        $form->tools(function (Form\Tools $tools) {
            $tools->disableList();
            $tools->disableDelete();
            $tools->disableView();
        });

        return $content
            ->title(__('My Account'))
            ->body($form->edit(Admin::user()->id));
    }

    protected function settingForm()
    {
        $form = \App\Admin\Fields\Password::settingsForm();
        $form->password('current_password', __('current password'))->rules('required');

        $form->setAction($this->portalUrl('update-setting'));

        $form->ignore(['password_confirmation', 'current_password']);

        $form->saving(function (Form $form) {
            if ($form->password && $form->model()->password != $form->password) {
                $form->password = Hash::make($form->password);
            }
        });

        $form->saved(function () {
            admin_toastr(trans('admin.update_succeeded'));

            return redirect($this->portalUrl('setting'));
        });

        return $form;
    }

    protected function ownAccountType(): string
    {
        return $this->accountType;
    }

    protected function subAccountType(): ?string
    {
        return null;
    }

    protected function homeRouteName(): string
    {
        return $this->portalPathSegment() . '.home';
    }

    protected function redirectSubManager($user, Request $request)
    {
        throw new \LogicException('This portal has no sub-account type.');
    }

    protected function portalUrl(string $path = ''): string
    {
        return portal_url($this->portalSegment, $path);
    }

    /** the first segment of the portal's URLs and the prefix of its route names */
    private function portalPathSegment(): string
    {
        return $this->portalSegment;
    }

    protected function ownLoginPathSegment(): string
    {
        return $this->portalPathSegment() . '/login';
    }

    protected function portalRootUrl(): string
    {
        return '/' . $this->portalPathSegment();
    }

    protected function loginView(): string
    {
        return $this->loginViewName;
    }

    protected function logoutFallbackUrl(): string
    {
        return config('admin.route.prefix');
    }
}
