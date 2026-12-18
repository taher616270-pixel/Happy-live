<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Sync\AppSync;
use Illuminate\Database\Console\Migrations\MigrateCommand;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `php artisan migrate`, and on a server that already ran migrations (an update) it ends with the sync of AppSync, so the sidebar, the
 * translations and the other rows that live in code arrive with the new schema and nobody has to remember `db:seed`.
 *
 * It runs also when nothing is pending: the sidebar can change with no migration at all. Not on a first install (the migrations
 * table is empty before it; the install steps run `db:seed`), not inside `migrate:fresh` (same: the tables are gone first), not for a
 * feature's own `migrate --path` (feature:install does its own), not on `--pretend`, `--seed` or `--database`, not under tests, and
 * not when APPGO_SYNC_AFTER_MIGRATE=false. A sync that fails is printed and logged and does not undo the migrations, but the command exits with FAILURE so a deploy gate stops: run `appgo:sync`.
 */
class SyncingMigrateCommand extends MigrateCommand
{
    /**
     * The sync runs the new migrations of a feature with `migrate --path` (feature:upgrade), and artisan has ONE object per command: that inner
     * run is this same object, and the framework points its output at the inner run's buffer and leaves it there. Everything the outer migrate
     * said afterwards, the refusal of a feature included, went into that buffer: the server owner saw exit 1 and no word of why.
     */
    public function run(InputInterface $input, OutputInterface $output): int
    {
        $outer = [$this->input, $this->output, $this->components];
        try {
            return parent::run($input, $output);
        } finally {
            [$this->input, $this->output, $this->components] = $outer;
        }
    }

    public function handle()
    {
        $existing = $this->shouldSync();

        $exit = $this->migrate();

        if ($existing && $exit === self::SUCCESS && ! $this->syncRows()) {
            return self::FAILURE;
        }

        return $exit;
    }

    protected function shouldSync(): bool
    {
        return self::syncApplies($this->options(), underTests: app()->runningUnitTests()) && AppSync::isExistingInstall();
    }

    protected function migrate(): int
    {
        return (int) parent::handle();
    }

    /** @return array{ok:bool,failed:array<int,string>,warnings:array<int,string>,reasons?:array<int,string>} */
    protected function runSync(callable $say): array
    {
        return (new AppSync())->run($say);
    }

    /** @param array<string, mixed> $options the options of the migrate command */
    public static function syncApplies(array $options, bool $underTests): bool
    {
        if ($underTests || filter_var(env('APPGO_SYNC_AFTER_MIGRATE', true), FILTER_VALIDATE_BOOLEAN) === false) {
            return false;
        }

        return empty($options['pretend']) && empty($options['seed']) && empty($options['path']) && empty($options['database']);
    }

    /** @return bool false when the sync failed (the migrations stay applied) */
    private function syncRows(): bool
    {
        $this->components->info('Migrations done on an existing install: syncing the rows that live in code (appgo:sync).');
        try {
            $result = $this->runSync(fn (string $line) => $this->line($line));
        } catch (\Throwable $e) {
            Log::critical('appgo.sync.after_migrate_failed', ['exception' => $e]);
            $this->components->error('The sync after migrate failed (' . get_class($e) . ', the message is in the log). The migrations ARE applied; run `php artisan appgo:sync` and read its output.');

            return false;
        }
        foreach ($result['warnings'] as $warning) {
            $this->components->warn($warning);
        }
        if (! $result['ok']) {
            $this->components->error('The sync after migrate failed at: ' . implode(', ', $result['failed']) . '. The migrations ARE applied; run `php artisan appgo:sync` and read its output.');
            foreach ($result['reasons'] ?? [] as $reason) {
                $this->error($reason);
            }

            return false;
        }

        return true;
    }
}
