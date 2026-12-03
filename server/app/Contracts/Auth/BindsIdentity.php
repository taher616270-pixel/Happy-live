<?php

declare(strict_types=1);

namespace App\Contracts\Auth;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * A sign-in method that can also BIND its identity to an account that is already signed in (a phone proved by a code, a Google account
 * by what Google signed). UserService::bind asks every available method, never naming one: the base does not know which identities exist.
 */
interface BindsIdentity
{
    /** Does this request carry what the method binds (a number, a token)? Judged from the request alone: nothing is verified here. */
    public function carriesIdentity(Request $request): bool;

    /** Does the user already hold this identity? */
    public function holdsIdentity(User $user): bool;

    /**
     * Verify and bind. Refusals are a bare \Exception with a fixed message.
     *
     * @return bool true when this method bound its identity to the user (the base stops asking the others)
     */
    public function bindIdentity(User $user, Request $request): bool;
}
