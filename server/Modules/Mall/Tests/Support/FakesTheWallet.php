<?php

namespace Modules\Mall\Tests\Support;

use App\Support\FeatureCalls;
use Illuminate\Support\Facades\DB;

/** The three wallet calls the store pays through, answered from users.coin_balance, for a test that buys with the wallet feature not installed. */
trait FakesTheWallet
{
    protected function fakeWallet(): void
    {
        FeatureCalls::flush();
        // the registry is static: the next test's app boots the real wallet, which must not meet this one's fakes
        $this->beforeApplicationDestroyed(fn () => FeatureCalls::flush());
        FeatureCalls::register('wallet.coin_balance', 'mall', fn ($user) => (int) DB::table('users')->where('id', is_object($user) ? $user->id : $user)->value('coin_balance'));
        FeatureCalls::register('wallet.charge_coins', 'mall', function ($user, int $amount, string $reason, string $key, ?string $itemName = null) {
            $id = is_object($user) ? $user->id : $user;
            $taken = DB::table('users')->where('id', $id)->where('coin_balance', '>=', $amount)->decrement('coin_balance', $amount);

            return $taken ? ['balance' => (int) DB::table('users')->where('id', $id)->value('coin_balance'), 'ledger_id' => 7, 'replayed' => false] : null;
        });
        FeatureCalls::register('wallet.insufficient_response', 'mall', fn (int $required, int $available) => response()->json(['success' => false, 'required' => $required, 'available' => $available], 407));
    }
}
