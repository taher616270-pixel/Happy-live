<?php

declare(strict_types=1);

namespace Modules\Profile\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Modules\Profile\PersonalData\Services\FirstInfoMissing;

/**
 * Finds the accounts that were let in without the details every account has (name, photo, date of birth, gender, country): their
 * first-login flag is down, so the app never asks them. Without --apply it only lists; with --apply it raises the flag on exactly those,
 * and the next sign-in or my-data answer sends them to "tell us about yourself". Nothing else of the account is touched. One-off: run
 * by the person who owns the server, after a dry run.
 */
final class FirstInfoReport extends Command
{
    protected $signature = 'profile:first-info-report {--apply : raise the first-login flag on the accounts found} {--limit=50 : how many to list}';

    protected $description = 'List (and with --apply, call back to the details screen) the accounts that lack name, photo, birthday, gender or country';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $found = 0;
        $listed = [];
        $byField = [];
        User::query()->where(fn ($q) => $q->where('is_first_login', 0)->orWhereNull('is_first_login'))->select('users.*')
            ->chunkById(500, function ($users) use ($apply, &$found, &$listed, &$byField) {
                foreach ($users as $user) {
                    $missing = FirstInfoMissing::of($user);
                    if ($missing === []) {
                        continue;
                    }
                    $found++;
                    foreach ($missing as $field) {
                        $byField[$field] = ($byField[$field] ?? 0) + 1;
                    }
                    if (count($listed) < (int) $this->option('limit')) {
                        $listed[] = [$user->id, (string) $user->name, implode(', ', $missing)];
                    }
                    if ($apply) {
                        User::query()->whereKey($user->id)->update(['is_first_login' => 1]);
                    }
                }
            });

        $this->table(['id', 'name', 'missing'], $listed);
        $this->line(($apply ? 'raised the flag on ' : 'would raise the flag on ') . $found . ' account(s)');
        foreach ($byField as $field => $count) {
            $this->line("  {$field}: {$count}");
        }

        return self::SUCCESS;
    }
}
