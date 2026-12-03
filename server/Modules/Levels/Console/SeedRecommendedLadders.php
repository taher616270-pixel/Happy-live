<?php

namespace Modules\Levels\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Levels\Services\LevelCurveService;

/**
 * Fills the wealth (sender) and charm (receiver) ladders with the recommended curve: the levels spread from the first level to the last one (in coins,
 * 1 coin = 1 point). An opt-in command: a buyer who installs the feature starts with empty ladders, and this is the one-line way to try it. A ladder that
 * already has levels is left alone unless --force says to rewrite its thresholds (the images of the levels that exist are kept).
 */
class SeedRecommendedLadders extends Command
{
    protected $signature = 'levels:seed-ladders {--levels=100} {--first-exp=} {--last-exp=} {--force : rewrite a ladder that already has levels}';

    protected $description = 'Fill the wealth and charm ladders with the recommended level curve (from the first level to the last, in coins)';

    private const LADDERS = ['wealth' => 2, 'charm' => 1];

    public function handle(LevelCurveService $curves): int
    {
        $first = (int) ($this->option('first-exp') ?: LevelCurveService::DEFAULT_FIRST_EXP);
        $last = (int) ($this->option('last-exp') ?: LevelCurveService::DEFAULT_LAST_EXP);

        try {
            $curve = $curves->generateToTarget((int) $this->option('levels'), $first, $last);
        } catch (ValidationException $e) {
            $this->error(implode(' ', $e->validator->errors()->all()));

            return self::FAILURE;
        }

        foreach (self::LADDERS as $name => $type) {
            $existing = DB::table('level_tiers')->where('type', $type)->count();
            if ($existing > 0 && ! $this->option('force')) {
                $this->warn("The {$name} ladder already has {$existing} levels: left as it is (use --force to rewrite its thresholds).");
                continue;
            }

            try {
                $result = $curves->apply($type, $curve);
            } catch (ValidationException $e) {
                $this->error("The {$name} ladder was not changed: " . implode(' ', $e->validator->errors()->all()));

                return self::FAILURE;
            }
            $this->info("The {$name} ladder: {$result['created']} levels created, {$result['updated']} updated.");
        }

        return self::SUCCESS;
    }
}
