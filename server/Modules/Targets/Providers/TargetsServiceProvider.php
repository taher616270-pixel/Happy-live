<?php

namespace Modules\Targets\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Targets\Entities\UnitTargetPolicy;
use Modules\Targets\Entities\UnitTargetSystemChange;
use Modules\Targets\Observers\UnitTargetSystemChangeObserver;

/**
 * The targets add-on of agencies: the target systems beyond the tiered ladder the agencies feature pays by (the unit target) and the room target screens. Everything the base or the agencies feature asks about them goes through the
 * Modules\Targets\Ports\UnitTargets port, which this provider binds.
 */
class TargetsServiceProvider extends ServiceProvider
{
    protected $moduleName = 'Targets';

    protected $moduleNameLower = 'targets';

    public function boot()
    {
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));

        UnitTargetSystemChange::observe(UnitTargetSystemChangeObserver::class);
        // the old unit screen's gates (retired with the target pages: nothing checks them): the permission seeder deletes their rows and grants
        \App\Support\FeatureRegistrations::retiredPermissions('targets', ['browse-unit-target', 'create-unit-target', 'edit-unit-target']);

        \App\Support\FailedJobs\FailedJobRules::keep(\Modules\Targets\Jobs\SettleTargetSystemSwitch::class, 'still in failed_jobs - the hosts of a target-system switch were not settled; their rows are pending/failed in f_targets__switch_hosts; replay with queue:retry <uuid> (idempotent per host), never pay by hand', 'targets');
        \App\Support\FailedJobs\FailedJobRules::keep(\Modules\Targets\Jobs\ReconcileTargetSystemSwitchCarry::class, 'still in failed_jobs - diamonds booked after a target-system switch settled may be uncounted; replay with queue:retry <uuid> (idempotent per host and net figure)', 'targets');
        \App\Support\FailedJobs\FailedJobRules::keep(\Modules\Targets\Jobs\AccrueUnitTargetDiamonds::class, 'still in failed_jobs - diamonds a host received were never counted toward a unit and nothing re-derives them; replay with queue:retry <uuid> (idempotent on its accrual key), never credit by hand', 'targets');

        $this->commands([
            \Modules\Targets\Console\PruneUnitTargetAccrualsCommand::class,
            // the ladder's commands
            \Modules\Targets\Console\BackfillTargetAppShare::class,
            \Modules\Targets\Console\ConvertTargetsToUsdAmounts::class,
            \Modules\Targets\Console\BackfillTargetGeneration::class,
        ]);

        self::registerHandleActions();
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, fn (\Illuminate\Console\Scheduling\Schedule $schedule) => self::registerSchedule($schedule));
    }

    public static function registerSchedule(\Illuminate\Console\Scheduling\Schedule $schedule): void
    {
        // The only table in an earlier change that grows with gifts received - one receipt
        // per gift per host, kept just long enough that a redelivered accrual
        // job cannot be counted twice. Nightly and off the gift peak; the
        // command refuses a retention short enough to make that trade badly.
        $schedule->command('unit-target:prune-accruals')
            ->dailyAt('04:20')
            ->atUtcDay()
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/unit-target-prune-accruals.log'))
            ->runInBackground();
    }

    /** Handle-action allow-list entries this add-on owns (HandleActionPolicy keeps only the base's own). */
    public static function registerHandleActions(): void
    {
        \App\Admin\Support\HandleActionRegistry::register('targets', [
            'platformOnlyModels' => [
                // A unit target policy version is the only record of what the units completed while it was in force were paid at.
                // refusalForGenericDelete() returns null for a platform admin BEFORE reading this list, so the entry keeps ordinary staff
                // out and nothing more. What stops everyone, platform admin included, is the model's deleting hook and the BEFORE DELETE
                // trigger on the table (2026_09_18_050000).
                UnitTargetPolicy::class,
            ],
            // a level of the ladder (it was the agencies' entry)
            'deletePermissions' => [
                \Modules\Targets\Entities\Target::class => 'target',
            ],
        ]);
    }

    public function register()
    {
        // kill switches / mode switches with a guarded writer of their own: the generic settings savers must not touch them
        \App\Services\Settings\SensitiveKeyGuard::protect('targets', ['agency_target_system']);
        $this->app->register(RouteServiceProvider::class);
        $this->app->bind(\Modules\Targets\Ports\UnitTargets::class, \Modules\Targets\Services\Earnings\EloquentUnitTargets::class);
        // the ladder of levels the agencies' salary engine reads (Modules\AgencyApp\Contracts\TargetLadder)
        $this->app->singleton(\Modules\AgencyApp\Contracts\TargetLadder::class, \Modules\Targets\Services\EloquentTargetLadder::class);
        \App\Support\FeatureCalls::registerObject('unit_targets', 'targets', fn () => app(\Modules\Targets\Ports\UnitTargets::class), ['isUnit', 'current', 'returnedCarry', 'paidAsUnits', 'hostStats', 'accrueGift']);
    }

    protected function registerConfig()
    {
        $this->publishes([
            module_path($this->moduleName, 'Config/config.php') => config_path($this->moduleNameLower . '.php'),
        ], 'config');
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'Config/config.php'), $this->moduleNameLower
        );
    }

    public function registerViews()
    {
        $this->loadViewsFrom(module_path($this->moduleName, 'Resources/views'), $this->moduleNameLower);
    }

    public function registerTranslations()
    {
        $langPath = resource_path('lang/modules/' . $this->moduleNameLower);

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, $this->moduleNameLower);
        } else {
            $this->loadTranslationsFrom(module_path($this->moduleName, 'Resources/lang'), $this->moduleNameLower);
        }
    }

    public function provides()
    {
        return [];
    }
}
