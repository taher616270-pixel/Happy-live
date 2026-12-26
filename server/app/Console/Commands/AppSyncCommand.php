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
        $result = $this->runSync(fn (string $line) => $this->line($line), (bool) $this->option('force'));
        foreach ($result['warnings'] as $warning) {
            $this->warn($warning);
        }
        foreach ($result['skipped'] as $skipped) {
            $this->warn($skipped);
        }
        if (! $result['ok']) {
            $this->error('Failed: ' . implode(', ', $result['failed']));

            return self::FAILURE;
        }
        $this->info('Synced.');

        return self::SUCCESS;
    }

    /** @return array{ok:bool,failed:list<string>,warnings:list<string>,reasons:list<string>,skipped:list<string>} */
    protected function runSync(callable $say, bool $force): array
    {
        return (new AppSync())->run($say, $force);
    }
}
