<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\AsksBeforeApplying;
use App\Features\FeatureInstallRefused;
use App\Features\FeatureInstaller;
use App\Features\ModulesPath;
use App\Features\FeatureRemover;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Detach an installed feature. Dry-run by default; --apply closes its app_features row and switches its module
 * off. It never drops a table or a column and never deletes a row: the report says what stays.
 */
class FeatureRemove extends Command
{
    use AsksBeforeApplying;

    protected $signature = 'feature:remove {feature : slug or module folder}
        {--apply : actually remove (default is a dry-run report)}
        {--cascade : also remove the features that cannot work without it, children first}
        {--accept=* : id of a consequence the buyer accepts (printed by the dry-run)}
        {--force : do not ask for confirmation}';

    protected $description = 'Remove a feature without touching its data: refuses dependents, pending work and anything a removal check of a feature reports (dry-run unless --apply)';

    public function handle(): int
    {
        $modules = ModulesPath::get();
        $statuses = (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json'));
        $remover = new FeatureRemover($modules, $statuses, base_path('bootstrap/cache/features.php'));
        $wanted = (string) $this->argument('feature');

        try {
            $installer = new FeatureInstaller($modules, $statuses);
            if ($this->option('apply') && ! $this->option('force')) {
                // asked before the lock is taken, and never inside it
                if (! $this->someoneCanAnswer()) {
                    return $this->applyIsConfirmed(fn () => false) ? self::SUCCESS : self::FAILURE;
                }
                $preview = $installer->withLock(fn () => $remover->plan($wanted, (bool) $this->option('cascade')));
                if ($preview['errors'] === [] && ! $this->applyIsConfirmed(fn () => $this->confirm('Remove ' . implode(', ', $preview['order']) . ' from ' . config('database.connections.' . config('database.default') . '.database') . '?'))) {
                    return self::FAILURE;
                }
            }

            return $installer->withLock(fn () => $this->removeWithin($remover, $wanted));
        } catch (FeatureInstallRefused $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function removeWithin(FeatureRemover $remover, string $wanted): int
    {
        $cascade = (bool) $this->option('cascade');
        $plan = $remover->plan($wanted, $cascade);

        foreach ($plan['order'] as $slug) {
            $s = $plan['steps'][$slug];
            $this->line("remove  {$slug}  (module {$s['module']}, switch {$s['app_switch']}" . ($s['switch_kept_for'] !== null ? " stays open: {$s['switch_kept_for']} carries it" : '') . ')');
            foreach ($s['preflight'] as $p) {
                $this->line(sprintf('      preflight %s (%s): %s', $p['command'], $p['blocking'] ? 'blocking' : 'warning', $p['exit'] === 0 ? 'clear' : 'PENDING'));
            }
            foreach ($s['routes'] as $r) {
                $this->line("      detaches routes: {$r}");
            }
            foreach ($s['schedules'] as $c) {
                $this->line("      detaches schedule: {$c}");
            }
            foreach ($s['queues'] as $q) {
                $this->line("      queue '{$q}': stop its workers (ops regenerates supervisor)");
            }
            foreach ($s['data']['tables'] as $t) {
                $this->line(sprintf('      STAYS table %s (%s rows)', $t['name'], $t['rows'] === null ? 'not created' : '~' . $t['rows']));
            }
            foreach ($s['data']['alters'] as $a) {
                $this->line("      STAYS change on base table {$a}");
            }
            foreach ($s['notes'] as $note) {
                $this->line('      ' . $note);
            }
            foreach ($s['accept'] as $w) {
                $this->warn("      needs --accept={$w['id']}  ({$w['key']})");
            }
        }
        foreach ($plan['warnings'] as $w) {
            $this->warn($w);
        }
        foreach ($plan['errors'] as $e) {
            $this->error($e);
        }
        if ($plan['errors'] !== []) {
            return self::FAILURE;
        }
        if (! $this->option('apply')) {
            $this->info('Dry-run only. Nothing was changed. Re-run with --apply to remove; tables, columns and rows always stay.');

            return self::SUCCESS;
        }
        $done = $remover->apply($wanted, $cascade, array_map('strval', (array) $this->option('accept')));
        Log::notice('feature.remove', ['features' => $done['removed'], 'closed' => $done['closed'], 'os_user' => get_current_user()]);
        $this->info('removed: ' . implode(', ', $done['removed']) . ' (data untouched)');
        foreach ($done['restart'] as $slug => $queues) {
            $this->warn("restart workers of {$slug}: " . implode(', ', $queues));
        }
        if ($done['removed'] !== []) {
            app(\App\Features\PostChangeRefresh::class)->afterChange($this);
        }

        return self::SUCCESS;
    }
}
