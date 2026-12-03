<?php

namespace Modules\Wallet\Services\Diamonds;

use App\Support\FeatureCalls;
use Illuminate\Support\Facades\DB;
use App\Support\SchemaProbe;
use Modules\Wallet\Enum\UserDiamondLogType;
use Modules\Wallet\Services\Ledger\IdempotencyKeyConflict;
use Modules\Wallet\Services\Ledger\LedgerKey;

/**
 * Credits the user diamond of receivers who are not hosts. Who is a host is a question for whichever feature knows hosts
 * (FeatureCalls `diamonds.host_ids`, optional: nobody answering means nobody is a host). One line per (receiver, key): a repeated credit
 * with the same key moves nothing. Receivers are handled in id order, each on a locked row, so two sends cannot deadlock.
 */
final class UserDiamondCredit
{
    /**
     * @param  array<int, int>  $userIds
     * @return array<int, bool> the receivers this request is about as ordinary users (hosts and unknown users are not in it), each
     *                          true when this call credited him and false when the key had already credited him (a replay still names him)
     */
    public static function credit(array $userIds, int $diamonds, UserDiamondLogType $type, string $key, ?int $fromUserId = null): array
    {
        if ($diamonds < 1) {
            throw new \InvalidArgumentException('a diamond credit must be at least one diamond');
        }
        LedgerKey::assertAmount($diamonds);
        LedgerKey::assertValid($key);
        $ids = array_values(array_unique(array_map('intval', $userIds)));
        sort($ids);
        $hosts = array_map('intval', (array) FeatureCalls::call('diamonds.host_ids', [], $ids));
        $credited = [];

        DB::transaction(function () use ($ids, $hosts, $diamonds, $type, $key, $fromUserId, &$credited) {
            foreach ($ids as $id) {
                if (in_array($id, $hosts, true)) {
                    continue;
                }
                $row = DB::table('users')->where('id', $id)->whereNull('deleted_at')->lockForUpdate()->first(['exchange_diamonds']);
                if ($row === null) {
                    continue;
                }
                $credited[$id] = false;
                if ((int) $row->exchange_diamonds + $diamonds > LedgerKey::MAX_BALANCE && ! DB::table('f_wallet__diamond_logs')->where('user_id', $id)->where('idempotency_key', $key)->exists()) {
                    throw new \Modules\Wallet\Exceptions\BalanceCeilingExceeded("user {$id}: the diamonds would pass the largest balance");
                }
                $inserted = DB::table('f_wallet__diamond_logs')->insertOrIgnore([
                    'user_id' => $id,
                    'type' => $type->value,
                    'amount' => $diamonds,
                    'balance_before' => (int) $row->exchange_diamonds,
                    'coins' => null,
                    'from_user_id' => $fromUserId,
                    'idempotency_key' => $key,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                if ($inserted === 1) {
                    $counters = ['exchange_diamonds' => DB::raw('exchange_diamonds + ' . $diamonds)];
                    if (SchemaProbe::hasColumn('users', 'total_diamond_received')) {
                        $counters['total_diamond_received'] = DB::raw('total_diamond_received + ' . $diamonds);
                    }
                    DB::table('users')->where('id', $id)->update($counters);
                    $credited[$id] = true;

                    continue;
                }
                // a repeat is a replay only for the same operation: the same key for another surface or amount is a caller bug, not "already done"
                $line = DB::table('f_wallet__diamond_logs')->where('user_id', $id)->where('idempotency_key', $key)->lockForUpdate()->first(['type', 'amount']);
                if ($line === null || $line->type !== $type->value || (int) $line->amount !== $diamonds) {
                    throw new IdempotencyKeyConflict(sprintf('key %s already holds another diamond credit than %s %d', $key, $type->value, $diamonds));
                }
            }
        });

        return $credited;
    }
}
