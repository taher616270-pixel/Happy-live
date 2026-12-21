<?php

namespace Modules\GamesUtd\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\DeviceSessionTokens;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Services\Wave\WaveTokenService;
use Modules\GamesUtd\Support\Studios\StudioRegistry;
use Modules\GamesUtd\Support\Wave\WaveSettings;

/**
 * What the app asks about the games studios: which are open (a number and a title) with the ids of their games, and
 * the link of a game that opens through this server.
 */
class StudioController extends Controller
{
    /** The host of the second studio's games; a game row that points anywhere else is never opened. */
    private const LAUNCH_HOST = 'wavegames.online';

    public function index(): JsonResponse
    {
        $studios = [];
        foreach (StudioRegistry::open() as $studio) {
            $studios[] = [
                'number' => $studio->number(),
                'title' => StudioRegistry::title($studio->code()),
                'launch' => $studio->launchMode(),
                'game_ids' => DB::table('all_games')->where('provider_code', $studio->code())->where('is_enable', true)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all(),
            ];
        }

        return response()->json(['success' => true, 'data' => ['studios' => $studios]]);
    }

    /**
     * The player's own wins that are held for an admin and not paid yet, so the app can show why the coins did not
     * arrive. Only his own lines, with the reason in one word.
     */
    public function held(Request $request): JsonResponse
    {
        $mine = DB::table('f_games_utd__wave_flows')->where('user_id', (int) $request->user()->id)->where('type', 2)->where('status', \Modules\GamesUtd\Entities\StudioFlow::HELD);
        $rows = (clone $mine)->orderByDesc('id')->limit(50)->get(['held', 'reason', 'created_at']);

        // The total covers all his held wins; the list is the newest 50.
        return response()->json(['success' => true, 'data' => [
            'total' => (int) (clone $mine)->sum('held'),
            'count' => (clone $mine)->count(),
            'wins' => $rows->map(fn ($r) => ['coins' => (int) $r->held, 'at' => (string) $r->created_at, 'reason' => $r->reason === \Modules\GamesUtd\Services\Studio\StudioWallet::NO_BET_LEFT ? 'review' : 'limit'])->all(),
        ]]);
    }

    public function launch(Request $request, WaveTokenService $tokens): JsonResponse
    {
        $data = $request->validate(['game_id' => 'required|integer|min:1', 'embed' => 'nullable|in:full,half']);
        $appToken = $request->user()->currentAccessToken();
        if (! DeviceSessionTokens::isSession($appToken)) {
            return response()->json(['success' => false, 'message' => __('games_utd::api.game_needs_sign_in')], 403);
        }

        $game = DB::table('all_games')->where('id', $data['game_id'])->where('is_enable', true)->first();
        $studio = $game === null ? null : StudioRegistry::get((string) $game->provider_code);
        if ($game === null || $studio === null || $studio->launchMode() !== 'token' || ! $studio->isOpen()) {
            return response()->json(['success' => false, 'message' => __('games_utd::api.game_not_available')], 404);
        }

        $parts = parse_url((string) $game->url);
        $gameId = (string) $game->custom_id;
        $key = WaveSettings::activeAppKey();
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || strtolower($parts['host'] ?? '') !== self::LAUNCH_HOST
            || isset($parts['query']) || isset($parts['user']) || preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $gameId) !== 1 || $key === null) {
            return response()->json(['success' => false, 'message' => __('games_utd::api.game_not_available')], 404);
        }

        // The game is tied to the app session that opened it and ends with it.
        $issued = $tokens->issue((int) $request->user()->id, $gameId, WaveSettings::env(), $appToken instanceof \Laravel\Sanctum\PersonalAccessToken ? (int) $appToken->id : null);
        $embed = $data['embed'] ?? 'full';
        $url = 'https://' . self::LAUNCH_HOST . ($parts['path'] ?? '') . '?' . http_build_query(['appKey' => $key, 'embed' => $embed, 'gameId' => $gameId, 'token' => $issued['token']]);

        return response()->json(['success' => true, 'data' => ['url' => $url, 'embed' => $embed, 'expires_at' => $issued['expires_at']]]);
    }
}
