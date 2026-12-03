<?php

declare(strict_types=1);

namespace Modules\Wallet\Console;

use Illuminate\Console\Command;
use Modules\Wallet\Services\Ledger\DollarReconciliation;

/**
 * The reconciliation of the dollars: what the dollar pots hold against what the coin ledger says, account by account (see DollarReconciliation). Reads only.
 * Exit code 0 when it is clean (no mismatched account, a zero difference, every conversion's coins arrived), 1 otherwise, with or without --json, so a schedule can alert on it.
 */
class ReconcileDollars extends Command
{
    protected $signature = 'wallet-ledger:reconcile-dollars {--json : print the report as JSON}';

    protected $description = 'Compare the dollar pots (wallets, agency wallets, BD earnings) with the usd legs of the coin ledger, account by account; reads only';

    public function handle(): int
    {
        $r = DollarReconciliation::report();
        $exit = $r['clean'] ? self::SUCCESS : self::FAILURE;

        if ($this->option('json')) {
            $this->line((string) json_encode($r, JSON_PRETTY_PRINT));

            return $exit;
        }

        $this->info('Dollar pots (balance - cut_amount), USD');
        foreach ($r['pots'] as $name => $units) {
            $this->line(sprintf('  %-22s %s', $name, DollarReconciliation::usd($units)));
        }
        $this->line(sprintf('  %-22s %s', 'total', DollarReconciliation::usd($r['pots_total'])));
        $this->info('Ledger, usd legs of user, agency and bd accounts, by class');
        foreach ($r['ledger'] as $class => $units) {
            $this->line(sprintf('  %-22s %s', $class, DollarReconciliation::usd($units)));
        }
        $this->line(sprintf('  %-22s %s', 'total', DollarReconciliation::usd($r['ledger_total'])));
        $this->line(sprintf('Difference (pots - ledger, net): %s', DollarReconciliation::usd($r['difference'])));
        $this->line(sprintf('Mismatched accounts: %d, the sum of their differences %s', $r['mismatch_count'], DollarReconciliation::usd($r['mismatch_abs'])));
        foreach ($r['mismatches'] as $m) {
            $this->line(sprintf('  %-7s %-12s pot %s  ledger %s  diff %s', $m['kind'], $m['id'], DollarReconciliation::usd($m['pot']), DollarReconciliation::usd($m['ledger']), DollarReconciliation::usd($m['diff'])));
        }
        if ($r['mismatch_count'] > count($r['mismatches'])) {
            $this->line(sprintf('  ... and %d more (the largest are listed)', $r['mismatch_count'] - count($r['mismatches'])));
        }
        foreach ($r['unreadable_kinds'] as $kind => $why) {
            $this->line(sprintf('Kind %s could not be read: %s', $kind, $why));
        }
        foreach ($r['usd_to_coin_untied'] as $u) {
            $this->line(sprintf('Conversion %s: %d coins expected, %d arrived', $u['ref'], $u['coins'], $u['arrived']));
        }
        $this->line(sprintf('Rounding gain of the app (cut off the payout of %d coin withdrawal(s), under 0.01 each, not part of the difference): %s', $r['rounding_withdrawals'], DollarReconciliation::usd($r['rounding_gain'])));
        $this->line(sprintf('Rounding loss (a payout above what its coins are worth, must be 0): %s', DollarReconciliation::usd($r['rounding_loss'])));
        $this->line($r['clean'] ? 'CLEAN' : 'NOT CLEAN');

        return $exit;
    }
}
