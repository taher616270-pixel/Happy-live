<?php

declare(strict_types=1);

namespace Modules\Wallet\Settlement;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F4 - feature:settle-and-freeze. Freezing records that every ledger account a feature declares held exactly zero;
 * it never moves money. A balance that is not zero (or that the reader cannot read) stops with `would_change`:
 * moving it is a decision for the buyer and a job for the ledger engine, not a side effect of removing a feature.
 */
final class FeatureSettlement
{
    public function __construct(private readonly AccountBalanceReader $reader)
    {
    }

    public static function make(): self
    {
        return new self(app()->bound(AccountBalanceReader::class) ? app(AccountBalanceReader::class) : new NullAccountBalanceReader());
    }

    /** @return string[] */
    public static function accountsOf(array $manifest): array
    {
        $out = [];
        foreach ((array) ($manifest['slots']['ledger_accounts'] ?? []) as $a) {
            if (is_array($a) && is_string($a['id'] ?? null)) {
                $out[] = $a['id'];
            }
        }

        return array_values(array_unique($out));
    }

    /** a ledger_accounts slot that cannot be read in full is a refusal, never "no accounts" */
    public static function malformed(array $manifest): bool
    {
        if (! array_key_exists('ledger_accounts', (array) ($manifest['slots'] ?? []))) {
            return false;
        }
        $raw = $manifest['slots']['ledger_accounts'];
        if (! is_array($raw) || ($raw !== [] && ! array_is_list($raw))) {
            return true;
        }
        foreach ($raw as $a) {
            if (! is_array($a) || ! is_string($a['id'] ?? null) || ! preg_match('/^pool\.[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/D', $a['id'])) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string,int|null> account id => live balance (null = unknown) */
    public function balances(array $manifest): array
    {
        $out = [];
        foreach (self::accountsOf($manifest) as $id) {
            $out[$id] = $this->reader->balance($id);
        }

        return $out;
    }

    public function isFrozen(string $slug): bool
    {
        return Schema::hasTable('feature_settlements') && DB::table('feature_settlements')->where('slug', $slug)->exists();
    }

    /**
     * Why this feature cannot be removed from the money side, empty when it can: no accounts, or a frozen record
     * AND every account still reads exactly zero now (money may have arrived after the freeze).
     *
     * @return string[]
     */
    public function removalBlockers(string $slug, array $manifest): array
    {
        if (self::malformed($manifest)) {
            return ["{$slug}: slots.ledger_accounts is malformed, so its accounts cannot be settled - fix feature.json first"];
        }
        $accounts = self::accountsOf($manifest);
        if ($accounts === []) {
            return [];
        }
        if (! $this->isFrozen($slug)) {
            return ["{$slug} declares ledger accounts (" . implode(', ', $accounts) . "): run `feature:settle-and-freeze {$slug} --apply` first"];
        }
        $out = [];
        foreach ($this->balances($manifest) as $id => $bal) {
            if ($bal === null) {
                $out[] = "{$id}: balance cannot be read, so it cannot be shown to be zero";
            } elseif ($bal !== 0) {
                $out[] = "{$id}: holds {$bal} after the freeze - settle it again before removing";
            }
        }

        return $out;
    }

    /**
     * @return array{accounts:array<string,int|null>,blockers:string[],frozen:bool}
     */
    public function report(string $slug, array $manifest): array
    {
        $balances = $this->balances($manifest);
        $blockers = self::malformed($manifest) ? ['slots.ledger_accounts is malformed: fix feature.json first'] : [];
        foreach ($balances as $id => $bal) {
            if ($bal === null) {
                $blockers[] = "would_change: {$id} balance is unknown to this server (the account ledger engine has to report it)";
            } elseif ($bal !== 0) {
                $blockers[] = "would_change: {$id} holds {$bal}; move it with the ledger engine by an explicit buyer decision, then run this again";
            }
        }

        return ['accounts' => $balances, 'blockers' => $blockers, 'frozen' => $this->isFrozen($slug)];
    }

    /**
     * Records the freeze. Idempotent. Refuses (SettlementRefused) unless every account reads exactly zero, checked
     * again inside the transaction.
     *
     * @return array{created:bool,accounts:array<string,int>}
     */
    public function freeze(string $slug, array $manifest, string $by): array
    {
        if (! self::malformed($manifest) && self::accountsOf($manifest) === []) {
            return ['created' => false, 'accounts' => []];
        }
        if (! Schema::hasTable('feature_settlements')) {
            throw new SettlementRefused('feature_settlements table is missing: run php artisan migrate first');
        }

        $report = $this->report($slug, $manifest);
        if ($report['blockers'] !== []) {
            throw new SettlementRefused(implode("\n", $report['blockers']));
        }
        /** @var array<string,int> $accounts */
        $accounts = array_map('intval', $report['accounts']);

        // the UNIQUE(slug) key decides a race: no SELECT ... FOR UPDATE on a row that may not exist (gap lock deadlock)
        $inserted = DB::table('feature_settlements')->insertOrIgnore([
            'slug' => $slug,
            'accounts' => json_encode($accounts, JSON_THROW_ON_ERROR),
            'applied_by' => mb_substr($by, 0, 120),
            'frozen_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ['created' => $inserted === 1, 'accounts' => $accounts];
    }
}
