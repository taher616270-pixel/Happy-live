<?php

namespace App\Console\Commands;

use App\Support\Outbox\Outbox;
use Illuminate\Console\Command;

/**
 * Every minute: dispatches the effect-outbox rows nobody is working on and removes the finished ones older than a week.
 * `--status` prints the rows per kind and status; `--retry=<id>` puts a row that gave up back to pending.
 */
class OutboxSweep extends Command
{
    protected $signature = 'outbox:sweep {--status : print the rows per kind and status and do nothing else} {--retry= : the id of a failed row to run again}';

    protected $description = 'Dispatch the effect-outbox rows nobody is working on, prune the done ones; --status / --retry=<id>';

    public function handle(): int
    {
        if ($this->option('status')) {
            foreach (Outbox::status() as $kind => $byStatus) {
                $this->line($kind . ': ' . json_encode($byStatus));
            }

            return self::SUCCESS;
        }

        if ($this->option('retry') !== null) {
            $ok = Outbox::retry((int) $this->option('retry'));
            $ok ? $this->info('back to pending') : $this->error('no failed row with that id');

            return $ok ? self::SUCCESS : self::FAILURE;
        }

        $this->info(json_encode(Outbox::sweep()));

        return self::SUCCESS;
    }
}
