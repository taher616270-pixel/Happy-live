<?php

namespace App\Console;

use Carbon\Carbon;
use App\Helpers\Common;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use App\Console\Commands\CloseStatusAppFeature;
use App\Console\Commands\DeleteTrashedUsers;
use App\Console\Commands\OpenStatusAppFeature;

class Kernel extends ConsoleKernel
{
    protected $commands = [
        Commands\OpenStatusAppFeature::class,
        Commands\CloseStatusAppFeature::class,
        Commands\DeleteTrashedUsers::class,
        Commands\PlatformAdminInstall::class,
    ];

    /**
     * Some of the classes above are commands of features. A server without a feature has no such class: its command is simply
     * not registered, as with a module that is switched off. (A typo is still caught: KernelCommandsExistTest.)
     */
    public function __construct(Application $app, Dispatcher $events)
    {
        parent::__construct($app, $events);

        $this->commands = array_values(array_filter($this->commands, 'class_exists'));
    }

    /** the schedule is feature-aware: a task of a feature that is switched off is not due */
    public function resolveConsoleSchedule()
    {
        return tap(new \App\Services\FeatureAwareSchedule($this->scheduleTimezone()), function ($schedule) {
            $this->schedule($schedule->useCache($this->scheduleCache()));
        });
    }

    /**
     * An artisan command of a feature that is switched off stays listed but does nothing: it says so and ends with 0, so a cron line that
     * calls it keeps working (FeatureSwitch).
     */
    public function handle($input, $output = null)
    {
        $closed = $this->closedFeatureOfCommand($input->getFirstArgument());
        if ($closed !== null) {
            ($output ?? new \Symfony\Component\Console\Output\ConsoleOutput())->writeln($this->closedMessage($closed));
            $this->logClosed($closed, (string) $input->getFirstArgument());

            return 0;
        }

        return parent::handle($input, $output);
    }

    public function call($command, array $parameters = [], $outputBuffer = null)
    {
        $closed = is_string($command) ? $this->closedFeatureOfCommand($command) : null;
        if ($closed !== null) {
            ($outputBuffer ?? new \Symfony\Component\Console\Output\BufferedOutput())->writeln($this->closedMessage($closed));
            $this->logClosed($closed, $command);

            return 0;
        }

        return parent::call($command, $parameters, $outputBuffer);
    }

    private function closedFeatureOfCommand(?string $name): ?string
    {
        if ($name === null || ! str_contains($name, ':') || str_starts_with($name, 'env:')) {
            return null;
        }
        $this->bootstrap();
        $owner = \App\Support\FeatureSwitch::ownerOfCommand($name);

        return $owner !== null && ! \App\Support\FeatureSwitch::isOn($owner) ? $owner : null;
    }

    /** a cron line that calls a command of a closed feature exits 0 and leaves this line, so nobody wonders why nothing ran */
    private function logClosed(string $feature, string $command): void
    {
        \Illuminate\Support\Facades\Log::info('An artisan command of a switched-off feature was not run.', ['command' => $command, 'feature' => $feature]);
    }

    private function closedMessage(string $feature): string
    {
        return (string) __('The :feature feature is switched off: nothing was run.', ['feature' => $feature]);
    }
    protected function schedule(Schedule $schedule): void
    {
        // Disk and error-rate report. Not a deploy-time check: deploys can be
        // weeks apart, and a disk can fill up or Redis can start refusing connections
        // between two of them without anyone noticing until the next one.
        //
        // It never deletes. A scheduled job deciding what to remove from a
        // production server is its own kind of accident; the deploy's housekeeping
        // step does that, where a person is watching.
        $schedule->command('appgo:watch-disk --quiet-ok')
            ->dailyAt('06:00')
            ->withoutOverlapping()
            ->runInBackground();

        // a suspension that ran out by itself is told to its user once (account_ban_expired); a lifted one is told by the panel
        $schedule->command('bans:notify-expired')
            ->everyFiveMinutes()
            ->withoutOverlapping(10)
            ->appendOutputTo(storage_path('logs/bans-notify-expired.log'))
            ->runInBackground();

        // Not queue:prune-failed: that deletes after 30 days a failed job that is
        // the only copy of what someone is owed.
        $schedule->command('queue:prune-failed-keeping-records --hours=720')
            ->daily()
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/prune-failed-jobs.log'))
            ->runInBackground();

        $schedule->command('users:update-offline')
            ->everyThirtyMinutes()
            ->withoutOverlapping()
            ->runInBackground();

        // what the requests owe after they answered (App\Support\Outbox): rows nobody is working on go back to a worker, finished ones are removed after a week
        $schedule->command('outbox:sweep')
            ->everyMinute()
            ->withoutOverlapping(5)
            ->appendOutputTo(storage_path('logs/outbox-sweep.log'))
            ->runInBackground();

        // Retention: trim high-churn log/visitor tables nightly so they stop
        // accumulating unbounded (admin_operation_log grew to 528K/112MB).
        $schedule->command('data:prune-stale')
            ->dailyAt('03:30')
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/data-prune-stale.log'))
            ->runInBackground();

        // Sanctum tokens expired for over a week serve no refresh/grace flow —
        // without pruning, personal_access_tokens grows unbounded per login.
        $schedule->command('sanctum:prune-expired --hours=168')
            ->dailyAt('03:50')
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/sanctum-prune-expired.log'))
            ->runInBackground();

        // Existing 30-day admin query-log retention command that was never
        // scheduled; nightly keeps each run's delete small.
        $schedule->command('admin:cleanup-query-logs')
            ->dailyAt('04:10')
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/admin-cleanup-query-logs.log'))
            ->runInBackground();

        // The translation tables follow the language files and the features' translatable columns; the completeness
        // counters in the languages screen are recomputed from them (i18n:sync recomputes them itself).
        $schedule->command('i18n:sync')
            ->dailyAt('04:30')
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/i18n-sync.log'))
            ->runInBackground();
    }

    protected function commands(): void
    {
        $this->load(__DIR__ . '/Commands');
        require base_path('routes/console.php');
    }

}
