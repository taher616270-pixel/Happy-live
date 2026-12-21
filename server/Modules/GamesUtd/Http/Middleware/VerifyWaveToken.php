<?php

namespace Modules\GamesUtd\Http\Middleware;

use App\Models\User;
use App\Services\BanGuard;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\GamesUtd\Services\Wave\WaveTokenService;
use Modules\GamesUtd\Services\Wave\WaveWallet;
use Modules\GamesUtd\Support\Studios\WaveStudio;
use Modules\GamesUtd\Support\Wave\WaveSourceGuard;

/**
 * The gate of the second studio's two calls, which carry only `Authorization: Bearer <token>`, a token this server
 * signed (WaveTokenService). In this order:
 * - no Authorization header: 401;
 * - a closed studio (its switch, its key or the games switch): 233, so a running game stops;
 * - a token that is not valid, has expired, or whose session, environment or app session has ended: 233, the
 *   provider's "invalid token" status;
 * - a call the source check does not accept, or a studio with no source check set (WaveSourceGuard): 403, recorded
 *   with its address;
 * - a banned account: 233, and every session of the player ends.
 * The session is put on the request; the token is never logged.
 */
class VerifyWaveToken
{
    public function __construct(private readonly WaveTokenService $tokens)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        try {
            // A header with nothing usable in it is an invalid token (233); no header at all is 401.
            if ((string) $request->header('Authorization') === '') {
                return $this->refuse(401, 'Authorization token is required.');
            }

            if (! (new WaveStudio())->isSwitchedOn()) {
                return $this->refuse(233, 'Invalid or missing user information in the token.');
            }

            $session = $this->tokens->resolve((string) $request->bearerToken());
            if ($session === null) {
                return $this->refuse(233, 'Invalid or missing user information in the token.');
            }

            $why = WaveSourceGuard::refusal($request);
            if ($why !== null) {
                app(WaveWallet::class)->turnedAway($session, $why, $request->ip());

                return $this->refuse(403, 'Request refused.');
            }

            $user = User::withoutProfileAppends()->find($session->userId);
            if ($user !== null && app(BanGuard::class)->accountBanned($user)) {
                $this->tokens->closeForUser($session->userId);

                return $this->refuse(233, 'Invalid or missing user information in the token.');
            }

            $request->attributes->set('wave_session', $session);

            return $next($request);
        } catch (\Throwable $e) {
            Log::error('studio token check failed', ['exception' => get_class($e)]);

            return $this->refuse(500, 'Server error');
        }
    }

    private function refuse(int $status, string $message)
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }
}
