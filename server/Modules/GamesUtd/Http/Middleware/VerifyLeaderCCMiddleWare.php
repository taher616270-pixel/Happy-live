<?php

namespace Modules\GamesUtd\Http\Middleware;

use Modules\GamesUtd\Entities\GameProviderSetting;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\PersonalAccessToken;
use Modules\GamesUtd\Support\ProviderWatch;
use Modules\GamesUtd\Support\WorldGame;
use Modules\GamesUtd\Support\WorldLaunchToken;

class VerifyLeaderCCMiddleWare
{
    public function handle(Request $request, Closure $next)
    {
        $start = microtime(true);

        try {
         
            // decodedPath(), because the router matches on the decoded path: the raw one would miss every case of the
            // switch below.
            $path = ltrim(str_replace('api/', '', $request->decodedPath()), '/');

            // A games provider signs its calls with its app_key; a call is accepted on the key of any active provider
            // its signature matches. getByCode() returns null when the row does not exist.
            //
            // The virtual world signs with its own key, which is valid for the world's game id only, and a provider's
            // key is never valid for that id.
            $isWorld = WorldGame::is($request->input('gameId'));
            $activeKeys = [];
            if ($isWorld) {
                $worldKey = $this->worldKey();
                if ($worldKey !== null) {
                    $activeKeys['utd_world'] = $worldKey;
                }
            } else {
                foreach (['utd'] as $code) {
                    $p = \Modules\GamesUtd\Services\GameProviderSettingService::getByCode($code);
                    if ($p && $p->is_active && !empty($p->app_key)) {
                        $activeKeys[$code] = $p->app_key;
                    }
                }
            }

            if (empty($activeKeys)) {
                return response()->json([
                    'errorCode' => 4005,
                    'errorMsg'  => 'Game is not active now',
                ]);
            }

            // The controller answers a repeated order with success, so it is not stopped here.

            // The world reads a player and charges one (type 1), nothing else, and the player is a whole number.
            if ($isWorld) {
                if (!in_array($path, ['leader-cc-game/change-balance', 'leader-cc-game/get-user-info'], true)) {
                    return response()->json(['errorCode' => 4006, 'errorMsg' => 'Endpoint not allowed for this middleware']);
                }
                if (preg_match('/^[1-9][0-9]{0,17}$/D', (string) (is_scalar($request->input('uid')) ? $request->input('uid') : '')) !== 1
                    || ($path === 'leader-cc-game/change-balance' && (string) $request->input('type') !== '1')) {
                    return response()->json(['errorCode' => 4005, 'errorMsg' => 'Invalid params']);
                }
            }

            // The signature proves who called; the token proves the player. A token that does not resolve, or belongs
            // to another uid, answers 10003. make-up-orders has no token and is skipped.
            if ($isWorld) {
                // The world's token is checked after its signature.
            } elseif ($request->filled('token') && $request->has('uid')) {
                $userId = $this->findUserByToken($request->token);
                if (!$userId || $userId != $request->uid) {
                    return response()->json([
                        'errorCode' => 10003,
                        'errorMsg' => 'token/uid mismatch'
                    ]);
                }
            }

            switch ($path) {
                case 'leader-cc-game/change-balance':
                    $requiredParams = ['orderId', 'gameId', 'roundId', 'uid', 'coin', 'type', 'rewardType', 'token', 'sign'];
                    foreach ($requiredParams as $p) {
                        if (!$request->has($p)) {
                            return response()->json([
                                'errorCode' => 4005,
                                'errorMsg' => 'Missing signature parameters'
                            ]);
                        }
                    }
                    $rawBase =
                        $request->orderId .
                        $request->gameId .
                        $request->roundId .
                        $request->uid .
                        $request->coin .
                        $request->type .
                        $request->rewardType .
                        $request->token .
                        $request->input('winId', "") .
                        $request->input(\Modules\GamesUtd\Support\ProviderFields::SESSION_REF);
                    break;

                case 'leader-cc-game/get-user-info':
                    $requiredParams = ['gameId', 'uid', 'token', 'sign'];
                    foreach ($requiredParams as $p) {
                        if (!$request->has($p)) {
                            return response()->json([
                                'errorCode' => 4005,
                                'errorMsg' => 'Missing signature parameters'
                            ]);
                        }
                    }
                    $rawBase =
                        $request->gameId .
                        $request->uid .
                        $request->token .
                        $request->input(\Modules\GamesUtd\Support\ProviderFields::SESSION_REF, '');
                    break;

                case 'leader-cc-game/make-up-orders':
                    $requiredParams = ['orderId', 'gameId', 'roundId', 'uid', 'coin', 'rewardType', 'sign'];
                    foreach ($requiredParams as $p) {
                        if (!$request->has($p)) {
                            return response()->json([
                                'errorCode' => 4005,
                                'errorMsg' => 'Missing signature parameters'
                            ]);
                        }
                    }
                    $rawBase =
                        $request->orderId .
                        $request->gameId .
                        $request->roundId .
                        $request->uid .
                        $request->coin .
                        $request->rewardType .
                        $request->input('winId', '') .
                        $request->input(\Modules\GamesUtd\Support\ProviderFields::SESSION_REF, '');
                    break;

                default:
                    return response()->json([
                        'errorCode' => 4006,
                        'errorMsg' => 'Endpoint not allowed for this middleware'
                    ]);
            }

            // The first provider whose key matches is the caller; its code is kept on the request for later use.
            if ($isWorld) {
                // The world's fields are joined with a bar and the key comes last. The fields that move money are
                // checked to hold no bar, so one cannot be read as another.
                $rawBase = $this->worldRawBase($path, $request);
            }
            $suppliedSign = strtolower((string) $request->input('sign'));
            $matchedCode = null;
            foreach ($activeKeys as $code => $key) {
                if (hash_equals(strtolower(md5($rawBase . $key)), $suppliedSign)) {
                    $matchedCode = $code;
                    break;
                }
            }

            if ($matchedCode === null) {
                return response()->json([
                    'errorCode' => 10004,
                    'errorMsg' => 'Verify signature fail'
                ]);
            }

            // The world proves the player with its own launch token (WorldLaunchToken). One call needs no token: a
            // repeat of a charge this player already paid for the same amount, which moves nothing. Both are checked
            // after the signature.
            if ($isWorld
                && !($path === 'leader-cc-game/change-balance' && $this->worldOrderPaidBy($request))
                && !WorldLaunchToken::valid((string) $request->input('token', ''), (int) $request->uid)) {
                return response()->json([
                    'errorCode' => 10003,
                    'errorMsg' => 'token/uid mismatch'
                ]);
            }

            $request->attributes->set('game_provider_code', $matchedCode);

            $response = $next($request);

            // After the answer is made: a call from an address outside the saved list is told to the admins, never
            // refused. The world has a key of its own and does not call from the studio's servers.
            if (! $isWorld) {
                ProviderWatch::call($request);
            }
        } catch (\Throwable $e) {
            // The cause goes to the log, never to the caller.
            Log::error('leader-cc middleware failed', ['exception' => get_class($e), 'message' => $e->getMessage()]);

            return response()->json([
                'errorCode' => 5000,
                'errorMsg' => 'Internal server error',
            ]);
        }

        $duration = microtime(true) - $start;


        return $response;
    }

    /** The cache key of a token's user. Public, because code that removes a token must forget the same key. */
    public static function tokenCacheKey(string $token): string
    {
        $token = urldecode($token);
        $plainToken = strpos($token, '|') !== false
            ? explode('|', $token, 2)[1]
            : $token;

        // Hashed, so the raw token is never in the cache.
        return 'leadercc:token:' . hash('sha256', $plainToken);
    }

    /**
     * Whether the call repeats a world charge this player already paid for the same amount. Such a call moves
     * nothing, so it needs no token: the world repeats an unanswered charge later, when the token may have expired.
     */
    private function worldOrderPaidBy(Request $request): bool
    {
        $orderId = (string) $request->input('orderId');
        $coin = $request->input('coin');
        if ($orderId === '' || !is_scalar($coin) || preg_match('/^[1-9][0-9]{0,17}$/D', (string) $coin) !== 1) {
            return false;
        }

        return DB::table('f_games_utd__world_purchases')
            ->where('order_hash', hash('sha256', $orderId))
            ->where('user_id', (int) $request->input('uid'))
            ->where('coins', (int) $coin)
            ->exists();
    }

    /** The world's signing key (config games_world.key); anything under 16 characters is no key. */
    private function worldKey(): ?string
    {
        $key = config('games_world.key');

        return is_string($key) && strlen($key) >= 16 ? $key : null;
    }

    /**
     * The string the world signs: the fields in the provider's order, with a bar after each. The caller appends the
     * key.
     */
    private function worldRawBase(string $path, Request $request): string
    {
        $fields = $path === 'leader-cc-game/get-user-info'
            ? [$request->gameId, $request->uid, $request->token, $request->input(\Modules\GamesUtd\Support\ProviderFields::SESSION_REF, '')]
            : [$request->orderId, $request->gameId, $request->roundId, $request->uid, $request->coin, $request->type, $request->rewardType,
                $request->token, $request->input('winId', ''), $request->input(\Modules\GamesUtd\Support\ProviderFields::SESSION_REF)];

        return implode('|', array_map(fn ($f) => is_scalar($f) ? (string) $f : '', $fields)) . '|';
    }
    public function findUserByToken($token): mixed
    {
        $token = urldecode($token);
        if (strpos($token, '|') !== false) {
            [$_, $plainToken] = explode('|', $token, 2);
        } else {
            $plainToken = $token;
        }

        // The game client sends many calls with the same token, so its user is cached for a short time. A miss is
        // cached too.
        $cacheKey = self::tokenCacheKey($token);

        $resolved = Cache::remember($cacheKey, 60, function () use ($plainToken) {
            $personalToken = PersonalAccessToken::findToken($plainToken);
            // 0 means "no such token": Cache::remember reads null as a miss and would ask again every time.
            return $personalToken ? $personalToken->tokenable_id : 0;
        });

        return $resolved === 0 ? null : $resolved;
    }




}
