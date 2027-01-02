<?php

namespace Modules\Targets\Console;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Modules\Targets\Entities\Target;
use Modules\Targets\Entities\TargetGeneration;
use Modules\AgencyApp\Services\Earnings\TierAmounts;

/**
 * One-off, per install, run by the lead at deploy:
 * the ladder and the unit policy in force are re-entered with
 * the dollar amounts the old percentages were worth at the install's own
 * rate, so hosts keep being paid exactly what they were - as amounts, by
 * the one pricing path. Read-only without --apply.
 *
 * Nothing is updated in place (tiers and policy versions are insert-only):
 * a NEW generation / a NEW policy version is written with the same
 * thresholds and the derived amounts, effective now. A ladder or policy
 * that already carries amounts is left alone.
 */
class ConvertTargetsToUsdAmounts extends Command
{
    protected $signature = 'appgo:targets-usd-amounts {--apply : write the new generation / policy version (otherwise report only)}';

    protected $description = 'Re-enter the current tier ladder and the unit policy in force with absolute dollar amounts derived from their percentages (one-off, deploy)';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $now = Carbon::now();

        // ---- the ladder
        $tiers = Target::currentLadder();
        $withoutAmounts = $tiers->reject(fn ($tier) => TierAmounts::hasAmounts($tier));

        if ($tiers->isEmpty()) {
            $this->line('ladder: no current generation');
        } elseif ($withoutAmounts->isEmpty()) {
            $this->line(sprintf('ladder: %d tiers, all carry amounts - nothing to do', $tiers->count()));
        } else {
            foreach ($withoutAmounts as $tier) {
                $this->line(sprintf(
                    '  tier %d (%s diamonds): host %s%% / agency %s%% / bd %s%% -> amounts derived at the current rate',
                    $tier->level, number_format((float) $tier->diamonds), $tier->usd, $tier->agency_share, $tier->db_percentage
                ));
            }

            if ($apply) {
                // Every row copied with its percentages; Target::saving derives
                // host_usd/agency_usd/bd_usd for the rows that lack them and
                // keeps the amounts of the rows that already carry them.
                $rows = $tiers->map(fn ($tier) => $tier->only([
                    'diamonds', 'usd', 'agency_share', 'app_profit_percentage', 'db_percentage',
                    'hours', 'days', 'moment', 'reel', 'host_usd', 'agency_usd', 'bd_usd',
                ]))->all();

                $generation = TargetGeneration::startNew($rows, $now);
                $this->info(sprintf('ladder: generation %d written with %d tiers carrying amounts', $generation->id, count($rows)));
            } else {
                $this->warn(sprintf('ladder: %d of %d tiers carry no amounts and price nothing until converted (run with --apply)', $withoutAmounts->count(), $tiers->count()));
            }
        }

        // ---- the unit policy (the targets add-on may be absent)
        if (! class_exists(\Modules\Targets\Entities\UnitTargetPolicy::class)) {
            return self::SUCCESS;
        }

        $policy = \Modules\Targets\Entities\UnitTargetPolicy::inForceAt($now);

        if ($policy === null) {
            $this->line('unit policy: none in force');
        } elseif ($policy->pricesUnits()) {
            $this->line(sprintf('unit policy: version %d carries amounts - nothing to do', $policy->id));
        } else {
            $this->line(sprintf('  unit policy version %d: %s diamonds, host %s, agency %s%%, bd %s%% -> amounts derived', $policy->id, $policy->unit_diamonds, $policy->host_percent !== null ? $policy->host_percent . '%' : '$' . $policy->unit_amount, $policy->agency_percent, $policy->bd_percent));

            if ($apply) {
                $fresh = new \Modules\Targets\Entities\UnitTargetPolicy($policy->only(['unit_diamonds', 'unit_amount', 'host_percent', 'agency_percent', 'bd_percent']));
                $fresh->effective_from = $now->format('Y-m-d H:i:s');
                $fresh->validatedAt = $now;
                // creating() derives unit_amount/agency_amount/bd_amount from the percents.
                $fresh->save();
                $this->info(sprintf('unit policy: version %d written with amounts (host %s, agency %s, bd %s)', $fresh->id, $fresh->unit_amount, $fresh->agency_amount, $fresh->bd_amount));
            } else {
                $this->warn('unit policy: the version in force carries no amounts; the unit system cannot be switched on and prices nothing until converted (run with --apply)');
            }
        }

        return self::SUCCESS;
    }
}
