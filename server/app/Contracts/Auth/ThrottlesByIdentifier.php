<?php

declare(strict_types=1);

namespace App\Contracts\Auth;

use Illuminate\Http\Request;

/**
 * A sign-in method that names the value its attempts are rate-limited by (AuthRateLimiter): the normalised number a phone login is
 * guessed against, ... The base names no method: it asks the available ones.
 */
interface ThrottlesByIdentifier
{
    /** The value this method's request is about (already normalised so separator-padded variants collapse into one bucket), or null when the request carries none. */
    public function throttleIdentifier(Request $request): ?string;
}
