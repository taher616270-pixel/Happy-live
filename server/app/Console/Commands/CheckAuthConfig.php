<?php

namespace App\Console\Commands;

use App\Support\AuthConfigCheck;
use Illuminate\Console\Command;

/**
 * Read-only sign-in configuration check, meant for the deploy tool --verify.
 * Prints one line per provider (key NAMES only, never a value) and exits 1
 * when a provider that must work here is not configured.
 */
class CheckAuthConfig extends Command
{
    protected $signature = 'appgo:auth-check
        {--require= : comma list of extra providers this client ships and that must be configured}';

    protected $description = 'Check that every sign-in provider this install needs is configured (never prints a value)';

    public function handle(): int
    {
        $require = array_values(array_filter(explode(',', (string) $this->option('require'))));
        $rows = AuthConfigCheck::run($require);

        foreach ($rows as $row) {
            $line = sprintf(
                '%-26s %-11s%s%s',
                $row['provider'],
                strtoupper($row['status']),
                $row['keys'] ? '  keys: ' . implode(', ', $row['keys']) : '',
                $row['note'] !== '' ? '  (' . $row['note'] . ')' : ''
            );

            match ($row['status']) {
                AuthConfigCheck::MISSING => $this->error($line),
                AuthConfigCheck::OK => $this->info($line),
                default => $this->line($line),
            };
        }

        if (AuthConfigCheck::failed($rows)) {
            $this->error('AUTH CONFIG BROKEN: a provider that must work on this install is not configured.');

            return self::FAILURE;
        }

        $this->info('AUTH CONFIG OK');

        return self::SUCCESS;
    }
}
