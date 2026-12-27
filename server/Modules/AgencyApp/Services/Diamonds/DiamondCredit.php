<?php

namespace Modules\AgencyApp\Services\Diamonds;



use Modules\Wallet\Services\Ledger\LedgerKey;
use Modules\Wallet\Services\Ledger\IdempotencyKeyConflict;
use Modules\AgencyApp\Enum\UserDiamondLogType;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * THE way received diamonds are added to a user (WLT-3c), the diamond counterpart of CoinCredit.
 *
 * It writes the two things a gift to a receiver used to write apart, in ONE transaction: the counters on `users`
 * (total_diamond_received, exchange_diamonds, the target flag) and the ledger line in `user_diamond_logs`. Nothing
 * else moves here: the monthly bucket, the unit-target accrual and the level upgrade stay with their callers.
 *
 * Order matters, exactly as in CoinDebit: the key is claimed FIRST, as the ledger line (UNIQUE (user_id,
 * idempotency_key)), and the users UPDATE runs only for a receiver whose claim went in. A repeat is a `replayed`
 * receipt and moves nothing; the same key for a DIFFERENT type or amount throws IdempotencyKeyConflict. No
 * INSERT IGNORE and no multi-row INSERT (a duplicate must be seen per receiver, never swallowed).
 *
 * The key is per receiver, not per send: the same key may be used for every receiver of one send, because the
 * uniqueness is (user_id, key).
 *
 * Which currency a line is in follows what the UPDATE did, not a read taken before it: after the UPDATE the row is
 * still locked by this transaction, so the receiver read back is the one the condition was evaluated on.
 * One rule for both doors: exchangeable when the receiver is in no agency (agency_id = 0), whatever else he is (owner
 * 11-14: a charge agency's owner or a BD who is no host gets user diamonds and exchanges them like anyone; Wallet
 * f8426ac8b9 dropped mayExchange). users.type_user is a label and is not read.
 *
 * `diamond_before` has one meaning per currency: the exchange_diamonds balance before the credit for diamond_user, the
 * receiver's diamonds received this month before the credit for diamond_host (what the old writer stored for everyone).
 */
final class DiamondCredit
{
    public static function credit(int $userId, int $diamonds, UserDiamondLogType $type, string $key, ?int $fromUserId = null, ?float $coin = null): DiamondReceipt
    {
        return self::apply([$userId], $diamonds, $type, $key, $fromUserId, $coin)[$userId];
    }

    /**
     * One send to several receivers (a room gift to every mic): a claim per receiver, ONE counter UPDATE for those
     * whose claim went in. Claims are taken in id order (the caller's gift transaction sorts the same way).
     *
     * @param  array<int, int>  $userIds
     * @return array<int, DiamondReceipt> keyed by user id
     */
    public static function creditMany(array $userIds, int $diamonds, UserDiamondLogType $type, string $key, ?int $fromUserId = null, ?float $coin = null): array
    {
        return self::apply($userIds, $diamonds, $type, $key, $fromUserId, $coin);
    }

    private static function apply(array $userIds, int $diamonds, UserDiamondLogType $type, string $key, ?int $fromUserId, ?float $coin): array
    {
        if ($diamonds < 1) {
            throw new \InvalidArgumentException('a diamond credit must be at least one diamond');
        }
        // An exchange or an admin correction is not a receipt of diamonds: each has its own door.
        if ($type === UserDiamondLogType::EXCHANGE || $type === UserDiamondLogType::ADMIN_ADJUSTMENT) {
            throw new \InvalidArgumentException($type->value . ' is not a receipt of diamonds');
        }
        LedgerKey::assertAmount($diamonds);
        LedgerKey::assertValid($key);
        $ids = array_values(array_unique(array_map('intval', $userIds)));
        // Not guarded by a test: the claims are single-row inserts and the one UPDATE locks its rows in index order, so
        // the sort is extra care, not what prevents a deadlock here.
        sort($ids);
        if ($ids === [] || $ids[0] < 1) {
            throw new \InvalidArgumentException('a diamond credit needs at least one real receiver');
        }

        return DB::transaction(function () use ($ids, $diamonds, $type, $key, $fromUserId, $coin) {
            $meta = $type->meta();
            $receipts = [];
            $claimed = [];

            foreach ($ids as $id) {
                try {
                    $ledgerId = DB::table('user_diamond_logs')->insertGetId([
                        'user_id' => $id,
                        'amount' => $diamonds,
                        'coin' => $coin,
                        'diamond_before' => 0,
                        'type' => $type->value,
                        'sub_type' => $meta['sub_type'],
                        'item_name' => $meta['item_name'],
                        'get_by_id' => $fromUserId,
                        'idempotency_key' => $key,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } catch (UniqueConstraintViolationException) {
                    $line = self::replayOf($id, $key, $type, $diamonds);
                    $receipts[$id] = new DiamondReceipt($id, $line->kind ?? DiamondReceipt::KIND_USER, (int) $line->id, true);

                    continue;
                }
                $claimed[$id] = (int) $ledgerId;
            }

            if ($claimed === []) {
                return $receipts;
            }

            $affected = User::whereIn('id', array_keys($claimed))->update([
                'target_earning_needs_update' => DB::raw('GREATEST(target_earning_needs_update, 1)'),
                'total_diamond_received' => DB::raw('total_diamond_received + ' . $diamonds),
                'exchange_diamonds' => DB::raw('exchange_diamonds + IF(agency_id = 0, ' . $diamonds . ', 0)'),
            ]);
            if ($affected !== count($claimed)) {
                throw new \RuntimeException('a receiver of diamonds was not found');
            }

            $rows = DB::table('users')->whereIn('id', array_keys($claimed))->orderBy('id')->get(['id', 'agency_id', 'exchange_diamonds']);
            $monthly = null;
            foreach ($rows as $row) {
                // The SQL condition `agency_id = 0` is NULL (not true) for a NULL agency_id, so nothing was added to
                // exchange_diamonds; the currency must be derived by the same rule, not by treating NULL as 0.
                $noAgency = $row->agency_id !== null && (int) $row->agency_id === 0;
                $exchangeable = $noAgency;
                if ($exchangeable) {
                    $kind = DiamondReceipt::KIND_USER;
                    $before = (float) $row->exchange_diamonds - $diamonds;
                } else {
                    $monthly ??= self::monthlyReceivedFor(array_keys($claimed));
                    $kind = DiamondReceipt::KIND_HOST;
                    $before = (float) ($monthly[(int) $row->id] ?? 0);
                }
                DB::table('user_diamond_logs')->where('id', $claimed[(int) $row->id])->update(['kind' => $kind, 'diamond_before' => $before]);
                $receipts[(int) $row->id] = new DiamondReceipt((int) $row->id, $kind, $claimed[(int) $row->id], false);
            }

            return $receipts;
        });
    }

    private static function replayOf(int $userId, string $key, UserDiamondLogType $type, int $diamonds): object
    {
        // A locking read on purpose (see LedgerKey::replayOf): a plain SELECT would read the transaction's old snapshot.
        $line = DB::table('user_diamond_logs')->where('user_id', $userId)->where('idempotency_key', $key)->sharedLock()->first();

        if ($line->type !== $type->value || (int) $line->amount !== $diamonds) {
            throw new IdempotencyKeyConflict(sprintf('key %s already holds %s %d, not %s %d', $key, $line->type, $line->amount, $type->value, $diamonds));
        }

        return $line;
    }

    /** @return array<int, float> user id => diamonds received this month, summed the way User::getMonthlyDiamondReceived() does */
    private static function monthlyReceivedFor(array $userIds): array
    {
        $now = now();
        $byUser = [];
        $rows = DB::table('monthly_diamond_receives')->selectRaw('user_id, SUM(monthly_diamond_received) as total')
            ->whereIn('user_id', $userIds)->where('month', $now->month)->where('year', $now->year)->groupBy('user_id')->get();
        foreach ($rows as $row) {
            $byUser[(int) $row->user_id] = (float) $row->total;
        }

        return $byUser;
    }
}
