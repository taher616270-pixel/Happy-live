<?php

declare(strict_types=1);

namespace App\Features;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * A running Octane worker booted before the feature changed: it holds the old module list, routes and switch states, so a new feature
 * answers 404 until the workers restart. feature:install / remove / open / close call this once they changed something: if Octane is
 * running it is reloaded (Octane's own `octane:reload`) and the command says so; if it is not running nothing happens.
 */
class OctaneReloader
{
    /** @return bool false when the running workers were NOT refreshed and someone has to run octane:reload by hand; true when reloaded or nothing runs */
    public function afterChange(Command $command): bool
    {
        // Batch installs (the boot script) reload once at the end; reloading
        // after every feature:open rebooted the workers ~40 times and the
        // panel answered 502 through the whole install.
        if (filter_var(getenv('FEATURES_DEFER_REFRESH') ?: false, FILTER_VALIDATE_BOOLEAN)) {
            return true;
        }
        if (! $this->running()) {
            if ($pid = $this->unreachableMasterPid()) {
                $command->warn("Octane is running (pid {$pid}) but this user cannot signal it, so it was NOT reloaded: its workers still hold the old modules and routes (a new feature answers 404). Run as the user that started Octane (usually root): php artisan octane:reload");

                return false;
            }

            return true;
        }
        $exit = $this->reload();
        if ($exit === 0) {
            $command->info('octane reloaded (the running workers now see the change)');
        } else {
            $command->warn('octane:reload failed (exit ' . $exit . '): run `php artisan octane:reload` yourself, the running workers still hold the old state');

            return false;
        }

        return true;
    }

    protected function running(): bool
    {
        try {
            return Artisan::call('octane:status') === 0;
        } catch (\Throwable) {
            return false;   // no octane server configured here (a plain php-fpm or CLI install)
        }
    }

    /** the master pid of a server whose state file names a live process that octane:status still calls "not running" (this user may not signal it), or null */
    protected function unreachableMasterPid(): ?int
    {
        try {
            $file = match ((string) config('octane.server')) {
                'swoole' => app(\Laravel\Octane\Swoole\ServerStateFile::class),
                'roadrunner' => app(\Laravel\Octane\RoadRunner\ServerStateFile::class),
                'frankenphp' => app(\Laravel\Octane\FrankenPhp\ServerStateFile::class),
                default => null,
            };
            $pid = (int) ($file?->read()['masterProcessId'] ?? 0);

            return $pid > 0 && $this->processExists($pid) ? $pid : null;
        } catch (\Throwable) {
            return null;
        }
    }

    protected function processExists(int $pid): bool
    {
        if (function_exists('posix_kill')) {
            // EPERM (1): the process is there but belongs to another user
            return posix_kill($pid, 0) || posix_get_last_error() === 1;
        }

        return is_dir('/proc/' . $pid);
    }

    protected function reload(): int
    {
        try {
            return Artisan::call('octane:reload');
        } catch (\Throwable) {
            return 1;
        }
    }
}
