<?php

declare(strict_types=1);

namespace App\Rewards;

use App\Models\Config;
use Illuminate\Support\Facades\DB;

/**
 * The `reward_grants` table: what the engine gave, and the claim that makes a named payment happen once. {@see claim()} is the claim: it
 * inserts the row first, and the UNIQUE `ledger_key` lets exactly one of any number of concurrent callers through. The caller gives the
 * reward only if it holds the row, and {@see release()}s the row when the kind skipped, so a skip never burns the name.
 */
final class RewardLedger
{
    public const TABLE = 'reward_grants';

    /**
     * Take the row for one item. Returns its id, or null when the name was already taken (the payment was made, or is being made by a call that
     * has not committed yet: this call waits for it on the unique index and then sees the answer).
     *
     * @param  array<string,mixed>|null  $payload
     */
    public function claim(string $surface, string $kind, int $userId, int|string $target, ?int $days, ?string $key, string $origin, ?array $payload = null, int $costCoins = 0, ?string $rate = null): ?int
    {
        $target = (string) $target;
        self::fits('target', $target, 64);
        self::fits('origin', $origin, 64);
        self::fits('kind', $kind, 32);
        if ($key !== null) {
            self::fits('ledger_key', $key, 120);
        }
        $row = [
            'surface' => $surface,
            'kind' => $kind,
            'user_id' => $userId,
            'target' => $target,
            'duration_days' => $days,
            'ledger_key' => $key,
            'origin' => $origin,
            'payload' => $payload === null || $payload === [] ? null : json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'cost_coins' => max(0, $costCoins),
            'rate_n' => $rate,
            'granted_at' => now()->format('Y-m-d H:i:s'),
        ];
        if ($key === null) {
            return (int) DB::table(self::TABLE)->insertGetId($row);
        }
        if (DB::table(self::TABLE)->insertOrIgnore($row) === 0) {
            return null;
        }

        return (int) DB::table(self::TABLE)->where('ledger_key', $key)->value('id');
    }

    /**
     * The exchange rate at this moment, as the platform keeps it (coins per dollar, the `one_usd_value_in_coins` config), written to the row so a
     * report can price the prize as it was when it was given; null when the platform has none (or not a positive number).
     */
    public function currentRate(): ?string
    {
        $value = Config::query()->where('name', 'one_usd_value_in_coins')->value('value');
        if (! is_numeric($value) || (float) $value <= 0 || (float) $value >= 1.0E+13) {
            return null;
        }

        return number_format((float) $value, 6, '.', '');
    }

    /** give the row back: the kind skipped, nothing was given, the name is free again */
    public function release(int $id): void
    {
        DB::table(self::TABLE)->where('id', $id)->delete();
    }

    /** the rewards of this user under this origin (and kind, and item, when given) are taken back: stamp them */
    public function markRevoked(int $userId, string $origin, ?string $kind = null, int|string|null $target = null): int
    {
        $q = DB::table(self::TABLE)->where('user_id', $userId)->where('origin', $origin)->whereNull('revoked_at');
        if ($kind !== null) {
            $q->where('kind', $kind);
        }
        if ($target !== null) {
            $q->where('target', (string) $target);
        }

        return $q->update(['revoked_at' => now()->format('Y-m-d H:i:s')]);
    }

    /** a value that does not fit its column is a bug in the caller; the database must not cut it quietly (the name of a payment is its identity) */
    private static function fits(string $column, string $value, int $max): void
    {
        if (mb_strlen($value) > $max) {
            throw new \InvalidArgumentException("reward_grants.{$column} holds at most {$max} characters, got " . mb_strlen($value));
        }
    }
}
