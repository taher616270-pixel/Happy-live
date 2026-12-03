<?php

namespace App\Admin\Controllers;

use App\Services\Auth\PanelPasswordReset;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * "Forgot password" of every panel's sign-in, by e-mail (PanelPasswordReset): the e-mail form, the link's new-password page and
 * the write. The pages exist only while the mail server really delivers; before that they are 404, like any page that is not there.
 * The panel a form belongs to is a key checked against the panels the platform knows - never an account type from the request.
 */
class PanelPasswordResetController extends Controller
{
    public function __construct(private readonly PanelPasswordReset $reset)
    {
    }

    public function form(Request $request)
    {
        abort_unless(PanelPasswordReset::available(), 404);
        $portal = $this->portalOf($request->query('portal', 'admin'));

        return view('panel.forgot', [
            'portal' => $portal,
            'sendUrl' => admin_url('password/forgot'),
            'loginUrl' => url(PanelPasswordReset::loginPathOf($portal)),
        ]);
    }

    public function send(Request $request)
    {
        abort_unless(PanelPasswordReset::available(), 404);
        $request->validate(['email' => ['required', 'string', 'max:255']]);
        $portal = $this->portalOf($request->input('portal', 'admin'));

        $this->reset->request((string) $request->input('email'), $portal, (string) $request->ip());

        // the one answer, whatever the address is
        return back()->with('status', __('dashboard.password_reset.sent'));
    }

    public function newPassword(Request $request, string $token)
    {
        abort_unless(PanelPasswordReset::available(), 404);
        if ($this->reset->portalOf($token) === null) {
            return redirect(admin_url('password/forgot'))->withErrors(['email' => __('dashboard.password_reset.invalid_link')]);
        }

        return response()->view('panel.password', [
            'changeUrl' => admin_url('password/reset'),
            'hidden' => ['token' => $token],
        ])->header('Cache-Control', 'no-store');
    }

    public function update(Request $request)
    {
        abort_unless(PanelPasswordReset::available(), 404);
        $data = $request->validate([
            'token' => ['required', 'string', 'max:128'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ]);

        $login = $this->reset->reset($data['token'], $data['password']);
        if ($login === null) {
            return redirect(admin_url('password/forgot'))->withErrors(['email' => __('dashboard.password_reset.invalid_link')]);
        }

        return redirect($login)->with('success', __('dashboard.password_reset.done'));
    }

    private function portalOf(mixed $key): string
    {
        abort_unless(is_string($key) && PanelPasswordReset::accountTypesOf($key) !== null, 404);

        return $key;
    }
}
