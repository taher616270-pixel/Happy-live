<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * A purchase the gateway or the bank took back after its coins were delivered (a refund, a chargeback, a dispute, a reversal; owner 2026-11-21 for Google
 * Play, 2026-11-25 for every gateway): nothing is taken back automatically and no balance, ledger or order row is written here. The refund is RECORDED, once
 * per gateway, reference and order, with what was delivered and the buyer's balance at that moment, and the admin is told; the admin decides (usually blocks
 * the account). One page lists them all: "Payment refunds".
 *
 * Where it came from matters (salim 2026-11-21): a pushed Google notification is only what the push says (whoever holds the push key can send one), so it is
 * recorded NOT CONFIRMED and the admin is not told until Google's own hourly read confirms it. A signed webhook of Stripe, PayPal or NowPayments is the
 * gateway itself speaking (VIA_WEBHOOK): confirmed on arrival, the admin is told once.
 */
final class PaymentRefunds
{
    public const TABLE = 'f_payment_gateways__refunds';

    /** the count of the refunds no admin has opened the page since, as the sidebar shows it: cached, never a query on every panel page */
    public const UNSEEN_CACHE = 'payment_gateways.refunds_unseen';

    public const UNSEEN_TTL = 300;

    public const VIA_RTDN = 'rtdn';

    public const VIA_POLL = 'poll';

    public const VIA_WEBHOOK = 'webhook';

    public const NOTIFICATION = 'payment_gateways.refund_recorded';

    /**
     * @param  string  $gateway  the payment_coins.type of the gateway (strip, paypal, google_pay, nowpayments)
     * @param  string  $reference  what the gateway calls this refund (a purchase token, an event id): the same one sent again is the same refund
     * @param  string|null  $orderRef  coin_logs.trx of the order the refund is about (when the gateway names it that way)
     * @param  list<string>  $methods  the coin_logs.method values the order of this gateway is written with
     * @param  int|null  $coinLogId  the order by its id, when the gateway names it that way
     * @param  string|null  $refundedUsd  what the gateway says it gave back, in USD (null when it does not say, or not in USD)
     * @param  bool  $keepUnknown  record a refund whose order is not ours (Google's read lists the whole app); the other gateways record only the orders they delivered
     * @return bool true when this refund was not recorded before
     */
    public static function record(
        string $gateway,
        string $reference,
        ?string $orderRef,
        array $methods,
        string $via,
        ?string $event = null,
        ?int $voidedAtMillis = null,
        ?int $reason = null,
        ?int $source = null,
        ?int $refundType = null,
        ?int $coinLogId = null,
        bool $keepUnknown = false,
        ?string $refundedUsd = null,
    ): bool {
        $reference = trim($reference);
        if ($reference === '' || strlen($reference) > 4096 || $gateway === '' || strlen($gateway) > 32) {
            return false;
        }
        $orderRef = $orderRef !== null && trim($orderRef) !== '' ? mb_substr(trim($orderRef), 0, 191) : null;
        $confirmed = $via !== self::VIA_RTDN;

        // what is said about the order names the buyer: one row per gateway, reference AND order, so a push that pairs a real voided token with another
        // buyer's order is a row of its own, and the read confirms only the row of the order the gateway names
        $buyer = self::buyerOf($methods, $orderRef, $coinLogId);
        if ($buyer['user_id'] === null && ! $keepUnknown) {
            Log::warning('payment refund of an order that is not ours: not recorded', ['gateway' => $gateway, 'order_ref' => $orderRef, 'event' => $event]);

            return false;
        }
        $dedupe = self::dedupeKey($gateway, $reference, $orderRef);

        $inserted = DB::table(self::TABLE)->insertOrIgnore([
            'dedupe_key' => $dedupe,
            'gateway' => $gateway,
            'token_hash' => hash('sha256', $reference),
            'reference' => $reference,
            'event' => $event !== null ? mb_substr($event, 0, 64) : null,
            'refunded_usd' => $refundedUsd !== null && is_numeric($refundedUsd) && bccomp($refundedUsd, '0', 2) >= 0 ? bcadd($refundedUsd, '0', 2) : null,
        ] + $buyer + [
            'voided_at' => self::when($voidedAtMillis) ?? now(),
            'voided_reason' => self::small($reason),
            'voided_source' => self::small($source),
            'refund_type' => self::small($refundType),
            'received_by' => $via,
            'confirmed_at' => $confirmed ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;

        if ($inserted) {
            Cache::forget(self::UNSEEN_CACHE);
            Log::warning('payment taken back after delivery: recorded for the admin, nothing taken back', ['gateway' => $gateway, 'order_id' => $orderRef, 'user_id' => $buyer['user_id'], 'via' => $via, 'confirmed' => $confirmed]);
            if ($confirmed) {
                self::tell($gateway, $buyer['user_id'], $buyer['coins'], $orderRef ?? (string) ($buyer['coin_log_id'] ?? ''));
            }

            return true;
        }

        // seen before: the gateway itself confirms the pushed row of THIS reference and THIS order, and only that one; what it says about the buyer is
        // written again from the order before it is confirmed (once: only the update that finds it unconfirmed moves it, and only that one tells the admin)
        if ($confirmed) {
            $set = ['confirmed_at' => now(), 'updated_at' => now()] + $buyer
                + array_filter(['voided_reason' => self::small($reason), 'voided_source' => self::small($source), 'voided_at' => self::when($voidedAtMillis)], fn ($v) => $v !== null);
            $moved = DB::table(self::TABLE)->where('dedupe_key', $dedupe)->whereNull('confirmed_at')->update($set);
            if ($moved === 1) {
                Cache::forget(self::UNSEEN_CACHE);
                self::tell($gateway, $buyer['user_id'], $buyer['coins'], $orderRef ?? (string) ($buyer['coin_log_id'] ?? ''));
            }
        }

        return false;
    }

    /** one row per gateway, reference and order */
    public static function dedupeKey(string $gateway, string $reference, ?string $orderRef): string
    {
        return hash('sha256', $gateway . "\0" . trim($reference) . "\0" . ($orderRef ?? ''));
    }

    /** the sidebar's count (PanelSlots menu.row_badge): from the cache, refreshed when a refund is recorded or confirmed, or the page is opened */
    public static function unseenCount(): int
    {
        return (int) Cache::remember(self::UNSEEN_CACHE, self::UNSEEN_TTL, fn () => \App\Support\SchemaProbe::hasTable(self::TABLE) ? DB::table(self::TABLE)->whereNull('seen_at')->count() : 0);
    }

    /** the admin opened the page: what was new is not new any more */
    public static function markSeen(): void
    {
        DB::table(self::TABLE)->whereNull('seen_at')->update(['seen_at' => now()]);
        Cache::forget(self::UNSEEN_CACHE);
    }

    /**
     * the buyer, coins and price of an order of this gateway, as the order row says (nothing when it is not ours or not this gateway's order), and his balance now
     *
     * @param  list<string>  $methods
     * @return array{order_id: ?string, coin_log_id: ?int, user_id: ?int, coins: int, usd: string, balance_at_record: ?int, was_test: int}
     */
    private static function buyerOf(array $methods, ?string $orderRef, ?int $coinLogId): array
    {
        $order = null;
        if ($methods !== [] && ($coinLogId !== null || $orderRef !== null)) {
            $query = DB::table('coin_logs')->whereIn('method', $methods);
            $coinLogId !== null ? $query->where('id', $coinLogId) : $query->where('trx', $orderRef);
            $order = $query->first(['id', 'user_id', 'obtained_coins', 'paid_usd', 'is_test']);
        }
        $userId = $order !== null ? (int) $order->user_id : null;
        $balance = $userId !== null ? DB::table('users')->where('id', $userId)->value('coin_balance') : null;

        return [
            'order_id' => $orderRef,
            'coin_log_id' => $order !== null ? (int) $order->id : null,
            'user_id' => $userId,
            'coins' => (int) ($order->obtained_coins ?? 0),
            'usd' => bcadd((string) ($order->paid_usd ?? '0'), '0', 2),
            'balance_at_record' => $balance !== null ? (int) $balance : null,
            'was_test' => (int) ($order->is_test ?? 0),
        ];
    }

    private static function tell(string $gateway, ?int $userId, int $coins, string $orderRef): void
    {
        $uid = $userId !== null ? (string) (DB::table('users')->where('id', $userId)->value('uid') ?? $userId) : '-';
        \App\Services\Notifications\Notifier::sendSafely(self::NOTIFICATION, 'admins', [
            'gateway' => (string) (app(\Modules\PaymentGateways\Support\CoinPackageCatalog::class)->titles()[$gateway] ?? $gateway),
            'user' => $uid,
            'coins' => number_format($coins),
            'order' => $orderRef !== '' ? $orderRef : '-',
        ]);
    }

    private static function when(?int $millis): ?string
    {
        return $millis !== null && $millis > 0 ? date('Y-m-d H:i:s', intdiv($millis, 1000)) : null;
    }

    private static function small(?int $value): ?int
    {
        return $value !== null && $value >= 0 && $value <= 255 ? $value : null;
    }
}
