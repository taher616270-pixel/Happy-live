<?php

namespace Modules\Targets\Console;

use Modules\Targets\Jobs\AccrueUnitTargetDiamonds;
use Modules\Targets\Entities\UnitTargetAccrual;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Drops unit target accrual receipts old enough that no delivery of their job
 * can still arrive.
 *
 * WHY THERE HAS TO BE ONE. unit_target_accruals is the only table in an earlier change that
 * grows with GIFTS RECEIVED - one row per gift per host - and it exists purely
 * so a redelivered job is not counted twice. Measured at about 165 bytes a row
 * with its indexes, an install taking a million gifts a day writes roughly
 * 60 GB a year of rows that stop meaning anything within minutes.
 *
 * WHAT "OLD ENOUGH" IS, AND WHY AGE ALONE IS NOT THE ANSWER. A receipt may only
 * be dropped once the queue can no longer hand the same payload to a worker.
 * For a job the queue has given up on and thrown away that is retry_after
 * (300 seconds on `increment-diamond`, the database driver) plus its retries
 * and backoff (3 tries, 30/60/120 seconds) - minutes, and the seven-day default
 * is three orders of magnitude of headroom.
 *
 * But this job is in PruneFailedJobsKeepingRecords's money list, so a FAILED one
 * is kept in failed_jobs indefinitely and this repo deliberately replays such
 * rows (queue:retry-safe). Age cannot see that: a receipt pruned on day 8 whose
 * job is replayed on day 40 counts the gift twice. So the receipts of every
 * accrual currently sitting in failed_jobs are excluded by identity, whatever
 * their age - and if one of those payloads cannot be read, the run refuses
 * rather than guesses.
 *
 * MINIMUM_DAYS refuses a retention that makes the age trade the wrong way
 * round, whoever types the flag.
 *
 * Deletes in bounded chunks with a pause between them: this table is on the
 * gift path's write set, and a single multi-million-row DELETE holds locks and
 * fills the binlog while every gift waits.
 */
class PruneUnitTargetAccrualsCommand extends Command
{
    protected $signature = 'unit-target:prune-accruals
                            {--days=7 : drop receipts older than this many days}
                            {--chunk=5000 : rows per delete}
                            {--skip-unreadable : prune anyway when a failed job payload cannot be read, keeping every receipt that CAN be identified}';

    protected $description = 'Drop unit target accrual receipts no redelivery can still need';

    /**
     * Below this, a receipt could still be needed by a job the queue has not
     * finished retrying, and dropping it means counting a gift twice.
     */
    public const MINIMUM_DAYS = 2;

    public function handle(): int
    {
        $days = (int) $this->option('days');

        if ($days < self::MINIMUM_DAYS) {
            $this->error(sprintf(
                'Refusing to prune receipts younger than %d days (asked for %d): a receipt the queue can still '
                . 'need is what stops a redelivered gift being counted twice.',
                self::MINIMUM_DAYS,
                $days
            ));

            return self::FAILURE;
        }

        $cutoff = Carbon::now()->subDays($days);
        $chunk = max(100, (int) $this->option('chunk'));
        $deleted = 0;

        // THE RECEIPTS OF JOBS THAT ARE STILL REPLAYABLE, whatever their age.
        //
        // Retention bounded by retry_after and backoff is only right for a job
        // the queue has given up on and thrown away. This one is in
        // PruneFailedJobsKeepingRecords's money list, so its failed_jobs row is
        // kept for ever and this repo deliberately replays such rows
        // (queue:retry-safe). A receipt pruned on day 8 and its job replayed on
        // day 40 counts the gift twice - which is the whole thing the receipt
        // exists to stop.
        [$stillReplayable, $unreadable] = $this->digestsOfFailedAccruals();

        // AN UNREADABLE PAYLOAD MUST NOT STOP PRUNING FOR EVER. The refusal was
        // the right instinct and the wrong duration: that failed_jobs row is
        // deliberately never deleted (the job is in the money list of
        // PruneFailedJobsKeepingRecords), so one corrupt payload silenced the
        // pruner permanently on the table that grows ~60 GB a year - announced
        // by nothing but a Log::critical.
        //
        // The default is still to refuse, because guessing is how a gift gets
        // paid twice. --skip-unreadable is the operator deciding to prune
        // everything that CAN be identified, and the run still ends non-zero so
        // the scheduler and the log keep saying something is wrong.
        if ($unreadable > 0 && ! $this->option('skip-unreadable')) {
            $this->error(sprintf(
                'Refusing to prune: %d failed AccrueUnitTargetDiamonds payload(s) could not be read, so the '
                . 'receipts they may still need cannot be identified. Nothing was deleted. Resolve them, or '
                . 're-run with --skip-unreadable to prune everything that can be identified.',
                $unreadable
            ));

            return self::FAILURE;
        }

        do {
            $rows = UnitTargetAccrual::query()
                ->where('created_at', '<', $cutoff)
                ->when($stillReplayable !== [], fn ($q) => $q->whereNotIn('accrual_digest', $stillReplayable))
                ->limit($chunk)
                ->delete();

            $deleted += $rows;

            if ($rows > 0) {
                // Let the gift path through between chunks.
                usleep(100000);
            }
        } while ($rows > 0);

        $this->info("Pruned {$deleted} unit target accrual receipt(s) older than {$cutoff->toDateTimeString()}.");

        if ($deleted > 0) {
            Log::info('unit-target:prune-accruals removed receipts', [
                'deleted' => $deleted,
                'older_than' => $cutoff->toDateTimeString(),
                'unreadable_failed_payloads' => $unreadable,
            ]);
        }

        if ($unreadable > 0) {
            // Pruned on the operator's word, but the exit code still says so: a
            // scheduled task that only ever reports SUCCESS is one nobody reads.
            $this->error(sprintf(
                '%d failed AccrueUnitTargetDiamonds payload(s) could not be read; their receipts may have been '
                . 'pruned, so a replay of those jobs could count their gifts twice.',
                $unreadable
            ));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * The receipt digests of every AccrueUnitTargetDiamonds still sitting in
     * failed_jobs, and how many payloads could not be read at all.
     *
     * A payload this cannot read is a job that can still be replayed and whose
     * receipt cannot be identified. It is COUNTED rather than fatal, and the
     * caller decides what to do about it - see --skip-unreadable there. A
     * failed accrual is an incident either way, so the set is small and reading
     * it costs nothing.
     *
     * @return array{0: array<int, string>, 1: int}
     */
    private function digestsOfFailedAccruals(): array
    {
        $rows = DB::table('failed_jobs')
            ->whereRaw("payload LIKE ? ESCAPE '|'", ['%\\\\AccrueUnitTargetDiamonds"%'])
            ->pluck('payload');

        $digests = [];
        $unreadable = 0;

        foreach ($rows as $payload) {
            $key = $this->accrualKeyOf($payload);

            if ($key === null) {
                $unreadable++;

                Log::critical('unit-target:prune-accruals could not read the accrual key of a failed job', [
                    'failed_jobs_payload_head' => mb_substr((string) $payload, 0, 200),
                ]);

                continue;
            }

            $digests[] = UnitTargetAccrual::digestFor($key);
        }

        return [$digests, $unreadable];
    }

    /**
     * The accrual key inside a serialized job payload.
     *
     * The job object is unserialized and asked - the same thing queue:retry
     * does to replay it - rather than pattern-matched out of the string, whose
     * shape is Laravel's business and which also carries values this has no
     * reason to parse.
     */
    private function accrualKeyOf(?string $payload): ?string
    {
        $decoded = json_decode((string) $payload, true);
        $command = $decoded['data']['command'] ?? null;

        if (! is_string($command)) {
            return null;
        }

        // ASKING THE JOB IS PART OF READING IT. accrualKey() used to sit
        // outside this try, so a payload missing a promoted constructor
        // property - exactly the shape this method exists to survive - crashed
        // the command with a raw \Error instead of reaching the refusal that
        // was designed for it.
        try {
            $job = unserialize($command);

            if (! $job instanceof AccrueUnitTargetDiamonds) {
                return null;
            }

            // The job answers for itself, including for a payload from before
            // the key existed - the ledger deduplicates on exactly that value.
            return $job->accrualKey();
        } catch (\Throwable) {
            return null;
        }
    }
}
