<?php

namespace App\Admin\Controllers;

use Admin as GlobalAdmin;
use App\Admin\Controllers\Concerns\AuthenticatesPanelStaff;
use App\Models\Admin as ModelsAdmin;
use Encore\Admin\Form;
use Illuminate\Http\Request;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Models\Language;
use Encore\Admin\Controllers\AuthController as BaseAuthController;

class AuthController extends BaseAuthController
{
    use AuthenticatesPanelStaff;

    /** Accounts allowed through this gate — panel staff only. */
    private const ALLOWED_TYPES = ['employee'];

    public function putSetting()
    {
        $user = Admin::user();

        // The form changes the sign-in e-mail and the password, so a stolen session alone must not: the CURRENT password is asked first
        // (the gate of every portal's form; 5 wrong values in 15 minutes lock it), before anything is touched.
        $refusal = \App\Support\CurrentPasswordAttempts::refusal($user->getAuthIdentifier(), (string) session()->getId(), request('current_password'), $user->getAuthPassword(), trans('admin.password_incorrect'));
        if ($refusal !== null) {
            return back()->withInput()->withErrors(['current_password' => $refusal]);
        }

        $passwordChanges = \App\Admin\Fields\Password::changes(request('password'), $user->getAuthPassword());
        $userId = $user->getAuthIdentifier();
        $hashBefore = $user->getAuthPassword();
        $emailBefore = (string) $user->email;

        $response = parent::putSetting();

        if ($passwordChanges) {
            \App\Support\PanelSessionBinding::endOtherSessionsIfThePasswordChanged($userId, $hashBefore);
        }
        \App\Support\PanelSessionBinding::endOtherSessionsIfTheEmailChanged($userId, $emailBefore);

        return $response;
    }

    public function getLogin()
    {
        $languages = Language::nativeNames();
        $current = app()->getLocale();
        $test = request()->query('redirect_url');

        return view('login', compact('languages', 'current', 'test'));
    }



    public function postLogin(Request $request)
    {
        $this->loginValidator($request->all())->validate();

        // Panel staff are identified by type='employee'. Profit-sharing
        // accounts sign in through their own gates.
        // The condition itself lives in AuthenticatesPanelStaff so the /preview
        // door onto this same panel cannot drift away from it again.
        $admin = $this->findPanelStaffByEmail((string) $request->input('email'), self::ALLOWED_TYPES);

        // One message for "no such account", "wrong portal" and "wrong password": saying which would confirm the account exists.
        if (!$this->passwordMatches($admin, (string) $request->password)) {
            return back()->withInput()->withErrors([
                $this->username() => $this->getFailedLoginMessage(),
            ]);
        }

        // Login using the ID
        Auth::guard('admin')->loginUsingId($admin->id, $request->boolean('remember'));

        // Redirect
        return $this->sendLoginResponse($request);
    }

    public function sendLoginResponse(Request $request)
    {
        admin_toastr(trans('admin.login_successful'));

        $request->session()->regenerate();

        $user = Auth::guard('admin')->user();

        // No role sends anyone to another portal from here. This gate admits
        // type=employee only, and a feature portal admits its own type only, so the redirect
        // that used to send every holder of a portal role to that portal's home logged
        // the employee straight back out: a login loop. An employee holds that
        // role through the portal binding service and works
        // from this panel.
        $url = $this->getFirstUrl($user);

        // Honor the hidden `url` deep-link only when it points inside the admin
        // panel. Empty, "/admin", or any off-site value falls back to the user's
        // first permitted page — this stops the login from dumping the user on
        // the public marketing site and closes an open-redirect via `url`.
        // The rule itself now lives in AuthenticatesPanelStaff, because the
        // /preview gate had the same open redirect and no such guard.
        return redirect()->intended(
            $this->safeRedirectTarget($request->input('url'), '/admin', $url)
        );
    }



    public function getFirstUrl($user)
    {
        $permissionSlugs = $user->roles
            ->flatMap->permissions
            ->unique('id')
            ->pluck('slug');

        if ($permissionSlugs->isEmpty()) {
            return admin_url(); // fallback
        }

        $firstPermission = DB::table('admin_permissions')
            ->join('role_categories', 'admin_permissions.category', '=', 'role_categories.slug')
            ->whereIn('admin_permissions.slug', $permissionSlugs)
            ->where('admin_permissions.slug', 'like', 'browse-%')
            ->orderBy('role_categories.sort', 'asc')
            ->orderBy('admin_permissions.id', 'asc')
            ->select('admin_permissions.slug')
            ->first();


        // Fallback if no permission found
        $permissionSlug = $firstPermission->slug ?? 'browse-dashboard';

        $menuUrl = DB::table('admin_menu')
            ->where('permission', $permissionSlug)
            ->whereNotNull('uri')
            ->where('uri', '!=', '')
            ->value('uri');

        return $menuUrl ? admin_url($menuUrl) : admin_url();
    }

    public function getSetting(Content $content)
    {
        $form = $this->settingForm();
        $form->tools(
            function (Form\Tools $tools) {
                $tools->disableList();
                $tools->disableDelete();
                $tools->disableView();
            }
        );

        return $content
            ->title(__('My Account'))
            ->body($form->edit(Admin::user()->id));
    }

    protected function settingForm()
    {
        $form = \App\Admin\Fields\Password::settingsForm();
        $form->password('current_password', __('current password'))->rules('required');

        $form->setAction(admin_url('auth/setting'));

        $form->ignore(['password_confirmation', 'current_password']);

        $form->saving(function (Form $form) {
            if ($form->password && $form->model()->password != $form->password) {
                $form->password = Hash::make($form->password);
            }
        });

        $form->saved(function () {
            admin_toastr(trans('admin.update_succeeded'));

            return redirect(admin_url('auth/setting'));
        });

        return $form;
    }
}
