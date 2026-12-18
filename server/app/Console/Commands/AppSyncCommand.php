<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Sync\AppSync;
use Illuminate\Console\Command;

/**
 * The one command that brings the rows and texts that live in code into the database of a server that was updated. `php artisan
 * migrate` runs it by itself on an existing install; run it by hand after restoring a database, or when the migrate ran elsewhere.
 */
class AppSyncCommand extends Command
{
    protected $signature = 'appgo:sync {--force : retire translation keys that left the code even when that is more than a fifth of the active ones}';

    protected $description = 'After an update: bring the sidebar, permissions, defaults, feature rows and translation keys up to date (idempotent; keeps what an admin changed)';

    public function handle(): int
    {
        $result = (new AppSync())->run(fn (string $line) => $this->line($line), (bool) $this->option('force'));
        foreach ($result['warnings'] as $warning) {
            $this->warn($warning);
        }
        if (! $result['ok']) {
            $this->error('Failed: ' . implode(', ', $result['failed']));
            foreach ($result['reasons'] as $reason) {
                $this->error($reason);
            }

            return self::FAILURE;
        }
        $this->info('Synced.');

        return self::SUCCESS;
    }
}
