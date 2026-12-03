<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Support\FailedJobs\FailedJobRules;

/**
 * queue:prune-failed, except for the failed jobs a feature registered as the only record of something owed (FailedJobRules).
 *
 * Such a job's payload is what `queue:retry` replays, or - when it must never be replayed - the evidence a
 * compensation is built from. The plain `queue:prune-failed --hours=720` deleted both after 30 days with
 * nothing said. They are kept for as long as they exist and counted every run at CRITICAL, one line per
 * class, each saying what may and may not be done with them.
 */
class PruneFailedJobsKeepingRecords extends Command
{
    protected $signature = 'queue:prune-failed-keeping-records {--hours=720 : Prune other failed jobs older than this many hours}';

    protected $description = 'Prune old failed jobs, keeping (and reporting) the ones a feature registered as the only record of something owed';

    public function handle(): int
    {
        $cutoff = now()->subHours(max(1, (int) $this->option('hours')));

        $prune = DB::table('failed_jobs')->where('failed_at', '<', $cutoff);
        foreach (array_keys(FailedJobRules::kept()) as $class) {
            $prune->whereRaw("payload NOT LIKE ? ESCAPE '|'", [$this->classPattern($class)]);
        }
        // A row it cannot judge stays: a failed row may be the only record of a credit that is missing, and the feature that knows it (its
        // rule) may be off on this server. Only a job whose class is loaded here, and whose module (if it is a module's) is on, is pruned.
        $deleted = 0;
        $prune->select(['id', 'payload'])->chunkById(500, function ($rows) use (&$deleted) {
            $ids = [];
            foreach ($rows as $row) {
                if ($this->canJudge((string) $row->payload)) {
                    $ids[] = $row->id;
                }
            }
            $deleted += $ids === [] ? 0 : DB::table('failed_jobs')->whereIn('id', $ids)->delete();
        });

        foreach (FailedJobRules::kept() as $class => $meaning) {
            $kept = DB::table('failed_jobs')->whereRaw("payload LIKE ? ESCAPE '|'", [$this->classPattern($class)]);
            $count = (clone $kept)->count();

            if ($count > 0) {
                $name = class_basename($class);
                Log::critical("CRITICAL: {$count} failed {$name} {$meaning}", [
                    'oldest_failed_at' => (clone $kept)->min('failed_at'),
                    'uuids' => (clone $kept)->orderBy('id')->limit(50)->pluck('uuid')->all(),
                ]);
                $this->warn("{$count} failed {$name} kept (not pruned).");
            }
        }

        $this->info("Pruned {$deleted} failed jobs older than {$cutoff->toDateTimeString()}.");

        return self::SUCCESS;
    }

    /** The job's class is on this server and, when it belongs to a module, that module is on. Anything else is not for this command to judge. */
    private function canJudge(string $payload): bool
    {
        $class = json_decode($payload, true)['displayName'] ?? null;
        if (! is_string($class) || $class === '' || ! class_exists($class)) {
            return false;
        }
        if (preg_match('/^Modules\\\\([A-Za-z0-9_]+)\\\\/', $class, $m) === 1) {
            return \Nwidart\Modules\Facades\Module::has($m[1]) && \Nwidart\Modules\Facades\Module::isEnabled($m[1]);
        }

        return true;
    }

    /**
     * The job's own class, not the word anywhere: the payload stores the FQCN
     * JSON-escaped ("...\\Jobs\\ShortName"), and a job's payload can also carry
     * user-controlled request data. Anchoring on the escaped backslash before the
     * name and the closing quote after it is something user data cannot produce -
     * a quote inside it is always escaped. '|' is the LIKE escape, because '\' is a
     * literal in the JSON and its meaning in LIKE depends on sql_mode.
     */
    private function classPattern(string $class): string
    {
        return '%\\\\' . str_replace(['|', '%', '_'], ['||', '|%', '|_'], class_basename($class)) . '"%';
    }
}
