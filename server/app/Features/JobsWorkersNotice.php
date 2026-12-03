<?php

declare(strict_types=1);

namespace App\Features;

use Illuminate\Console\Command;

/**
 * The jobs container gathers the supervisor programs of the open features when it STARTS (docker/jobs-entrypoint.sh), so a feature that was
 * installed, upgraded, removed, opened or closed only gets (or loses) its workers after that container restarts. Said once after the change,
 * and only on an install that has a feature with workers on disk: a base alone has none and prints nothing.
 */
class JobsWorkersNotice
{
    public function afterChange(Command $command): void
    {
        if ($this->hasWorkers()) {
            $command->warn(__('features.restart_jobs_workers'));
        }
    }

    protected function hasWorkers(): bool
    {
        return (glob(base_path('Modules') . '/*/deploy/supervisor/jobs/*.conf') ?: []) !== [];
    }
}
