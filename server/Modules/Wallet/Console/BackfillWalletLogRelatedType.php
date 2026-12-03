<?php

namespace Modules\Wallet\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Entities\WalletLog;

/**
 * One-time, per-client recovery of `wallet_logs.related_type`.
 *
 * NOT a migration, deliberately. A migration runs on every client and would
 * rewrite ledger rows unattended on databases nobody looked at; this is a
 * command you point at one client, read the dry run, and then apply.
 *
 * ── What it recovers ──────────────────────────────────────────────────────
 * Old rows stored `related_id` with no note of which table it indexed.
 * `users` and `agencies` have independent auto-increments, so the same integer
 * is a valid row in both and the reader could only guess. On one client that guess
 * printed a user's name (users#5) on a transfer that actually paid the
 * shipping agency (agencies#5).
 *
 * The `charges` table kept what the ledger lost: every charge row carries
 * `user_type` ('user' | 'agency') next to the recipient id. Each debit row is
 * matched to its charge by (charger_id, recipient id, usd, created_at) — the
 * same second, the same dollars, the same counterpart id — and only an exactly
 * unique match is written. Anything ambiguous is left NULL and reported, since
 * a row that renders "-" is honest while a wrongly typed row is the original
 * defect wearing a new coat.
 *
 * Rows that already carry a `related_type` are never touched: new rows get it
 * at write time from UserWalletService::storeTransaction.
 */
class BackfillWalletLogRelatedType extends Command
{
    protected $signature = 'wallet-log:backfill-related-type
                            {--apply : Write the recovered types. Without this the command only reports.}';

    /** the old name keeps working (cron / runbooks); an alias is not a command of the wallet namespace (ArtisanNamespaces skips aliases) */
    protected $aliases = ['wallet:backfill-related-type'];

    protected $description = 'One-time: recover wallet_logs.related_type for debit rows written before the column existed (reads the charges table).';

    public function handle(): int
    {
        if (!Schema::hasColumn('wallet_logs', 'related_type')) {
            $this->error('wallet_logs.related_type is missing — run the migrations on this client first.');
            return self::FAILURE;
        }

        $candidates = DB::table('wallet_logs')
            ->whereNull('related_type')
            ->whereNotNull('related_id')
            ->where('operation', 'subtract')
            ->count();

        if ($candidates === 0) {
            $this->info('Nothing to do: no debit row is missing its related_type.');
            return self::SUCCESS;
        }

        $this->line("Untyped debit rows: {$candidates}");

        // The charge row is the authority on who was paid. A match must agree
        // on all four columns; `usd` is compared as the ledger's signed debit.
        $matches = DB::table('wallet_logs as w')
            ->join('charges as c', function ($join) {
                $join->on('c.charger_id', '=', 'w.user_id')
                    ->on('c.user_id', '=', 'w.related_id')
                    ->on('c.created_at', '=', 'w.created_at')
                    ->whereRaw('c.usd = -w.amount');
            })
            ->whereNull('w.related_type')
            ->whereNotNull('w.related_id')
            ->where('w.operation', 'subtract')
            ->groupBy('w.id')
            ->havingRaw('COUNT(DISTINCT c.user_type) = 1')
            ->select('w.id', DB::raw('MIN(c.user_type) as user_type'))
            ->get();

        $planned = ['user' => [], 'agency' => []];
        $unknownTypes = [];

        foreach ($matches as $match) {
            $type = match ($match->user_type) {
                'user'   => WalletLog::RELATED_USER,
                'agency' => WalletLog::RELATED_AGENCY,
                default  => null,
            };

            if ($type === null) {
                $unknownTypes[$match->user_type] = ($unknownTypes[$match->user_type] ?? 0) + 1;
                continue;
            }

            $planned[$type][] = $match->id;
        }

        $resolved = count($planned['user']) + count($planned['agency']);
        $unresolved = $candidates - $resolved;

        $this->line('  -> resolved as user  : ' . count($planned['user']));
        $this->line('  -> resolved as agency: ' . count($planned['agency']));
        $this->line("  -> left NULL (no unique charge row): {$unresolved}");

        foreach ($unknownTypes as $seen => $n) {
            $this->warn("  charges.user_type='{$seen}' has no ledger equivalent; {$n} row(s) left NULL.");
        }

        if (!$this->option('apply')) {
            $this->info('Dry run. Nothing was written. Re-run with --apply to commit.');
            return self::SUCCESS;
        }

        // A plain UPDATE, not a model save: WalletLog is append-only by
        // contract (EnforcesLedgerContract) and rightly refuses to be updated.
        // This fills in a column that was never written, and changes no money.
        $written = 0;
        DB::transaction(function () use ($planned, &$written) {
            foreach ($planned as $type => $ids) {
                foreach (array_chunk($ids, 500) as $chunk) {
                    $written += DB::table('wallet_logs')
                        ->whereIn('id', $chunk)
                        ->whereNull('related_type')
                        ->update(['related_type' => $type]);
                }
            }
        });

        $this->info("Wrote related_type on {$written} row(s). {$unresolved} row(s) stay NULL and will render as '-'.");

        return self::SUCCESS;
    }
}
