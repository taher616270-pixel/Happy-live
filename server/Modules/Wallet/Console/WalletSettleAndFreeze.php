<?php

declare(strict_types=1);

namespace Modules\Wallet\Console;

use App\Features\FeatureRegistry;
use Modules\Wallet\Settlement\FeatureSettlement;
use Modules\Wallet\Settlement\SettlementRefused;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * F4: report (default) or record (--apply) that a feature's ledger accounts are settled. It moves no money: a
 * balance that is not zero stops with `would_change` and the numbers the buyer needs to decide.
 */
class WalletSettleAndFreeze extends Command
{
    protected $signature = 'feature:settle-and-freeze {feature : slug of an installed feature}
        {--report : print the balances and what blocks the freeze (this is the default)}
        {--apply : record the freeze (only when every account reads exactly zero)}';

    /** the old name keeps working (cron / runbooks); an alias is not a command of the wallet namespace (ArtisanNamespaces skips aliases) */
    protected $aliases = ['wallet:settle-and-freeze'];

    protected $description = 'Report the ledger-account balances of a feature and record the freeze that feature:remove requires (no money is moved)';

    public function handle(): int
    {
        $slug = (string) $this->argument('feature');
        $manifest = FeatureRegistry::make()->get($slug);
        if ($manifest === null) {
            $this->error("'{$slug}' is not an installed (enabled) feature.");

            return self::FAILURE;
        }
        $settlement = FeatureSettlement::make();
        if (! FeatureSettlement::malformed($manifest) && FeatureSettlement::accountsOf($manifest) === []) {
            $this->info("{$slug} declares no ledger accounts: nothing to settle, feature:remove does not need this step.");

            return self::SUCCESS;
        }

        $report = $settlement->report($slug, $manifest);
        foreach ($report['accounts'] as $id => $bal) {
            $this->line(sprintf('%s  %s', str_pad($id, 40), $bal === null ? 'unknown' : (string) $bal));
        }
        $this->line($report['frozen'] ? 'a freeze is already recorded for this feature' : 'no freeze recorded yet');
        foreach ($report['blockers'] as $b) {
            $this->error($b);
        }
        if (! $this->option('apply')) {
            return $report['blockers'] === [] ? self::SUCCESS : self::FAILURE;
        }

        try {
            $r = $settlement->freeze($slug, $manifest, get_current_user());
        } catch (SettlementRefused $e) {
            Log::warning('wallet.settle_and_freeze.refused', ['feature' => $slug, 'reason' => $e->getMessage()]);
            $this->error('Freeze refused: see the blockers above, or the log (wallet.settle_and_freeze.refused).');

            return self::FAILURE;
        }
        Log::notice('wallet.settle_and_freeze', ['feature' => $slug, 'created' => $r['created'], 'accounts' => $r['accounts'], 'os_user' => get_current_user()]);
        $this->info($r['created'] ? "frozen: {$slug}" : "already frozen: {$slug}");

        return self::SUCCESS;
    }
}
