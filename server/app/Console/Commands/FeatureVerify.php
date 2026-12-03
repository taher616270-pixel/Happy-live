<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Features\FeatureTextsCheck;
use App\Features\ModulesPath;
use Illuminate\Console\Command;

/**
 * Reads only. Names the translation keys of an enabled feature (Resources/i18n/app, Resources/lang) that are not registered in
 * translation_keys, so the languages screen and the app bundle are missing them; the fix is `php artisan i18n:sync`.
 */
class FeatureVerify extends Command
{
    protected $signature = 'feature:verify {feature? : slug or module folder}
        {--all : every enabled feature}';

    protected $description = 'List the translation keys an enabled feature ships that are not registered (read only; exit 1 when any is missing)';

    public function handle(): int
    {
        $wanted = $this->argument('feature');
        if (($wanted === null) === (! $this->option('all'))) {
            $this->error('Name one feature, or pass --all.');

            return self::FAILURE;
        }

        $report = (new FeatureTextsCheck(ModulesPath::get(), (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json'))))
            ->run($wanted === null ? null : (string) $wanted);
        if ($report === []) {
            $this->error($wanted === null ? 'No enabled feature.' : "{$wanted} is not an enabled feature.");

            return self::FAILURE;
        }

        $bad = 0;
        foreach ($report as $slug => $r) {
            if ($r['missing'] === []) {
                $this->line("{$slug}  ok  ({$r['shipped']} keys registered)");

                continue;
            }
            $bad++;
            $this->error("{$slug}  " . count($r['missing']) . " of {$r['shipped']} keys not registered");
            foreach (array_slice($r['missing'], 0, 20) as $key) {
                $this->line('      ' . $key);
            }
        }
        if ($bad > 0) {
            $this->warn('Register them with: php artisan i18n:sync');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
