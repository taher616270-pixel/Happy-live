<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use App\Support\FailedJobs\FailedJobRules;
use Throwable;

/**
 * Push SELECTED failed jobs back onto their queue, naming each one.
 *
 * Never all of them. A replay is not safe for every job class: a failed
 * a reward job re-run today pays whoever is in the space NOW, not the
 * people who were there. So the command refuses
 * to run without --class and/or --uuid, lists exactly what it matched, and asks
 * before re-queuing unless --force. Both filters select (a row matching either is
 * included); a class filter is the job's short class name, compared exactly.
 *
 * Classes in DENY are never re-queued, whatever the flags: a run whose filter
 * names one, or matches a row of one, re-queues nothing. Those rows stay in
 * failed_jobs as evidence (queue:prune-failed-keeping-records keeps them).
 *
 * Rows are selected in SQL - failed_jobs carries whole payloads, and reading every
 * one of them into PHP to pick a few is a table scan into memory.
 *
 * What this can and cannot know: `queue:retry` only hands the payload back to the
 * queue and removes the failed_jobs row. Whether the job then succeeds is decided
 * later by a worker, and a job that fails again comes back as a NEW failed_jobs row.
 * The report therefore says "re-queued", never "succeeded".
 *
 * It used to pass failed_jobs.id to `queue:retry`, but the configured failer
 * (database-uuids) looks jobs up by uuid: nothing was ever re-queued.
 */
class RetryAndDeleteFailedJobs extends Command
{
    protected $signature = 'queue:retry-safe
        {--class=* : Short class name of the jobs to re-queue, the class name without its namespace}
        {--uuid=* : failed_jobs.uuid of a job to re-queue}
        {--force : Re-queue without asking}';

    protected $description = 'Re-queue the failed jobs selected by --class/--uuid and report which ones could not be re-queued';

    public function handle(): int
    {
        $classes = array_values(array_filter((array) $this->option('class')));
        $uuids = array_values(array_filter((array) $this->option('uuid')));

        if ($classes === [] && $uuids === []) {
            $this->error('Refusing to re-queue every failed job: replaying some job classes pays the wrong people. Pass --class=ShortName and/or --uuid=...');
            return self::FAILURE;
        }

        foreach (FailedJobRules::denied() as $class => $reason) {
            if (in_array(class_basename($class), $classes, true)) {
                $this->error('Refusing: ' . class_basename($class) . " is never re-queued, --force or not - {$reason}.");
                return self::FAILURE;
            }
        }

        // with no rule registered the group below would add no condition at all and match every row: nothing is denied then
        $denied = FailedJobRules::denied() === [] ? collect() : $this->matching($classes, $uuids)
            ->where(function (Builder $q) {
                foreach (array_keys(FailedJobRules::denied()) as $class) {
                    $q->orWhereRaw("payload LIKE ? ESCAPE '|'", [$this->classPattern(class_basename($class))]);
                }
            })
            ->orderBy('id')
            ->pluck('uuid');

        if ($denied->isNotEmpty()) {
            $this->error('Refusing: the filter matches jobs that are never re-queued, --force or not - ' . implode('; ', FailedJobRules::denied()) . '. Nothing was re-queued. Denied: ' . $denied->implode(', '));
            return self::FAILURE;
        }

        $selected = $this->matching($classes, $uuids)
            ->where(function (Builder $q) {
                foreach (array_keys(FailedJobRules::denied()) as $class) {
                    $q->whereRaw("payload NOT LIKE ? ESCAPE '|'", [$this->classPattern(class_basename($class))]);
                }
            })
            ->orderBy('id')
            ->get(['id', 'uuid', 'payload', 'failed_at'])
            ->map(function ($row) {
                $payload = json_decode($row->payload, true);
                $row->jobClass = $payload['displayName'] ?? ($payload['job'] ?? 'UnknownJob');
                return $row;
            });

        if ($selected->isEmpty()) {
            $this->info('No failed jobs match the filter.');
            return self::SUCCESS;
        }

        $this->table(['uuid', 'class', 'failed_at'], $selected->map(fn ($row) => [$row->uuid, $row->jobClass, $row->failed_at])->all());

        if (! $this->option('force') && ! $this->confirm("Re-queue these {$selected->count()} failed jobs?")) {
            $this->warn('Nothing re-queued.');
            return self::FAILURE;
        }

        $notRequeued = [];

        foreach ($selected as $job) {
            $key = $job->uuid ?: $job->id;

            try {
                Artisan::call('queue:retry', ['id' => [$key]]);

                if (DB::table('failed_jobs')->where('id', $job->id)->exists()) {
                    $this->warn("{$job->jobClass} ({$key}) could not be re-queued - still in failed_jobs.");
                    $notRequeued[] = ['class' => $job->jobClass, 'key' => $key, 'output' => trim(Artisan::output())];
                } else {
                    $this->line("{$job->jobClass} ({$key}) re-queued; the worker decides the outcome - a new failure shows up in failed_jobs again.");
                }
            } catch (Throwable $e) {
                $this->error("Error re-queuing {$job->jobClass} ({$key}): {$e->getMessage()}");
                $notRequeued[] = ['class' => $job->jobClass, 'key' => $key, 'error' => $e->getMessage()];
            }
        }

        if ($notRequeued !== []) {
            $logFile = storage_path('logs/failed_jobs_retry.log');
            file_put_contents(
                $logFile,
                '[' . now() . "] Failed jobs that could not be re-queued:\n" . json_encode($notRequeued, JSON_PRETTY_PRINT) . "\n\n",
                FILE_APPEND
            );

            $this->warn(count($notRequeued) . " failed jobs could not be re-queued. Logged to: {$logFile}");

            return self::FAILURE;
        }

        $this->info("{$selected->count()} failed jobs re-queued.");

        return self::SUCCESS;
    }

    /** failed_jobs rows whose uuid is one of $uuids or whose job's short class name is one of $classes. */
    private function matching(array $classes, array $uuids): Builder
    {
        return DB::table('failed_jobs')->where(function (Builder $q) use ($classes, $uuids) {
            if ($uuids !== []) {
                $q->whereIn('uuid', $uuids);
            }
            foreach ($classes as $class) {
                $q->orWhereRaw("payload LIKE ? ESCAPE '|'", [$this->classPattern($class)]);
            }
        });
    }

    /**
     * The job's own class, not the word anywhere: the payload stores the FQCN
     * JSON-escaped ("...\\Jobs\\ShortName"), and a job's payload can also carry
     * user-controlled request data. Anchoring on the escaped backslash before the
     * name and the closing quote after it is something user data cannot produce - a
     * quote inside it is always escaped - and makes the match exact:
     * FooJob does not select NewFooJob. '|' is the LIKE escape,
     * because '\' is a literal in the JSON and its meaning in LIKE depends on sql_mode.
     */
    private function classPattern(string $shortName): string
    {
        return '%\\\\' . str_replace(['|', '%', '_'], ['||', '|%', '|_'], $shortName) . '"%';
    }
}
