<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Splits a host agency's commission OUT of its owner's personal users_wallets
 * row and INTO the agency's own agency_wallets row (owner 2026-08-31: "صاحب
 * الوكالة عنده محفظتين، محفظة الوكالة ومحفظته الشخصية. ده مكان وده مكان تاني
 * خالص"). Schema only until now (see 2026_08_31_180000/180001 + AgencyWalletHelper);
 * this is the one-shot data move, run once per install.
 *
 * ── Why this is a per-owner log replay, not a blind average ─────────────────
 * agencies.app_owner_id is UNIQUE (2026_08_11_110000), so every dollar ever
 * credited to an owner's wallet under type='agency_owner' belongs to exactly
 * one agency — there is no ambiguity about WHICH agency a row belongs to.
 * wallet_logs was created 2025-11-30; anything older left no trace there and
 * is by definition untracked, so it is left where it is (in the owner's
 * personal wallet) — this migration only ever moves money it can prove.
 *
 * ── The exact set of writers this replay accounts for (verified by grep,
 *    not assumed) ────────────────────────────────────────────────────────
 * Every wallet_logs row with type IN ('agency_owner','host_agency_charge',
 * 'host_agency_charge_agency') is written by exactly one of:
 *
 *   1. WalletHelper::addBalance (ManagesLedgerWallet::ledgerCredit)
 *        type=agency_owner, operation=add, amount=balance delta (can be
 *        negative — a downward salary correction). before/after = balance.
 *   2. WalletHelper::adjustPaid (ManagesLedgerWallet::ledgerAdjustPaid),
 *      called with type IN the three payout types
 *        operation=payout (amount>0) or payout_reversed (amount<=0, already
 *        the signed cut_amount delta). before/after = cut_amount.
 *   3. WalletHelper::reserve (ManagesLedgerWallet::ledgerReserve), type=agency_owner only
 *        operation=withdrawal_pending, amount>0. before/after = pending_amount.
 *   4. WalletHelper::settleReservation, type=agency_owner only
 *        approved=true  -> operation=payout, amount>0 (=settle). This ALSO
 *          increments cut_amount by the same amount, but logs before/after
 *          against PENDING_AMOUNT, not cut_amount — it collides with #2's
 *          'payout' label. Disambiguated below by the sign of
 *          (after_amount - before_amount): #2 always INCREASES the tracked
 *          column by +amount, #4 always DECREASES it by -amount.
 *        approved=false -> operation=withdrawal_released, amount>0 (=settle).
 *          before/after = pending_amount, no cut_amount effect.
 *   5. Modules/UsersWallet/Database/Seeders/RecalculateWalletsSeeder.php
 *      (agency_sallaries.cut_amount backfill), type=agency_owner only
 *        operation=subtract, amount = -(cut delta) (negative), before/after
 *        = AVAILABLE (balance-cut-pending), not cut_amount. cut_amount
 *        contribution is -amount (i.e. the positive magnitude).
 *
 * No other writer of these types exists anywhere in the codebase (grepped
 * exhaustively, 2026-08-31) — 'transfer' rows use a hardcoded type='transfer'
 * and never collide, and WalletService::storeTransaction's 'pending' branch
 * (which logs nothing) has zero callers.
 *
 * ── Safety net for the unknown-unknown ───────────────────────────────────
 * Every row this migration looks at for an owner is bucketed into exactly
 * one of the six categories above. If any row for an owner does NOT match
 * one of them (a shape this analysis missed, or a client-specific writer on
 * one of the three live installs this migration will also run against), the
 * WHOLE agency is skipped and reported rather than guessed at — the same
 * "never invent a negative-safe number" discipline the task mandates for a
 * negative result, extended to an unrecognized one.
 *
 * ── Guarantees ────────────────────────────────────────────────────────────
 *  - Backed up first: agency_wallet_balance_backup_2026_08_31 records every
 *    owner's balance/cut/pending BEFORE, and what was computed/skipped.
 *  - lockForUpdate in a fixed order (agencies by id ascending) inside one
 *    DB::transaction.
 *  - Mandatory checksum: SUM(users_wallets.balance) + SUM(agency_wallets.balance)
 *    is identical before and after, or the whole migration throws and rolls
 *    back.
 *  - Never produces a negative balance anywhere: an agency whose computed
 *    share (balance, cut, pending, or the agency's own resulting available),
 *    or whose owner's wallet after subtracting it, would go negative is
 *    skipped (money stays exactly where it is) and logged.
 *  - Idempotent: gated on the backup table's existence, exactly like
 *    2026_08_18_100000_create_entity_wallets_on_regions_countries.php.
 */
return new class extends Migration
{
    private const BACKUP = 'agency_wallet_balance_backup_2026_08_31';

    /** wallet_logs.type values that carry a host agency's cut_amount history. */
    private const PAYOUT_TYPES = ['agency_owner', 'host_agency_charge', 'host_agency_charge_agency'];

    public function up(): void
    {
        foreach (['agencies', 'users_wallets', 'wallet_logs', 'agency_wallets', 'agency_wallet_logs'] as $t) {
            if (!Schema::hasTable($t)) {
                return;
            }
        }

        if (Schema::hasTable(self::BACKUP)) {
            return; // already ran
        }

        Schema::create(self::BACKUP, function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('agency_id');
            $table->unsignedBigInteger('owner_id');
            $table->decimal('owner_balance_before', 12, 2);
            $table->decimal('owner_cut_before', 12, 2);
            $table->decimal('owner_pending_before', 12, 2);
            $table->decimal('agency_balance', 12, 2)->default(0);
            $table->decimal('agency_cut', 12, 2)->default(0);
            $table->decimal('agency_pending', 12, 2)->default(0);
            $table->boolean('skipped')->default(false);
            $table->string('skip_reason', 191)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        DB::transaction(function () {
            $before = $this->combinedBalance();

            $agencies = DB::table('agencies')
                ->where('type', 1)
                ->where('app_owner_id', '>', 0)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'app_owner_id']);

            $migrated = 0;
            $skipped = 0;

            foreach ($agencies as $agency) {
                $ownerId = (int) $agency->app_owner_id;

                $ownerWallet = DB::table('users_wallets')->where('user_id', $ownerId)->lockForUpdate()->first();
                if (!$ownerWallet) {
                    continue; // owner never had a wallet row: nothing tracked, nothing to move
                }

                $share = $this->computeAgencyShare($ownerId);

                if ($share === null) {
                    $this->backup((int) $agency->id, $ownerId, $ownerWallet, '0', '0', '0', true, 'unrecognized wallet_logs rows for this owner');
                    Log::warning('agency wallet split skipped: unrecognized wallet_logs shape', ['agency_id' => $agency->id, 'owner_id' => $ownerId]);
                    $skipped++;
                    continue;
                }

                [$agencyBalance, $agencyCut, $agencyPending] = $share;

                $ownerBalanceAfter = bcsub(sprintf('%.2f', $ownerWallet->balance), $agencyBalance, 2);
                $ownerCutAfter     = bcsub(sprintf('%.2f', $ownerWallet->cut_amount), $agencyCut, 2);
                $ownerPendingAfter = bcsub(sprintf('%.2f', $ownerWallet->pending_amount), $agencyPending, 2);

                // The combined pre-split wallet's available (balance-cut-pending)
                // was always kept >= 0 in real time, but that check ran on the
                // WHOLE wallet — personal + agency money mixed. A cut/pending
                // obligation logged under an agency type can still have been
                // funded, in the shared pool, by the owner's OWN personal
                // balance. Once split, the agency's OWN slice can therefore
                // come out with a negative available even though every
                // individual component (balance/cut/pending) is itself >= 0.
                $agencyAvailable = bcsub(bcsub($agencyBalance, $agencyCut, 2), $agencyPending, 2);

                $wouldGoNegative = bccomp($agencyBalance, '0', 2) < 0
                    || bccomp($agencyCut, '0', 2) < 0
                    || bccomp($agencyPending, '0', 2) < 0
                    || bccomp($agencyAvailable, '0', 2) < 0
                    || bccomp($ownerBalanceAfter, '0', 2) < 0
                    || bccomp($ownerCutAfter, '0', 2) < 0
                    || bccomp($ownerPendingAfter, '0', 2) < 0;

                if ($wouldGoNegative) {
                    $this->backup((int) $agency->id, $ownerId, $ownerWallet, $agencyBalance, $agencyCut, $agencyPending, true, 'would drive a balance negative');
                    Log::warning('agency wallet split skipped: would go negative', [
                        'agency_id' => $agency->id, 'owner_id' => $ownerId,
                        'agency_balance' => $agencyBalance, 'agency_cut' => $agencyCut, 'agency_pending' => $agencyPending,
                    ]);
                    $skipped++;
                    continue;
                }

                $this->backup((int) $agency->id, $ownerId, $ownerWallet, $agencyBalance, $agencyCut, $agencyPending, false, null);

                $walletId = DB::table('agency_wallets')->where('agency_id', $agency->id)->value('id');
                if ($walletId) {
                    DB::table('agency_wallets')->where('id', $walletId)->update([
                        'balance'        => DB::raw("balance + {$agencyBalance}"),
                        'cut_amount'     => DB::raw("cut_amount + {$agencyCut}"),
                        'pending_amount' => DB::raw("pending_amount + {$agencyPending}"),
                        'updated_at'     => now(),
                    ]);
                } else {
                    DB::table('agency_wallets')->insert([
                        'agency_id'      => $agency->id,
                        'balance'        => $agencyBalance,
                        'cut_amount'     => $agencyCut,
                        'pending_amount' => $agencyPending,
                        'created_at'     => now(),
                        'updated_at'     => now(),
                    ]);
                }

                DB::table('users_wallets')->where('user_id', $ownerId)->update([
                    'balance'        => $ownerBalanceAfter,
                    'cut_amount'     => $ownerCutAfter,
                    'pending_amount' => $ownerPendingAfter,
                    'updated_at'     => now(),
                ]);

                $migrated++;
            }

            $after = $this->combinedBalance();
            if (bccomp($before, $after, 2) !== 0) {
                throw new \RuntimeException("agency wallet balance split checksum mismatch: before={$before} after={$after}");
            }

            Log::info('agency wallet balance split complete', ['migrated' => $migrated, 'skipped' => $skipped, 'checksum' => $after]);
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::BACKUP)) {
            return;
        }

        DB::transaction(function () {
            foreach (DB::table(self::BACKUP)->where('skipped', false)->orderBy('agency_id')->get() as $row) {
                DB::table('users_wallets')->where('user_id', $row->owner_id)->update([
                    'balance'        => DB::raw("balance + {$row->agency_balance}"),
                    'cut_amount'     => DB::raw("cut_amount + {$row->agency_cut}"),
                    'pending_amount' => DB::raw("pending_amount + {$row->agency_pending}"),
                    'updated_at'     => now(),
                ]);

                DB::table('agency_wallets')->where('agency_id', $row->agency_id)->update([
                    'balance'        => DB::raw("balance - {$row->agency_balance}"),
                    'cut_amount'     => DB::raw("cut_amount - {$row->agency_cut}"),
                    'pending_amount' => DB::raw("pending_amount - {$row->agency_pending}"),
                    'updated_at'     => now(),
                ]);
            }
        });

        Schema::drop(self::BACKUP);
    }

    private function combinedBalance(): string
    {
        $usersSum = (string) DB::table('users_wallets')->sum('balance');
        $agencySum = (string) DB::table('agency_wallets')->sum('balance');

        return bcadd(sprintf('%.2f', $usersSum ?: 0), sprintf('%.2f', $agencySum ?: 0), 2);
    }

    private function backup(int $agencyId, int $ownerId, object $ownerWallet, string $balance, string $cut, string $pending, bool $skipped, ?string $reason): void
    {
        DB::table(self::BACKUP)->insert([
            'agency_id'             => $agencyId,
            'owner_id'              => $ownerId,
            'owner_balance_before'  => $ownerWallet->balance,
            'owner_cut_before'      => $ownerWallet->cut_amount,
            'owner_pending_before'  => $ownerWallet->pending_amount,
            'agency_balance'        => $balance,
            'agency_cut'            => $cut,
            'agency_pending'        => $pending,
            'skipped'               => $skipped,
            'skip_reason'           => $reason,
            'created_at'            => now(),
        ]);
    }

    /**
     * @return array{0:string,1:string,2:string}|null [balance, cut, pending] or
     *   null if this owner's wallet_logs contain a row this replay cannot
     *   account for (see class docblock) — caller must skip, not guess.
     */
    private function computeAgencyShare(int $ownerId): ?array
    {
        $base = fn () => DB::table('wallet_logs')->where('user_id', $ownerId);

        $add = $base()->where('type', 'agency_owner')->where('operation', 'add');
        $addSum = (string) $add->sum('amount');
        $addCount = (clone $add)->count();

        $directCut = $base()->whereIn('type', self::PAYOUT_TYPES)->where('operation', 'payout')
            ->whereRaw('(after_amount - before_amount) = amount');
        $directCutSum = (string) $directCut->sum('amount');
        $directCutCount = (clone $directCut)->count();

        $settleApproved = $base()->where('type', 'agency_owner')->where('operation', 'payout')
            ->whereRaw('(after_amount - before_amount) = -amount');
        $settleApprovedSum = (string) $settleApproved->sum('amount');
        $settleApprovedCount = (clone $settleApproved)->count();

        $reversed = $base()->whereIn('type', self::PAYOUT_TYPES)->where('operation', 'payout_reversed');
        $reversedSum = (string) $reversed->sum('amount');
        $reversedCount = (clone $reversed)->count();

        $subtract = $base()->where('type', 'agency_owner')->where('operation', 'subtract');
        $subtractSum = (string) $subtract->sum('amount'); // stored negative; cut contribution is -amount
        $subtractCount = (clone $subtract)->count();

        $pendingAdd = $base()->where('type', 'agency_owner')->where('operation', 'withdrawal_pending');
        $pendingAddSum = (string) $pendingAdd->sum('amount');
        $pendingAddCount = (clone $pendingAdd)->count();

        $pendingReleased = $base()->where('type', 'agency_owner')->where('operation', 'withdrawal_released');
        $pendingReleasedSum = (string) $pendingReleased->sum('amount');
        $pendingReleasedCount = (clone $pendingReleased)->count();

        $totalRelevant = $base()->whereIn('type', self::PAYOUT_TYPES)->count();
        $recognized = $addCount + $directCutCount + $settleApprovedCount + $reversedCount
            + $subtractCount + $pendingAddCount + $pendingReleasedCount;

        if ($recognized !== $totalRelevant) {
            return null;
        }

        $balance = sprintf('%.2f', $addSum);
        $cut = bcadd(
            bcadd(sprintf('%.2f', $directCutSum), sprintf('%.2f', $reversedSum), 2),
            bcadd(sprintf('%.2f', $settleApprovedSum), bcmul(sprintf('%.2f', $subtractSum), '-1', 2), 2),
            2
        );
        $pending = bcsub(
            bcsub(sprintf('%.2f', $pendingAddSum), sprintf('%.2f', $pendingReleasedSum), 2),
            sprintf('%.2f', $settleApprovedSum),
            2
        );

        return [$balance, $cut, $pending];
    }
};
