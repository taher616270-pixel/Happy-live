<?php

namespace Modules\Targets\Console;

use Modules\Targets\Entities\Target;
use Illuminate\Console\Command;

/**
 * Report whether every tier of the CURRENT ladder's four shares come to exactly 100%. Read-only.
 *
 * It does not repair: `targets` is insert-only, and an old generation's numbers are what real hosts were paid by. A wrong ladder is
 * put right by saving a new one. Target::boot()'s `saving` hook already derives the app's share on every write through the model, so
 * this only catches a write that went past the model (a raw insert, a script).
 */
class BackfillTargetAppShare extends Command
{
    protected $signature = 'appgo:backfill-target-app-share';

    protected $description = "Report whether the current ladder's four shares (host/agency/BD/app) sum to 100 for every tier - read-only";

    public function handle(): int
    {
        $tiers = Target::currentLadder();

        if ($tiers->isEmpty()) {
            $this->info('There is no current ladder.');

            return self::SUCCESS;
        }

        $wrong = [];
        $refuse = [];

        foreach ($tiers as $tier) {
            $claimed = round((float) $tier->usd + (float) $tier->agency_share + (float) $tier->db_percentage, 2);
            $should = round(100 - $claimed, 2);

            if ($claimed > 100) {
                // Not a rounding gap - the three shares alone are already over
                // the whole. Guessing which one to cut would be inventing a
                // decision that belongs to the operator.
                $refuse[] = [$tier->id, $tier->level, $claimed];
                continue;
            }

            if (round((float) $tier->app_profit_percentage, 2) !== $should) {
                $wrong[] = [$tier->id, $tier->level, (float) $tier->app_profit_percentage, $should];
            }
        }

        $this->line(sprintf('%d levels of the current ladder checked, %d wrong, %d refused', $tiers->count(), count($wrong), count($refuse)));

        if ($refuse !== []) {
            $this->newLine();
            $this->error('In these rows the host, agency and BD shares alone are over 100. Correct them in the panel; this command does not guess:');
            $this->table(['id', 'level', 'the three shares'], $refuse);
        }

        if ($wrong !== []) {
            $this->newLine();
            $this->warn('Correct these in the panel (a save makes a new ladder). This command only reads:');
            $this->table(['id', 'level', 'app share now', 'app share due'], $wrong);
        }

        if ($wrong === [] && $refuse === []) {
            $this->info('Every level of the current ladder comes to 100.');
        }

        return ($wrong === [] && $refuse === []) ? self::SUCCESS : self::FAILURE;
    }
}
