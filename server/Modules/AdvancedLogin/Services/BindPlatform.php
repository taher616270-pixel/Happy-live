<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Services;

use App\Contracts\Auth\BindsIdentity;
use App\Support\Auth\AuthMethodRegistry;
use Illuminate\Http\Request;

/**
 * The answer of `login.bind_asks_missing_method`, the question the base asks while it binds an identity (POST account/bind): does this
 * request name a platform that no sign-in method open right now serves? `social_type` is this feature's word, the platform a token belongs
 * to; the base does not know it. True when the name is not any open method's (unknown, right letters in the wrong case, the add-on is not
 * installed or is switched off) and when the value is not text, which names no platform. False when the request names none: the methods
 * judge their own fields then.
 */
final class BindPlatform
{
    public function __construct(private readonly AuthMethodRegistry $registry)
    {
    }

    public function namesNoOpenMethod(Request $request): bool
    {
        if (! $request->filled('social_type')) {
            return false;
        }
        if (! is_string($request->input('social_type'))) {
            return true;
        }

        foreach ($this->registry->available() as $method) {
            if ($method instanceof BindsIdentity && $method->carriesIdentity($request)) {
                return false;
            }
        }

        return true;
    }
}
