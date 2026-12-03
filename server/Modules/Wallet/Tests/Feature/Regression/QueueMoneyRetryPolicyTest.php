<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use Tests\TestCase;

/**
 * meow-live-backend#368: log_user_coin shared a worker with ten
 * other queues in docker/jobs-supervisor.conf with no --tries at all
 * (Laravel's own default, 1) - any transient failure (a Redis blip, a
 * deploy mid-job) sent a coin ledger entry straight to failed_jobs with no
 * automatic retry, needing queue:retry by hand.
 *
 * This is a pure static/structural check on the supervisor config text -
 * no database, no queue driver - same reasoning as
 * QueueSupervisorCoverageTest (#189): the actual worker command line is
 * the only place these two files are honest about what a host really runs.
 *
 * Only the five money queues named in #368 are checked. Every other queue
 * in these files keeps whatever policy it already had - this guard is not
 * an opinion on the rest.
 */
class QueueMoneyRetryPolicyTest extends TestCase
{
    /** One label for every worker config: the base's own file plus each module's deploy/supervisor/jobs/*.conf (the money queues live in their modules). */
    private const SUPERVISOR_CONFS = [
        'docker/jobs-supervisor.conf + Modules/*/deploy/supervisor/jobs/*.conf',
    ];

    /** @return array<int, string> */
    private function supervisorFiles(): array
    {
        $files = array_merge(
            [base_path('docker/jobs-supervisor.conf')],
            glob(base_path('Modules/*/deploy/supervisor/jobs/*.conf')) ?: []
        );

        return array_values(array_filter($files, 'is_file'));
    }

    /** Queue => whether a retry is currently safe (verified against the underlying job's own idempotency). */
    private const MONEY_QUEUES = [
        'log_user_coin' => true,
        'wallet' => true,
        'gifts' => true,
        // 'luckyGift' left with the old lucky engine (LuckyGifts 2.0.0): the round's jobs ride 'gifts', and LuckyJobsHaveAWorkerTest guards the lucky queues
        // meow-live-backend#392: IncreaseDiamondJob now claims a
        // dispatch key in increase_diamond_dispatch_claims, committed in the
        // SAME transaction as the increment - a redelivered retry is a safe
        // no-op, same as the other four queues above.
        'increment-diamond' => true,
    ];

    /**
     * @return array<int, array{queue: string, tries: ?string, backoff: ?string, line: string}>
     */
    private function workerCommandLines(string $relPath): array
    {
        $conf = '';
        foreach ($this->supervisorFiles() as $file) {
            $conf .= (string) file_get_contents($file) . "
";
        }
        $this->assertNotSame('', trim($conf), "$relPath must exist - they are the production worker configs.");

        // Config files in this repo are CRLF - matched explicitly rather
        // than relying on PCRE's multiline $ (which anchors before \n, one
        // character short of where [^\r\n]* stops on a \r\n line, so every
        // line silently failed to match without this).
        preg_match_all('/^command=.*queue:work[^\r\n]*/m', $conf, $matches);
        $this->assertNotEmpty($matches[0], "No queue:work command lines found in $relPath.");

        $workers = [];
        foreach ($matches[0] as $line) {
            if (!preg_match('/--queue=([^\s]+)/', $line, $queueMatch)) {
                continue;
            }

            preg_match('/--tries=(\d+)/', $line, $triesMatch);
            preg_match('/--backoff=([^\s]+)/', $line, $backoffMatch);

            foreach (explode(',', $queueMatch[1]) as $queue) {
                $workers[] = [
                    'queue' => trim($queue),
                    'tries' => $triesMatch[1] ?? null,
                    'backoff' => $backoffMatch[1] ?? null,
                    'line' => trim($line),
                ];
            }
        }

        return $workers;
    }

    public function test_every_money_queue_has_an_explicit_tries_flag_in_every_supervisor_conf(): void
    {
        foreach (self::SUPERVISOR_CONFS as $conf) {
            $workers = $this->workerCommandLines($conf);

            foreach (self::MONEY_QUEUES as $queue => $shouldRetry) {
                $matching = array_values(array_filter($workers, fn ($w) => $w['queue'] === $queue));

                $this->assertNotEmpty(
                    $matching,
                    "queue `{$queue}` has no queue:work worker at all in {$conf}."
                );

                foreach ($matching as $worker) {
                    $this->assertNotNull(
                        $worker['tries'],
                        "queue `{$queue}` in {$conf} has no explicit --tries (Laravel's silent default is 1): {$worker['line']}"
                    );
                }
            }
        }
    }

    /**
     * meow-live-backend#392: IncreaseDiamondJob is now idempotent
     * (a dispatch-key claim in increase_diamond_dispatch_claims, committed
     * atomically with the increment) - increment-diamond must have moved
     * off the old --tries=1 safety floor onto a real retryable value, same
     * as the other four money queues.
     */
    public function test_increment_diamond_moved_off_tries_one_now_that_its_job_is_idempotent(): void
    {
        foreach (self::SUPERVISOR_CONFS as $conf) {
            $workers = $this->workerCommandLines($conf);
            $matching = array_values(array_filter($workers, fn ($w) => $w['queue'] === 'increment-diamond'));

            $this->assertNotEmpty($matching, "queue `increment-diamond` has no worker in {$conf}.");

            foreach ($matching as $worker) {
                $this->assertNotSame(
                    '1',
                    $worker['tries'],
                    "increment-diamond in {$conf} is still pinned at --tries=1, but IncreaseDiamondJob "
                    . "is idempotent now (meow-live-backend#392) - it should retry like the "
                    . "other money queues: {$worker['line']}"
                );
                $this->assertGreaterThan(
                    1,
                    (int) $worker['tries'],
                    "increment-diamond in {$conf} must have a real retryable --tries value: {$worker['line']}"
                );
            }
        }
    }

    /**
     * The four retry-safe money queues get a real backoff, not tries=N with
     * no delay between attempts (which would hammer a still-down dependency
     * immediately N times in a row).
     */
    public function test_every_retryable_money_queue_has_a_backoff(): void
    {
        foreach (self::SUPERVISOR_CONFS as $conf) {
            $workers = $this->workerCommandLines($conf);

            foreach (self::MONEY_QUEUES as $queue => $shouldRetry) {
                if (!$shouldRetry) {
                    continue;
                }

                $matching = array_values(array_filter($workers, fn ($w) => $w['queue'] === $queue));
                foreach ($matching as $worker) {
                    $this->assertNotNull(
                        $worker['backoff'],
                        "queue `{$queue}` in {$conf} has --tries but no --backoff, retrying immediately N times in a row: {$worker['line']}"
                    );
                }
            }
        }
    }
}
