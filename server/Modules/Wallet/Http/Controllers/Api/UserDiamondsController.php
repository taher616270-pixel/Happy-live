<?php

namespace Modules\Wallet\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Services\Diamonds\UserDiamondExchange;
use Modules\Wallet\Support\UserDiamondRate;

/** The signed-in user's own diamonds (the currency every user receives from gifts): the balance and price, the exchange for coins, the ledger. */
class UserDiamondsController extends Controller
{
    /** balance, the price (diamonds per coin; null = the administrator has not set one, the exchange is closed) */
    public function show(Request $request)
    {
        $rate = UserDiamondRate::perCoin();
        $balance = (int) DB::table('users')->where('id', $request->user()->id)->value('exchange_diamonds');

        return Common::apiResponse(1, '', [
            'balance' => $balance,
            'diamonds_per_coin' => $rate,
            'min_diamonds' => $rate,
            'can_exchange' => $rate !== null && $balance >= ($rate ?? PHP_INT_MAX),
        ], 200);
    }

    /** What an amount would give: the coins and the diamonds they cost (the rest stays), before the user confirms. */
    public function quote(Request $request)
    {
        $data = $request->validate(['amount' => 'required|integer|min:1']);
        $rate = UserDiamondRate::perCoin();
        if ($rate === null) {
            return Common::apiResponse(0, __('wallet::wallet.diamond_no_rate'), null, 422);
        }
        $quote = UserDiamondRate::quote((int) $data['amount'], $rate);

        return Common::apiResponse(1, '', ['coins' => $quote['coins'], 'diamonds_taken' => $quote['cost'], 'diamonds_per_coin' => $rate], 200);
    }

    public function exchange(Request $request, UserDiamondExchange $exchange)
    {
        // the attempt's one key travels in the Idempotency-Key header (the body's `key` is the same thing for a caller that cannot set headers)
        $request->merge(['key' => $request->header('Idempotency-Key') ?? $request->input('key')]);
        $data = $request->validate([
            'amount' => 'required|integer|min:1',
            'key' => ['required', 'string', 'min:8', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'expected_coins' => 'nullable|integer|min:0',
        ]);

        // a key already spent answers with its first result, before the price or the balance is looked at again
        $first = $exchange->existing((int) $request->user()->id, $data['key'], (int) $data['amount']);
        if ($first !== null) {
            return $this->answer($first);
        }

        // the coins the screen promised: a price that moved since then is answered with the new price instead of converting at it
        $rate = UserDiamondRate::perCoin();
        if (isset($data['expected_coins']) && $rate !== null && UserDiamondRate::quote((int) $data['amount'], $rate)['coins'] !== (int) $data['expected_coins']) {
            return Common::apiResponse(0, __('wallet::wallet.diamond_price_changed'), ['diamonds_per_coin' => $rate], 409);
        }

        return $this->answer($exchange->exchange((int) $request->user()->id, $data['amount'], $data['key']));
    }

    private function answer(array $result)
    {
        return match ($result['status']) {
            UserDiamondExchange::OK => Common::apiResponse(1, __('wallet::wallet.diamond_exchange_done'), [
                'diamonds_taken' => $result['diamonds_taken'],
                'coins' => $result['coins'],
                'diamond_balance' => $result['diamond_balance'],
                'coin_balance' => $result['coin_balance'],
                'replayed' => $result['replayed'] ?? false,
            ], 200),
            UserDiamondExchange::KEY_CONFLICT => Common::apiResponse(0, __('wallet::wallet.diamond_key_conflict'), null, 409),
            UserDiamondExchange::INSUFFICIENT => Common::apiResponse(0, __('wallet::wallet.diamond_insufficient'), null, 422),
            UserDiamondExchange::TOO_SMALL => Common::apiResponse(0, __('wallet::wallet.diamond_too_small'), null, 422),
            UserDiamondExchange::COIN_CEILING => Common::apiResponse(0, __('wallet::wallet.diamond_coin_ceiling'), null, 422),
            UserDiamondExchange::NO_RATE => Common::apiResponse(0, __('wallet::wallet.diamond_no_rate'), null, 422),
            default => Common::apiResponse(0, __('wallet::wallet.diamond_invalid_amount'), null, 422),
        };
    }

    public function log(Request $request)
    {
        $lines = DB::table('f_wallet__diamond_logs')
            ->where('user_id', $request->user()->id)
            ->orderByDesc('id')
            ->paginate(15, ['id', 'type', 'amount', 'balance_before', 'coins', 'created_at']);

        return Common::apiResponse(1, '', JsonResource::collection($lines->through(fn ($line): array => (array) $line)), 200);
    }
}
