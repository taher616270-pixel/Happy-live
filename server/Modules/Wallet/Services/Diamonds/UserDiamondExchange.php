<?php

namespace Modules\Wallet\Services\Diamonds;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Enum\UserDiamondLogType;
use Modules\Wallet\Helpers\UserCoinLogHelper;
use Modules\Wallet\Services\Ledger\CoinCredit;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Modules\Wallet\Services\Ledger\LedgerEntry;
use Modules\Wallet\Support\UserDiamondRate;

/**
 * Diamonds -> coins for any user, whatever else the account is (a host's own user diamonds included; the host's earnings are another matter). Whole diamonds, whole coins: coins = floor(amount / rate), the diamonds that do not make a coin stay
 * with the user (only coins * rate is taken). The user row is locked, the balance checked on the locked row, both ledgers written in the
 * same transaction; the caller's idempotency key makes a repeated request answer the first one's result without moving anything.
 */
final class UserDiamondExchange
{
    public const OK = 'ok';
    public const NO_RATE = 'no_rate';
    public const INVALID_AMOUNT = 'invalid_amount';
    public const INSUFFICIENT = 'insufficient';
    public const TOO_SMALL = 'too_small';
    public const NOT_FOUND = 'not_found';
    /** No longer returned: any user's own diamonds convert, a host included (owner decision 11-14). Kept for the legacy caller's match. */
    public const HOST = 'host';

    /** the coins would take the user's balance past 9e15: nothing is written */
    public const COIN_CEILING = 'coin_ceiling';
    public const KEY_CONFLICT = 'key_conflict';

    /** @return array{status: string, diamonds_taken?: int, coins?: int, diamond_balance?: int, coin_balance?: int, replayed?: bool} */
    public function exchange(int $userId, mixed $amount, string $key): array
    {
        if (! is_numeric($amount) || (int) $amount != $amount || (int) $amount < 1) {
            return ['status' => self::INVALID_AMOUNT];
        }
        $amount = (int) $amount;
        $rate = UserDiamondRate::perCoin();
        if ($rate === null) {
            return ['status' => self::NO_RATE];
        }
        $quote = UserDiamondRate::quote($amount, $rate);
        if ($quote['coins'] < 1) {
            return ['status' => self::TOO_SMALL];
        }
        $ledgerKey = 'exchange:' . $key;

        try {
            return DB::transaction(function () use ($userId, $amount, $quote, $ledgerKey) {
                $row = DB::table('users')->where('id', $userId)->whereNull('deleted_at')->lockForUpdate()->first(['id', 'exchange_diamonds', 'coin_balance', 'type_user']);
                if ($row === null) {
                    return ['status' => self::NOT_FOUND];
                }
                // the key's own line answers first, on the locked row: a retry of a conversion that took the whole balance is a replay, not a refusal
                $replay = $this->replay($userId, $ledgerKey, $amount);
                if ($replay !== null) {
                    return $replay;
                }
                $before = (int) $row->exchange_diamonds;
                if ($amount > $before) {
                    return ['status' => self::INSUFFICIENT];
                }
                // the debit carries its own balance test: the affected rows are the answer, whatever else wrote the balance since the read
                $taken = DB::table('users')->where('id', $userId)->where('exchange_diamonds', '>=', (int) $quote['cost'])
                    ->update(['exchange_diamonds' => DB::raw('exchange_diamonds - ' . (int) $quote['cost'])]);
                if ($taken !== 1) {
                    return ['status' => self::INSUFFICIENT];
                }

                DB::table('f_wallet__diamond_logs')->insert([
                    'user_id' => $userId,
                    'type' => UserDiamondLogType::EXCHANGE->value,
                    'amount' => -$quote['cost'],
                    'balance_before' => $before,
                    'coins' => $quote['coins'],
                    'rate_n' => $quote['rate_n'],
                    'convert_bp' => $quote['bp'],
                    'from_user_id' => null,
                    'idempotency_key' => $ledgerKey,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $coinsBefore = (int) $row->coin_balance;
                $user = User::query()->whereKey($userId)->first();
                $coinsAfter = CoinCredit::add($user, $quote['coins']);
                $coinLogId = UserCoinLogHelper::logByType($userId, $quote['coins'], $coinsBefore, UserCoinLogType::EXCHANGE, null, -$quote['cost']);
                // the coins are minted against the burnt diamonds: the coin ledger's line (mint_exchange, counterparty burn:diamonds), tied to the diamond line by the same key
                CoinLedger::record(new LedgerEntry($userId, (int) $quote['coins'], (int) $coinsAfter, UserCoinLogType::EXCHANGE, $ledgerKey, $coinLogId));

                return [
                    'status' => self::OK,
                    'diamonds_taken' => $quote['cost'],
                    'coins' => $quote['coins'],
                    'diamond_balance' => $before - $quote['cost'],
                    'coin_balance' => (int) $coinsAfter,
                ];
            });
        } catch (\Modules\Wallet\Exceptions\BalanceCeilingExceeded) {
            // the transaction is rolled back (no diamond line, the key stays free): the coins would pass the largest balance
            return ['status' => self::COIN_CEILING];
        } catch (QueryException $e) {
            if (! self::isDuplicateKey($e)) {
                throw $e;
            }

            return $this->replay($userId, $ledgerKey, $amount) ?? throw $e;
        }
    }

    /** The first answer of a key already spent by this user (null when the key is new), for the caller to check before anything else. */
    public function existing(int $userId, string $key, int $amount): ?array
    {
        return $this->replay($userId, 'exchange:' . $key, $amount);
    }

    private function replay(int $userId, string $ledgerKey, int $amount): ?array
    {
        $line = DB::table('f_wallet__diamond_logs')->where('user_id', $userId)->where('idempotency_key', $ledgerKey)->first();
        if ($line === null) {
            return null;
        }
        $user = DB::table('users')->where('id', $userId)->first(['coin_balance']);
        $taken = (int) abs($line->amount);
        $coins = (int) $line->coins;
        // the same key for another amount is another operation: the first line's price is cost / coins, and the amount asked now must buy the same coins at it
        if ($coins < 1 || $amount < $taken || $amount >= $taken + intdiv($taken, $coins)) {
            return ['status' => self::KEY_CONFLICT];
        }

        return [
            'status' => self::OK,
            'replayed' => true,
            'diamonds_taken' => $taken,
            'coins' => $coins,
            'diamond_balance' => (int) $line->balance_before - $taken,
            'coin_balance' => (int) ($user->coin_balance ?? 0),
        ];
    }

    private static function isDuplicateKey(QueryException $e): bool
    {
        return (string) $e->getCode() === '23000' && str_contains($e->getMessage(), 'f_wallet__diamond_logs_user_key_unique');
    }
}
