<?php

declare(strict_types=1);

namespace App\Console\Commands\Concerns;

/**
 * --apply without --force asks yes/no. Nobody can answer a run without a terminal (cron, ssh without -t, </dev/null, --no-interaction),
 * and a question nobody answers waits forever; so such a run refuses at once and says to pass --force. The question is asked BEFORE the
 * host-wide install lock is taken, never while holding it.
 */
trait AsksBeforeApplying
{
    /** @return bool true when the run may go on to apply (forced, or answered yes) */
    protected function applyIsConfirmed(callable $question): bool
    {
        if ($this->option('force')) {
            return true;
        }
        if (! $this->someoneCanAnswer()) {
            $this->error('Cannot ask for confirmation: no terminal to answer on. Pass --force to ' . $this->getName() . ' --apply to run without asking.');

            return false;
        }

        return (bool) $question();
    }

    protected function someoneCanAnswer(): bool
    {
        return $this->input->isInteractive() && defined('STDIN') && is_resource(STDIN) && stream_isatty(STDIN);
    }
}
