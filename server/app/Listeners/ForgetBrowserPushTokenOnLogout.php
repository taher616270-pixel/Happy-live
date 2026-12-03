<?php

namespace App\Listeners;

use App\Models\AdminWebPushToken;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Cookie;

/**
 * A panel account signing out takes this browser's push token with it: the cookie set when the browser registered names the row, and only
 * the signing-out account's own row with that name goes. The account's other browsers keep theirs.
 */
class ForgetBrowserPushTokenOnLogout
{
    public function handle(Logout $event): void
    {
        // the panel's own session only: another guard's sign-out (the app's users) has no panel browser to forget
        if ($event->guard !== 'admin') {
            return;
        }
        $adminId = $event->user?->getAuthIdentifier();
        $hash = request()->cookie(AdminWebPushToken::BROWSER_COOKIE);
        if ($adminId === null || preg_match('/^[0-9a-f]{64}$/D', (string) $hash) !== 1) {
            return;
        }

        AdminWebPushToken::where('admin_id', $adminId)->where('token_hash', $hash)->delete();
        Cookie::queue(Cookie::forget(AdminWebPushToken::BROWSER_COOKIE));
    }
}
