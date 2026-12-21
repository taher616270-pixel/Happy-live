<?php

namespace Modules\GamesUtd\Http\Controllers;

use App\Exceptions\NotInfMoneyException;
use App\Helpers\Common;
use App\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Modules\GamesUtd\Support\ProviderWatch;
use Modules\GamesUtd\Support\WinMarker;
use Modules\GamesUtd\Support\WorldGame;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Services\Ledger\CoinCredit;
use Modules\Wallet\Services\Ledger\CoinDebit;
use Modules\Wallet\Services\Ledger\LedgerKey;

class LeaderCCgameController extends Controller
{

    private function json($errorCode = 0, $message = 'success', $data = [])
    {
        return response()->json([
            'errorCode' => $errorCode,
            'errorMsg'  => $message,
            'data'      => $data
        ]);
    }

    /**
     * Claims a provider order once, in the SAME transaction as the balance change. The unique index (endpoint,
     * order_id) of game_processed_orders decides: of two concurrent deliveries, the second sees a duplicate key after
     * the first commits. change-balance and make-up-orders share one claim.
     *
     * The order id is stored as its sha256, because the provider's ids are case-sensitive and may be longer than the
     * column, which is case-insensitive.
     *
     * @return bool true when THIS call claimed the order, false on a replay
     */
    private function claimOrder(string $orderId): bool
    {
        try {
            DB::table('game_processed_orders')->insert([
                'endpoint'   => 'leadercc_wallet',
                'order_id'   => hash('sha256', $orderId),
                'created_at' => now(),
            ]);

            return true;
        } catch (QueryException $e) {
            // MySQL/MariaDB 1062 = duplicate entry. Any other error is real, not a replay.
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                return false;
            }

            throw $e;
        }
    }

    /**
     * Takes the player's bet through the wallet's merged debit: the balance, the history line and the ledger line
     * change together in the caller's transaction. The order claim of the same transaction is what makes it happen
     * once.
     *
     * @return int the balance after the bet
     * @throws HttpResponseException 4004 when the balance does not cover it
     */
    private function takeBet(int $uid, int $coin): int
    {
        $user = User::withoutProfileAppends()->find($uid);
        // An amount above the limit of one wallet call can never be covered: the provider's "cannot pay" answer, not
        // a server error it would retry.
        if ($user === null || $coin > LedgerKey::MAX_COINS_PER_CALL) {
            throw new HttpResponseException($this->json(4004, 'Insufficient game coins'));
        }

        try {
            return CoinDebit::chargeMerged($user, $coin, UserCoinLogType::COIN_GAME);
        } catch (NotInfMoneyException) {
            throw new HttpResponseException($this->json(4004, 'Insufficient game coins'));
        }
    }

    /** Whether this order was paid by this player for exactly this amount. */
    private function worldOrderIsPaidBy(int $uid, int $coin, string $orderId): bool
    {
        return $orderId !== '' && DB::table('f_games_utd__world_purchases')
            ->where('order_hash', hash('sha256', $orderId))
            ->where('user_id', $uid)
            ->where('coins', $coin)
            ->exists();
    }

    /**
     * Charges a purchase of the virtual world through `wallet.charge_coins` with the reason `games-world-purchase`,
     * which the games_world add-on registers. The key is the order id, so a repeat never charges twice. A short
     * balance, a closed world and an amount over the limit of one wallet call get the "cannot pay" refusal; a wrong
     * order id and a key that holds another operation answer 4005.
     *
     * @return int the balance after the charge
     */
    private function takeWorldPurchase(int $uid, int $coin, string $orderId): int
    {
        // An order id of the world is always W + a uuid.
        if (preg_match('/^W[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $orderId) !== 1) {
            throw new HttpResponseException($this->json(4005, 'Invalid params'));
        }
        $key = 'gw:order:' . $orderId;
        $user = User::withoutProfileAppends()->find($uid);
        if ($user === null || $coin > LedgerKey::MAX_COINS_PER_CALL) {
            throw new HttpResponseException($this->json(4004, 'Insufficient game coins'));
        }
        // The games_world add-on registers the reason. Without it, or with it closed, the wallet does not know the
        // reason: the answer is a clear refusal and nothing is charged.
        if (! isset(\App\Support\FeatureSwitch::manifests()['games_world']) || ! \App\Services\AppFeatureService::isEnable('games_world')) {
            throw new HttpResponseException($this->json(4004, 'World purchases are closed'));
        }
        try {
            $charged = \App\Support\FeatureCalls::call('wallet.charge_coins', null, $user, $coin, 'games-world-purchase', $key);
        } catch (\Modules\Wallet\Services\Ledger\IdempotencyKeyConflict) {
            // The key already holds another operation of this player, such as another amount: a refusal, never a
            // success.
            throw new HttpResponseException($this->json(4005, 'Invalid params'));
        }
        if ($charged === null) {
            throw new HttpResponseException($this->json(4004, 'Insufficient game coins'));
        }

        return (int) $charged['balance'];
    }

    /**
     * Adds the provider's payout through CoinCredit: the balance, the history line and the ledger line change in the
     * caller's transaction.
     *
     * @return int the balance after the win
     * @throws HttpResponseException 10003 when the player is gone
     */
    private function payWin(int $uid, int $coin): int
    {
        $user = User::withoutProfileAppends()->find($uid);
        if ($user === null) {
            throw new HttpResponseException($this->json(10003, 'User not found'));
        }

        return (int) CoinCredit::credit($user, $coin, UserCoinLogType::COIN_GAME);
    }

    private function safe(callable $fn)
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            Log::error('LeaderCC failed', \App\Support\FailureForLog::of($e));

            return $this->json(500, 'Server error');
        }
    }


    public function userInformation(Request $request)
    {
        return $this->safe(function () use ($request) {

            if (!$request->uid || !$request->gameId || !$request->token) {
                return $this->json(4005, 'Missing parameters');
            }

            // `UserVip` belongs to the vip feature, which is optional: without it the relation does not exist.
            $with = ['profile:id,user_id,avatar'];
            if ((new User())->isRelation('UserVip')) {
                $with[] = 'UserVip:id,user_id,level';
            }
            $user = User::with($with)
                ->select('id', 'name', 'coin_balance')
                ->find($request->uid);

            if (!$user) {
                return $this->json(10003, 'user not found');
            }

            return $this->json(0, 'success', [
                'uid'      => $user->id,
                'nickname' => $user->name,
                'avatar'   => getImagePath(\App\Support\Avatar::of($user)),
                'coin'     => $user->coin_balance,
                'vipLevel' => $user->relationLoaded('UserVip') ? ($user->UserVip->level ?? 0) : 0,
                'water' => @$user->gamePercentage->percentageGame->percentage_game ?? 2.00,


            ]);
        });
    }


    public function updateGameCoin(Request $request)
    {
        return $this->safe(function () use ($request) {

            $required = ['orderId', 'gameId', 'roundId', 'uid', 'coin', 'type', 'rewardType', 'token', 'sign'];
            $missing = array_filter($required, fn($r) => !$request->filled($r) && $request->input($r) !== "0");
            if ($missing) return $this->json(4005, 'Invalid params');

            $type = (int)$request->type;
            if (!in_array($type, [1, 2])) {
                return $this->json(4005, 'Invalid type');
            }

            // The amount must be written as a whole positive number; it is checked before any cast, so "400.5" or
            // "1e3" is never rounded into a charge.
            if (WorldGame::is($request->input('gameId')) && (! is_scalar($request->input('coin')) || preg_match('/^[1-9][0-9]{0,17}$/', (string) $request->input('coin')) !== 1)) {
                return $this->json(4005, 'Invalid params');
            }

            // The world only charges. A win (type 2) on its game id would add coins with no charge behind them, so it
            // is refused first.
            if (WorldGame::is($request->input('gameId')) && $type !== 1) {
                return $this->json(4005, 'Invalid type');
            }

            $uid      = (int) $request->uid;
            $coin     = abs((int) $request->coin);

            // The player is checked first, so a zero-row update below can only mean a short balance.
            $current = DB::table('users')->where('id', $uid)->value('coin_balance');
            if ($current === null) {
                return $this->json(10003, 'User not found');
            }

            // A zero amount changes nothing and succeeds with the current balance. It is answered before the
            // sufficiency check: the update would report 0 affected rows, which reads as an empty wallet.
            if ($coin === 0) {
                return $this->json(0, 'success', ['coins' => (int) $current]);
            }

            // A repeat of an order this player already paid is answered before any switch: a closed games switch must
            // not turn a paid order into a refusal.
            if (WorldGame::is($request->input('gameId')) && $this->worldOrderIsPaidBy($uid, $coin, (string) $request->orderId)) {
                return $this->json(0, 'success', ['coins' => (int) $current]);
            }

            // A closed games switch stops new bets only (type 1, answered 4004). Wins and make-up orders still
            // settle.
            if ($type === 1 && !\App\Services\AppFeatureService::isEnable('games')) {
                return $this->json(4004, 'Games are closed');
            }

            // The claim, the balance and the record change in one short transaction. The claim comes first, so a
            // replay touches nothing. Every refusal throws, so the claim rolls back and a retry can still succeed (a
            // plain `return` would commit the claim).
            try {
                $result = DB::transaction(function () use ($uid, $coin, $type, $request) {
                    // A world order is claimed in its own namespace, so no other call can take its id first.
                    if (!$this->claimOrder(WorldGame::is($request->input('gameId')) ? 'world|' . $request->orderId : (string) $request->orderId)) {
                        return ['dup' => true];
                    }

                    // Charged under the world's own ledger type, not as a game bet.
                    $after = WorldGame::is($request->input('gameId'))
                        ? $this->takeWorldPurchase($uid, $coin, (string) $request->orderId)
                        : ($type == 1 ? $this->takeBet($uid, $coin) : $this->payWin($uid, $coin));

                    // A world purchase is not a bet: it is not written to the games' record, so the ranking, the
                    // profit and the win marks never see it.
                    if (WorldGame::is($request->input('gameId'))) {
                        // Ties the order to its payer: a retry is answered only for the same player.
                        DB::table('f_games_utd__world_purchases')->insert([
                            'user_id'    => $uid,
                            'order_hash' => hash('sha256', (string) $request->orderId),
                            'coins'      => $coin,
                            'created_at' => now(),
                        ]);

                        return ['after' => $after];
                    }

                    DB::table('coin_game_users')->insert([
                        'user_id'          => $uid,
                        'coins'            => $coin,
                        'app_profit_coins' => $coin,
                        'type'             => $type == 1 ? 0 : 1,
                        'game_id'          => $request->gameId,
                        'round_id'         => $request->roundId,
                        'order_id'         => $request->orderId,
                        'created_at'       => now(),
                        'updated_at'       => now()
                    ]);

                    // The mark describes the win for the admin; the balance and the answer do not depend on it.
                    if ($type == 2) {
                        WinMarker::record($uid, (string) $request->orderId, $request->gameId, $request->roundId, (int) $request->rewardType, $coin, WinMarker::SOURCE_CHANGE_BALANCE, $request->ip());
                    }

                    return ['after' => $after];
                });
            } catch (HttpResponseException $e) {
                return $e->getResponse();
            }

            if (isset($result['dup']) && WorldGame::is($request->input('gameId')) && !$this->worldOrderIsPaidBy($uid, $coin, (string) $request->orderId)) {
                // The order is claimed, but not by this payer for this amount: never a success, nothing moves.
                return $this->json(4005, 'Invalid params');
            }

            if (isset($result['dup'])) {
                // An order already settled: answer success with the current balance and move nothing. Never 4005,
                // because the provider retries on every answer except 4005.
                $coinBalance = DB::table('users')->where('id', $uid)->value('coin_balance');
                return $coinBalance === null
                    ? $this->json(10003, 'User not found')
                    : $this->json(0, 'success', ['coins' => (int) $coinBalance]);
            }

            $amountAfter = $result['after'];

            // One settled bet is one round played, counted once per order.
            if (WorldGame::is($request->input('gameId'))) {
                return $this->json(0, 'success', ['coins' => $amountAfter]);
            }

            if ($type == 1) {
                \App\Events\Users\UserActivity::dispatchAfterCommit($uid, 'games.match_played', 'games', 1, null, 'games.' . $request->orderId);
            }

            // Feeds the live ranking on a win (request type 2 is stored as type 1). A ranking failure never fails the
            // wallet call; game:backfill-ranking repairs a miss within 15 minutes.
            if ($type == 2) {
                try {
                    \App\Support\FeatureCalls::call('ranking_feed.game_played', null, $uid, $coin);
                } catch (\Throwable $e) {
                    Log::warning('GameRanking recordPlay failed', ['uid' => $uid, 'err' => $e->getMessage()]);
                }
            }

            // The relations are loaded here only, because a big win is rare.
            $gameMapWinCoins = Common::getConfig('game_map_win_coins') ?? 10000;
            if ($type == 2 && $coin >= $gameMapWinCoins) {
                $user = User::with([
                    'profile:id,user_id,avatar',
                    'nowGame:id,image',
                ])->find($uid);

                if ($user) {
                    $d = [
                        "messageContent" => [
                            "message" => "SBG",
                            "event"   => "game.win.event",
                            'uImage'  => \App\Support\Avatar::of($user) ?? 0,
                            'uName'   => $user->name ?? '',
                            'coins'   => numToStringNew($coin),
                            "gImage"  => @$user->nowGame?->image
                        ]
                    ];

                    dispatchJobToQueue(new \Modules\GamesUtd\Jobs\BroadcastGameWin($d), 'heavyProcessing');
                }
            }

            return $this->json(0, 'success', [
                'coins' => $amountAfter
            ]);
        });
    }


    public function makeUpOrders(Request $request)
    {
        return $this->safe(function () use ($request) {

            $validator = Validator::make($request->all(), [
                'orderId'     => 'required',
                'gameId'      => 'required',
                'roundId'     => 'required',
                'uid'         => 'required',
                'coin'        => 'required|numeric',
                'rewardType'  => 'required|integer',
                'sign'        => 'required'
            ]);

            if ($validator->fails()) {
                return $this->json(4005, 'Missing or invalid parameters', $validator->errors());
            }

            // The world never uses make-up-orders, and this call carries no token to prove the player, so it is
            // refused.
            if (WorldGame::is($request->input('gameId'))) {
                return $this->json(4005, 'Invalid params');
            }

            $uid      = (int) $request->uid;
            $coin     = abs((int) $request->coin);

            // make-up-orders carries no token by design, so the player is found by uid alone.
            $current = DB::table('users')->where('id', $uid)->value('coin_balance');
            if ($current === null) {
                return $this->json(10003, 'user not found');
            }

            if ($coin === 0) {
                return $this->json(0, 'success', ['coin' => (int) $current]);
            }

            try {
                $result = DB::transaction(function () use ($uid, $coin, $request) {
                    if (!$this->claimOrder((string) $request->orderId)) {
                        return ['dup' => true];
                    }
    
                    $after = $this->payWin($uid, $coin);

                    DB::table('coin_game_users')->insert([
                        'user_id'    => $uid,
                        'coins'      => $coin,
                        'app_profit_coins' => $coin,
                        'type'       => 1,
                        'game_id'    => $request->gameId,
                        'round_id'   => $request->roundId,
                        'order_id'   => $request->orderId,
                        'created_at' => now(),
                        'updated_at' => now()
                    ]);

                    $matched = WinMarker::record($uid, (string) $request->orderId, $request->gameId, $request->roundId, (int) $request->rewardType, $coin, WinMarker::SOURCE_MAKE_UP, $request->ip());

                return ['after' => $after, 'matched' => $matched];
            });
            } catch (HttpResponseException $e) {
                return $e->getResponse();
            }

            if (isset($result['dup'])) {
                // Already settled: move nothing and answer success (never 4005).
                $coinBalance = DB::table('users')->where('id', $uid)->value('coin_balance');
                return $this->json(0, 'success', ['coin' => (int) ($coinBalance ?? 0)]);
            }

            $amountAfter = $result['after'];
            // A make-up order is always stored as a win (type 1), so it feeds the live ranking. A ranking failure
            // never fails the wallet call.
            try {
                \App\Support\FeatureCalls::call('ranking_feed.game_played', null, $uid, $coin);
            } catch (\Throwable $e) {
                Log::warning('GameRanking recordPlay failed', ['uid' => $uid, 'err' => $e->getMessage()]);
            }

            // The win is paid and committed; this only tells the admins about one that needs a look.
            ProviderWatch::makeUp($uid, (string) $request->orderId, $request->gameId, $request->roundId, $coin, $result['matched']);

            return $this->json(0, 'success', ['coin' => $amountAfter]);
        });
    }

}
