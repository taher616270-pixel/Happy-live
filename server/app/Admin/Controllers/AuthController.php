<?php

namespace App\Admin\Controllers;

use Admin as GlobalAdmin;
use App\Admin\Controllers\Concerns\AuthenticatesPanelStaff;
use App\Models\Admin as ModelsAdmin;
use Encore\Admin\Form;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request;
use Encore\Admin\Facades\Admin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use App\Models\Language;
use Encore\Admin\Controllers\AuthController as BaseAuthController;

class AuthController extends BaseAuthController
{
    use AuthenticatesPanelStaff;

    private const ALLOWED_TYPES = ['employee'];

    public function putSetting()
    {
        $user = Admin::user();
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

        $email = mb_strtolower(trim((string) $request->input('email')));
        // Keep the rejection generic in the browser, but log the exact reason so
        // an existing row that is soft-deleted or belongs to another portal is diagnosable.
        $row = DB::table('admin_users')->whereRaw('LOWER(TRIM(email)) = ?', [$email])->orderBy('id')->first(['id', 'email', 'type', 'deleted_at', 'password']);
        $admin = $this->findPanelStaffByEmail($email, self::ALLOWED_TYPES);

        if (!$this->passwordMatches($admin, (string) $request->password)) {
            Log::warning('ADMIN LOGIN REJECTED', [
                'email' => $row?->email ?? $email,
                'row_found' => $row !== null,
                'type' => $row?->type,
                'deleted' => $row?->deleted_at !== null,
                'reason' => $row === null ? 'not_found' : ($row->deleted_at !== null ? 'soft_deleted' : ($row->type !== 'employee' ? 'wrong_type' : 'password_mismatch')),
            ]);
            return back()->withInput()->withErrors([
                $this->username() => $this->getFailedLoginMessage(),
            ]);
        }

        \App\Http\Middleware\AdminPageProbe::mark('login_password_ok');
        Auth::guard('admin')->loginUsingId($admin->id, $request->boolean('remember'));
        \App\Http\Middleware\AdminPageProbe::mark('login_logged_in');
        return $this->sendLoginResponse($request);
    }

    public function sendLoginResponse(Request $request)
    {
        admin_toastr(trans('admin.login_successful'));
        $request->session()->regenerate();
        \App\Http\Middleware\AdminPageProbe::mark('login_session_regenerated');
        $user = Auth::guard('admin')->user();
        $url = $this->getFirstUrl($user);
        \App\Http\Middleware\AdminPageProbe::mark('login_first_url_ready');
        return redirect()->intended($this->safeRedirectTarget($request->input('url'), '/admin', $url));
    }

    public function getFirstUrl($user)
    {
        // One bounded SQL join fetching a single row. The old path lazy-loaded
        // every role and every permission model into memory on the login
        // request (diag=8: login died right after login_session_regenerated,
        // before login_first_url_ready, and the panel answered 502), and a
        // missing role_categories table or a metadata lock held by a boot
        // migration could stall or break the sign-in itself. Login must never
        // depend on this cosmetic first-page choice: any failure falls back
        // to the panel home.
        try {
            try {
                DB::statement('SET SESSION lock_wait_timeout = 3');
            } catch (\Throwable) {
                // Not MySQL, or the session refuses it: the join below still runs.
            }

            $menuUrl = DB::table('admin_role_users as ru')
                ->join('admin_role_permissions as rp', 'rp.role_id', '=', 'ru.role_id')
                ->join('admin_permissions as p', 'p.id', '=', 'rp.permission_id')
                ->leftJoin('role_categories as rc', 'rc.slug', '=', 'p.category')
                ->join('admin_menu as m', 'm.permission', '=', 'p.slug')
                ->where('ru.user_id', $user->id)
                ->where('p.slug', 'like', 'browse-%')
                ->whereNotNull('m.uri')
                ->where('m.uri', '!=', '')
                ->orderByRaw('COALESCE(rc.sort, 999999) asc')
                ->orderBy('p.id')
                ->value('m.uri');

            return $menuUrl ? admin_url($menuUrl) : admin_url();
        } catch (\Throwable $e) {
            Log::warning('ADMIN LOGIN FIRST URL FALLBACK', [
                'user_id' => $user->id ?? null,
                'error' => get_class($e) . ': ' . $e->getMessage(),
            ]);

            return admin_url();
        }
    }

    public function getSetting(Content $content)
    {
        $form = $this->settingForm();
        $form->tools(function (Form\Tools $tools) {
            $tools->disableList();
            $tools->disableDelete();
            $tools->disableView();
        });
        return $content->title(__('My Account'))->body($form->edit(Admin::user()->id));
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
