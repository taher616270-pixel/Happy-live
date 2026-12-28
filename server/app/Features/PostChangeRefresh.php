<?php

declare(strict_types=1);

namespace App\Features;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * After feature:install / upgrade / remove changed something, the running server still holds the old state: a frozen registry, cached routes,
 * Octane workers booted before the change and queue workers with the old code. A new feature answers 404 until each of them is refreshed, so the
 * command refreshes what THIS server actually uses, in the order that matters (each step reads what the one before wrote):
 * feature:cache (only if the registry is frozen here), route:cache (only if routes are cached here), octane:reload (OctaneReloader: only if Octane
 * runs; a reload that failed or that this user may not signal is listed below like the others), queue:restart (not on the sync driver). A step that fails says so and prints the command to run by hand; it never stops the others.
 */
class PostChangeRefresh
{
    public function afterChange(Command $command): void
    {
        // The boot install runs install/open for every feature back to back;
        // refreshing after each one reloaded Octane ~40 times, and the panel
        // answered 502 while the workers kept rebooting. The script sets
        // FEATURES_DEFER_REFRESH=1 and refreshes once at the end instead.
        if (filter_var(getenv('FEATURES_DEFER_REFRESH') ?: false, FILTER_VALIDATE_BOOLEAN)) {
            $command->info('refresh deferred to the end of the batch (FEATURES_DEFER_REFRESH)');

            return;
        }
        $manual = [];

        if ($this->featuresFrozen()) {
            $this->step($command, 'feature:cache', 'registry re-frozen', $manual);
        }
        if ($this->routesCached()) {
            $this->step($command, 'route:cache', 'routes re-cached', $manual);
        }
        if (! app(OctaneReloader::class)->afterChange($command)) {
            $manual[] = 'octane:reload';
        }
        if ($this->queueUsesWorkers()) {
            $this->step($command, 'queue:restart', 'queue workers told to restart', $manual);
        }
        app(JobsWorkersNotice::class)->afterChange($command);

        if ($manual !== []) {
            $command->warn('NOT refreshed here. Run, in this order, as the user that runs the app: ' . implode(' && ', array_map(fn ($c) => "php artisan {$c}", $manual)));
        }
    }

    /** @param list<string> $manual */
    private function step(Command $command, string $artisan, string $done, array &$manual): void
    {
        $buffer = new BufferedOutput();
        try {
            $exit = $this->call($artisan, $buffer);
            $why = trim($buffer->fetch());
        } catch (\Throwable $e) {
            $exit = 1;
            $why = get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 300);
        }
        if ($exit === 0) {
            $command->info($done);

            return;
        }
        $command->warn("{$artisan} failed (exit {$exit})" . ($why !== '' ? ': ' . mb_substr($why, 0, 300) : '') . ". The running server still holds the old state: run `php artisan {$artisan}` yourself.");
        $manual[] = $artisan;
    }

    protected function call(string $artisan, BufferedOutput $out): int
    {
        return Artisan::call($artisan, [], $out);
    }

    protected function featuresFrozen(): bool
    {
        return is_file(base_path('bootstrap/cache/features.php'));
    }

    protected function routesCached(): bool
    {
        return app()->routesAreCached();
    }

    protected function queueUsesWorkers(): bool
    {
        return (string) config('queue.default') !== 'sync';
    }
}
