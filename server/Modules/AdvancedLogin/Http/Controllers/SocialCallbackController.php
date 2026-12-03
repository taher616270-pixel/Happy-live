<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Http\Controllers;

use App\Support\Auth\AuthMethodRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Modules\AdvancedLogin\Services\Social\SocialLoginMethod;

/**
 * Where a platform sends the person back to (the redirect URI registered at the platform must be https for most of them): it only hands the
 * code and state over to the app by its own URL scheme. The scheme is the server's, never the request's, and only the three OAuth answer
 * keys are passed on.
 */
class SocialCallbackController extends Controller
{
    public function __invoke(Request $request, string $type)
    {
        $method = app(AuthMethodRegistry::class)->find($type);
        if (! $method instanceof SocialLoginMethod) {
            abort(404);
        }

        $query = http_build_query(array_map(
            fn ($v) => mb_substr((string) $v, 0, 2048),
            array_filter($request->only(['code', 'state', 'error']), 'is_scalar')
        ));
        $scheme = (string) config('advanced_login.social_scheme', 'appgo');

        return new Response('', 302, ['Location' => $scheme . '://social/' . $type . ($query === '' ? '' : '?' . $query), 'Cache-Control' => 'no-store']);
    }
}
