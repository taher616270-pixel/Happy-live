<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\AsksBeforeApplying;
use App\Features\BaseTableChanged;
use App\Features\FeatureInstallRefused;
use App\Features\FeatureInstaller;
use App\Features\ModulesPath;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Install a feature of OUR reviewed catalogue that is on disk (third-party installs are not supported until
 * the sandbox card exists). Dry-run by default; --apply runs ONLY the feature's own migrations, enables the module
 * and creates its app_features row CLOSED (status 0). Opening is a separate step: feature:open.
 */
class FeatureInstall extends Command
{
    use AsksBeforeApplying;

    protected $signature = 'feature:install {feature : slug or module folder}
        {--apply : actually install (default is a dry-run plan)}
        {--backup-done : confirm a verified database backup exists (required with --apply in production)}
        {--force : do not ask for confirmation}
        {--allow-downgrade : install a version OLDER than the one recorded as installed here (refused otherwise)}';

    protected $description = 'Install a catalogue feature: dependencies, its own additive migrations, a closed app_features row (dry-run unless --apply)';

    public function handle(): int
    {
        $installer = app(FeatureInstaller::class, [
            'modulesPath' => ModulesPath::get(),
            'statusesFile' => (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json')),
        ]);
        $wanted = (string) $this->argument('feature');

        try {
            if ($this->option('apply') && ! $this->option('force')) {
                // asked before the lock is taken, and never inside it: a question nobody answers must not hold the host's install lock
                if (! $this->someoneCanAnswer()) {
                    return $this->applyIsConfirmed(fn () => false) ? self::SUCCESS : self::FAILURE;
                }
                $preview = $installer->withLock(fn () => $installer->plan($wanted, (bool) $this->option('allow-downgrade')));
                if ($preview['errors'] === [] && ! $this->applyIsConfirmed(fn () => $this->confirm('Install ' . implode(', ', $preview['order']) . ' on ' . config('database.connections.' . config('database.default') . '.database') . '?'))) {
                    return self::FAILURE;
                }
            }

            return $installer->withLock(fn () => $this->installWithin($installer, $wanted));
        } catch (BaseTableChanged $e) {
            $this->error($e->getMessage());
            Log::critical('feature.install.base_changed', ['feature' => $e->slug, 'changes' => $e->changes]);

            return self::FAILURE;
        } catch (FeatureInstallRefused | \App\Features\UpgradeTaskFailed $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * A feature that lists requires_services (App\Support\ExternalServices) installs anyway; a service that is not set up on this server is only said, with the panel page that sets it up.
     *
     * @param list<string> $slugs
     */
    private function warnMissingServices(array $slugs, ?\App\Features\FeatureRegistry $registry = null): void
    {
        $registry ??= \App\Features\FeatureRegistry::make();
        foreach ($slugs as $slug) {
            foreach (\App\Support\ExternalServices::forManifest($registry->get($slug) ?? []) as $service) {
                if (! $service['available']) {
                    $this->warn(__('The feature :feature needs :service, which is not set up on this server. It is installed, but it will not work fully until you set it up: :url', ['feature' => $slug, 'service' => $service['label'], 'url' => $service['url']]));
                }
            }
        }
    }

    private function installWithin(FeatureInstaller $installer, string $wanted): int
    {
        $plan = $installer->plan($wanted, (bool) $this->option('allow-downgrade'));

        foreach ($plan['order'] as $slug) {
            $s = $plan['steps'][$slug];
            $this->line(sprintf(
                '%s  %s  (module %s, switch %s)  %s, %d pending migration(s)',
                $s['installed'] ? 'already' : 'install',
                $slug,
                $s['module'],
                $s['app_switch'],
                $s['installed'] ? 'installed' : 'will be created CLOSED',
                count($s['migrations']),
            ));
            foreach ($s['migrations'] as $m) {
                $this->line("      migrate {$m}");
            }
            foreach ($s['upgrade_tasks'] ?? [] as $task) {
                $this->line("      would run upgrade task {$task}");
            }
        }
        foreach ($plan['errors'] as $e) {
            $this->error($e);
        }
        foreach ($plan['warnings'] ?? [] as $w) {
            $this->warn($w);
        }
        $this->warnMissingServices($plan['order']);
        if ($plan['errors'] !== []) {
            return self::FAILURE;
        }
        if (! $this->option('apply')) {
            $this->info('Dry-run only. Re-run with --apply to install; open it afterwards with feature:open.');

            return self::SUCCESS;
        }
        if (app()->environment('production') && ! $this->option('backup-done')) {
            $this->error('Production install needs a verified backup first: take it, then add --backup-done.');

            return self::FAILURE;
        }
        $done = $installer->apply($plan);
        Log::notice('feature.install', ['features' => $done['installed'], 'migrated' => $done['migrated'], 'os_user' => get_current_user()]);
        $this->info('installed: ' . implode(', ', $done['installed']) . ' (closed - run feature:open <app_switch> to open)');
        if ($done['installed'] !== [] && array_filter($done['installed'], fn ($s) => (new \App\Features\FeaturePortals())->providesAny($s))) {
            $this->warn('A feature that provides a portal or a position was installed: run feature:upgrade --apply so the screens, menu rows and permission types of the features that were waiting for it are planted.');
        }
        if ($done['installed'] !== []) {
            app(\App\Features\PostChangeRefresh::class)->afterChange($this);
        }

        return self::SUCCESS;
    }
}
