<?php

namespace App\Admin\Controllers\Concerns;

use Exception;
use App\Models\Admin;
use Encore\Admin\Form;
use App\Helpers\Common;
use Illuminate\Http\Request;
use Encore\Admin\Facades\Admin as AdminFacade;
use Encore\Admin\Layout\Content;
use App\Services\Otp\OtpCodes;
use App\Support\Otp\OtpChannels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use App\Models\Language;
use App\Http\Middleware\EnhancedMultiLanguage;

/**
 * The login/logout/recovery-code/
 * password-change flow shared by the login controllers of the portals the features register.
 *
 * Every method below is the same for every portal except a portal-specific string (URL prefix,
 * view name, session key, model class, config key), routed through the
 * abstract hooks. One genuine behavioural difference does NOT live here:
 *
 *  - The delegate (sub account) landing maps differ per portal (a portal may offer a
 *    sub account a landing page that another portal has no concept of), so they are
 *    NOT one shared list - each portal's is data in the portal login screen's
 *    subLandingMap(), reached through the redirectSubManager() hook.
 *
 * The recovery phone-number field (previously
 * Area-only, addPhoneFields()/phoneJs()) is now in BOTH portals' settings
 * form, optional in both (rules: 'nullable' - was 'required' by default, and
 * Area had already loosened its own copy to 'sometimes').
 *
 * Guarded by the portals' dedup trait guard test (traitPairs()['AuthController']).
 */
trait AuthPortalTrait
{
    use PortalSessionAuthTrait;

    /**
     * The account a password recovery is for: the e-mail, among the types THIS portal's gate lets through. The type is never
     * taken from the request: from the tenant page a platform or other portal's account was recoverable by naming its type.
     */
    private function recoverableAccount(mixed $email): ?Admin
    {
        if (!is_string($email) || trim($email) === '') {
            return null;
        }

        return Admin::where('email', mb_strtolower(trim($email)))->whereIn('type', $this->allowedAccountTypes())->first();
    }

    public function sendRecoveryCode(Request $request)
    {
        // ONE answer, 200 and the same body, for everything: a sent code, an unknown e-mail, an account of another portal, an
        // account with no number, the 2-minute wait, the daily cap, a failure. Any difference tells a stranger which e-mails
        // have an account (or that a code was just sent). Nothing is sent in the refused cases. The time is
        // levelled by FixedRecoveryResponseTime (a floor on the route), not by imitating work.
        $answer = fn () => Common::apiResponse(true, __('messages.code_is_sent_to_your_phone'));

        // a mail server that really delivers: the link goes to the account's e-mail (the same service as the platform panel's form)
        if (\App\Services\Auth\PanelPasswordReset::available()) {
            $portal = \App\Http\Middleware\AuthenticateWeb::portalKeyOwning($this->accountType());
            if ($portal !== null && is_string($request->input('email'))) {
                app(\App\Services\Auth\PanelPasswordReset::class)->request($request->input('email'), $portal, (string) $request->ip());
            }

            return Common::apiResponse(true, __('dashboard.password_reset.sent'));
        }

        // no feature registered a delivery channel: recovery by code is not offered, nothing is generated or sent
        $channel = OtpChannels::first();
        $auth = $this->recoverableAccount($request->input('email'));
        if (!$channel || !$auth || !$auth->phone) {
            return $answer();
        }

        $phone = $auth->phone_code . $auth->phone;
        try {
            // Container-resolved (not `new OtpCodes()`) so a test can bind
            // a mock and force a real, dynamic exception through this catch -
            // OtpCodes has no constructor dependencies, so this changes
            // nothing about how it behaves in production.
            app(OtpCodes::class)->sendOtpMessage($channel, $phone, (string) $auth->id, (string) $request->ip());
        } catch (Exception $exception) {
            // A rate-limit refusal is a bare Exception with a fixed message; anything else (generateOtp()'s save is a real DB
            // write) is a fault. Neither is forwarded: both are answered like a send, and the fault is logged.
            if (get_class($exception) !== Exception::class) {
                \Log::error('AuthPortalTrait::sendRecoveryCode failed', [
                    'error' => $exception->getMessage(),
                    'class' => get_class($exception),
                ]);
            }
        }

        return $answer();
    }

    public function changePasswordView(Request $request)
    {
        $current = app()->getLocale();

        return view($this->passwordView(), compact('current'));
    }

    public function verifyRecoveryCode(Request $request)
    {
        $email = $request->input('email');
        $code = $request->input('code');

        // One answer for "no such account here" and "wrong code": a different one tells a caller which e-mails have an account.
        $refusal = fn () => response()->json([
            'success' => false,
            'message' => __('api_responses.invalid_code'),
        ], 422);

        $auth = $this->recoverableAccount($email);
        if (!$auth || !$auth->phone || !is_string($code) || $code === '') {
            return $refusal();
        }

        $phone = $auth->phone_code . $auth->phone;

        // Valid for THIS account only (the code carries the account), counted per address, and spent in the same step: only the
        // request that really spent it proceeds (two parallel correct submissions cannot both pass).
        if (!(new OtpCodes())->redeem($phone, $code, (string) $auth->id, (string) $request->ip())) {
            return $refusal();
        }

        // Bind the coming password change to THIS account: only someone who
        // just passed OTP for it may change it.
        session([
            $this->pwResetSessionKey() => [
                'admin_id'   => $auth->id,
                'expires_at' => now()->addMinutes(10)->getTimestamp(),
            ],
        ]);

        $redirect = $this->portalUrl('change-password-view') . '?type=' . urlencode($auth->type);

        return response()->json([
            'success'  => true,
            'message'  => __('Verified successfully'),
            'redirect' => $redirect,
        ]);
    }

    public function changePassword(Request $request)
    {
        $request->validate(['password' => 'required|string|min:8']);

        $gate = session($this->pwResetSessionKey());
        if (!$gate || ($gate['expires_at'] ?? 0) < now()->getTimestamp()) {
            return redirect($this->portalUrl('login'))
                ->with('error', __('api_responses.invalid_code'));
        }

        $auth = Admin::find($gate['admin_id']);
        // Defence in depth: the gate was written for an account of this portal, but is checked again where the password is written.
        if (!$auth || !in_array($auth->type, $this->allowedAccountTypes(), true)) {
            session()->forget($this->pwResetSessionKey());

            return redirect($this->portalUrl('login'))
                ->with('error', __('User not found'));
        }

        $auth->password = Hash::make($request->password);
        $auth->save();
        session()->forget($this->pwResetSessionKey());

        // A recovery is what someone does after losing control of an account: whoever still holds a session or a remember-me
        // cookie of it must not survive the new password (the settings form does the same on a change).
        DB::table('admin_users')->where('id', $auth->id)->update(['remember_token' => null]);
        DB::table('sessions')->where('user_id', $auth->id)->delete();

        return redirect($this->portalUrl('login'))
            ->with('success', __('Password changed successfully. Please login with your new password.'));
    }

    public function postLogin(Request $request)
    {
        $request->validate([
            $this->username() => 'required|string',
            'password' => 'required|string',
        ]);

        // Panel staff are identified by type in allowedAccountTypes() (the portal's
        // own account and its sub account); the lookup itself lives in
        // AuthenticatesPanelStaff so this gate cannot drift from the others.
        $admin = $this->findPanelStaffByEmail((string) $request->input($this->username()), $this->allowedAccountTypes());

        // Defense in depth, not the primary guard: findPanelStaffByEmail() is a
        // raw DB::table() lookup (AuthenticatesPanelStaff, shared by the other
        // login gates) and does not honour deleted_at itself. A soft-deleted
        // account is already refused further down this same method -
        // App\Models\Administrator's SoftDeletes scopes every query the 'admin' guard's
        // provider makes, including loginUsingId()'s retrieveById(), so
        // signInPanelStaff() below would silently fail to establish a session
        // for this id and sendLoginResponse() would then refuse it with a
        // generic failed-login message. This explicit check exists only to
        // make that refusal immediate and specific (the one failed-login message,
        // matching the not-found case just above) instead of falling through
        // Hash::check(), PortalRoleHolders::ensureFor() and a silent
        // loginUsingId() no-op first.
        if (!$this->passwordMatches($admin, (string) $request->password)) {
            // one message for every refusal: saying which would confirm the account exists
            return back()->withInput()->withErrors([
                $this->username() => trans('auth.failed'),
            ]);
        }

        $this->signInPanelStaff($admin, $request->boolean('remember'));

        return $this->sendLoginResponse($request);
    }

    public function putSetting()
    {
        // The remember_token/sessions
        // revoke used to run HERE, before validation and before the
        // current_password Hash::check in settingForm()'s saving() hook -
        // proven exploitable: a PUT with a WRONG current_password was
        // correctly refused (no write), but this line had already nulled
        // remember_token and deleted every session row for the account,
        // repeatably, from a stolen session that doesn't even know the real
        // password. Moved into settingForm()'s saved() hook, which only
        // fires after a genuine successful save, and now actually checks
        // whether the password changed (Hash::check against the ORIGINAL
        // hash, captured before the saving() hook re-hashes it) instead of
        // comparing a plaintext submission to a bcrypt hash directly - that
        // comparison is never equal, so the revoke used to run on every save
        // regardless of whether the password genuinely changed.
        //
        // parent::putSetting()'s return value was
        // discarded here and this method unconditionally redirected to the
        // portal root regardless of outcome - a validation failure OR a
        // settingForm() saving()-hook refusal (the current_password gate)
        // was silently swallowed, the write never happened, and the caller
        // still saw what looks like a successful save. withErrors() flashes
        // 'errors' to the session synchronously when the refusal response is
        // built, so its presence here means parent::putSetting() actually
        // refused - return THAT response (redirect back with input + errors)
        // instead of masking it. Only a genuine success falls through to the
        // portal-root redirect this method always intended to send on save.
        $response = parent::putSetting();

        if (session('errors')) {
            return $response;
        }

        return redirect($this->portalUrl('/'));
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
            ->body($form->edit(AdminFacade::user()->id));
    }

    protected function settingForm()
    {
        $form = \App\Admin\Fields\Password::settingsForm();

        // This form can now also change
        // `phone` (the number reset codes are sent to), and
        // `password` is required on every save regardless of whether the
        // account holder actually meant to change it (pre-existing, this
        // form has never had a "leave password as-is" path). Either
        // change is a takeover-persistence primitive for someone who
        // stole a live session without the account's real password -
        // gated here behind Hash::check() against the CURRENT hash so a
        // stolen session alone cannot silently move where OTP codes land
        // or lock the real owner out.
        $form->password('current_password', __('current password'))->rules('required');

        $this->addPhoneFields($form, 'nullable');

        $form->setAction($this->portalUrl('update-setting'));

        $form->ignore(['password_confirmation', 'current_password']);

        // Shared with the saved() hook below via reference: whether this save
        // is a genuine password change, decided once here (against the
        // ORIGINAL hash, before it gets overwritten a few lines down) rather
        // than re-derived after the model has already been mutated.
        $passwordChanged = false;
        $hashBefore = '';

        $form->saving(function (Form $form) use (&$passwordChanged, &$hashBefore) {
            $hashBefore = (string) $form->model()->password;
            $currentPassword = request('current_password');
            // 5 wrong values in 15 minutes lock the form, even for the right password (CurrentPasswordAttempts)
            $refusal = \App\Support\CurrentPasswordAttempts::refusal($form->model()->getKey(), (string) session()->getId(), $currentPassword, $form->model()->password, trans('admin.password_incorrect'));
            if ($refusal !== null) {
                return back()->withInput()->withErrors(['current_password' => $refusal]);
            }

            // request('current_password')
            // is attacker-controlled shape, not just content - posting it as
            // an array (current_password[]=x) reached the (string) cast that
            // used to sit here, which raises "Array to string conversion" and
            // 500s instead of refusing normally. is_string() first, no cast.
            if (
                !is_string($currentPassword)
                || $currentPassword === ''
                || !Hash::check($currentPassword, $form->model()->password)
            ) {
                return back()->withInput()->withErrors([
                    'current_password' => trans('admin.password_incorrect'),
                ]);
            }

            if ($form->password) {
                // From what was POSTED: an untouched box (the dummy value) is
                // restored to the stored hash before this hook runs, and a hash is
                // not something Hash::check() can be asked about.
                $posted = request('password');
                $passwordChanged = is_string($posted)
                    && \App\Admin\Fields\Password::changes($posted, $form->model()->password)
                    && !Hash::check($posted, $form->model()->password);

                if ($form->model()->password != $form->password) {
                    $form->password = Hash::make($form->password);
                }
            }
        });

        $form->saved(function () use (&$passwordChanged, &$hashBefore) {
            // Only reachable after a genuine save (saving() above already
            // refused anything else) and only when the password itself
            // actually changed - not on every save regardless of intent, and
            // never on a refused attempt.
            if ($passwordChanged) {
                \App\Support\PanelSessionBinding::endOtherSessionsIfThePasswordChanged(AdminFacade::user()->getAuthIdentifier(), (string) $hashBefore);
            }

            admin_toastr(trans('admin.update_succeeded'));

            return redirect($this->portalUrl('setting'));
        });

        return $form;
    }

    /**
     * Optional on every portal. admin_users
     * carries `phone`/`phone_code` for every account type (root, sub-account types, ...).
     */
    protected function addPhoneFields(Form $form, $rules = 'nullable')
    {
        // 'nullable' alone (the "optional
        // in both portals" decision) only meant "no value required" - it did
        // not constrain the shape of a value that IS submitted. The pattern
        // matches "" too (nullable already covers empty submission letting
        // the field stay blank; the alternation keeps the format check from
        // rejecting that same empty string, since Laravel's 'nullable' only
        // skips later rules for a literal null, not an empty string).
        //
        // Rules passed as an ARRAY, not a single '|'-joined string: the regex
        // pattern itself contains a literal '|' (the empty-string
        // alternation), and Laravel's string-rule parser splits on every '|'
        // in the whole rule string, not just between rule names - a
        // 'required|regex:/^$|^[0-9]{4,15}$/' string silently became three
        // malformed fragments instead of two rules, which passed validation
        // for reasons that had nothing to do with the actual input (caught by
        // the phone/phone_code writes not landing in the DB despite no
        // reported validation error).
        $form->text('phone', __('Recovery phone number'))
            ->rules([$rules, 'regex:/^$|^[0-9]{4,15}$/'])
            ->attribute('id', 'phone-input')
            ->attribute('maxlength', 12)
            ->default(function ($form) {
                if ($form->model()->phone && $form->model()->phone_code) {
                    return $form->model()->phone;
                }
                return null;
            });

        $form->hidden('phone_code')
            ->rules(['nullable', 'regex:/^$|^\+[0-9]{1,4}$/'])
            ->default(function ($form) {
                return $form->model()->phone_code ?? '';
            });

        AdminFacade::script($this->phoneJs());
    }

    protected function phoneJs()
    {
        return <<<JS
            function initPhoneInputById(inputId, hiddenId) {
                const input = document.querySelector(inputId);
                const hidden = document.querySelector(hiddenId);
                if (!input || input.classList.contains('iti-initialized')) return;

                const iti = window.intlTelInput(input, {separateDialCode: true, utilsScript: "/vendor/intl-tel-input/js/utils.js"});
                input.classList.add('iti-initialized');

                if (input.value && hidden && hidden.value) iti.setNumber(hidden.value + input.value);

                input.addEventListener("countrychange", function () { if(hidden) hidden.value = "+" + iti.getSelectedCountryData().dialCode; });
                const form = input.closest('form');
                if(form && !form.classList.contains('phone-init')){
                    form.addEventListener('submit', function(){
                        // if(hidden) hidden.value = "+" + iti.getSelectedCountryData().dialCode;
                        // input.value = iti.getNumber(intlTelInputUtils.numberFormat.E164);
                                hidden.value = "+" + iti.getSelectedCountryData().dialCode;

                    });
                    form.classList.add('phone-init');
        }
    }

    function initAllPhones() { initPhoneInputById("#phone-input", "input[name='phone_code']"); }
    initAllPhones();
    $(document).on('pjax:complete', function () { setTimeout(initAllPhones, 100); });
    JS;
    }

    public function send_recovery_code_preview(Request $request)
    {
        $email = mb_strtolower(trim((string) $request->input('email')));
        $type = $request->input('type');


        // The ->where('type', $type) filter must exist on both portals.
        // Each account model's own global scope already pins every result to
        // its own type, so this cannot be bypassed by a crafted $type - it
        // exists so this endpoint refuses a caller who does not even know the
        // account's real type, rather than answering for any e-mail
        // regardless of what type the caller claims to be asking about.
        $user = \App\Models\AdminUser::ofType($this->accountType())->where('email', $email)->where('type', $type)->first();

        if (!OtpChannels::any() || !$user || !$user->phone) {
            return response()->json([
                'status'  => false,
                'message' => __('The user does not exist or has no recovery contact'),
            ]);
        }

        $masked = substr($user->phone_code . $user->phone, 0, -5) . '***';

        return response()->json([
            'status'        => true,
            'masked_number' => $masked,
            'message'       => __('The number data has been retrieved successfully'),
        ]);
    }

    protected function hasPermission($permission)
    {
        $user = AdminFacade::user();

        if ($user->can('*')) {
            return true;
        }

        if (is_null($permission)) {
            return true;
        }

        return $user->can('browse-' . $permission);
    }

    abstract protected function passwordView(): string;

    /** @return list<string> the account types this gate lets through */
    abstract protected function allowedAccountTypes(): array;

    /** The account type of this portal (the one the portal registered): every lookup is pinned to it. */
    abstract protected function accountType(): string;

    /** Session key binding a verified recovery code to a pending password change. */
    abstract protected function pwResetSessionKey(): string;

}
