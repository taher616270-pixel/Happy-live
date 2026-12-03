<?php

namespace Modules\Wallet\Tests\Feature\Audit;

use App\Support\FailedJobs\FailedJobRules;
use App\Support\Media\MediaAuditTargets;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * R1 (wave 6): the media audit's tables and the failed-job rules (which failed jobs are the only record of money, which are
 * never replayed) used to be constants of three base commands that named feature models and jobs. They are now registries the
 * features fill from their providers. The golden (Modules/Wallet/Tests/Fixtures/command-registries-golden.json) was generated from those
 * constants BEFORE the move: after the whole app has booted the registries have to hold exactly the same classes with exactly the
 * same wording - the wording is what the MONEY-CRITICAL log line and the refusal print.
 *
 * 2026-11-28: the golden follows what the features have registered since (a new feature's media and its reward job, LuckyGifts' FinishLuckyRound in place of the
 * removed ProcessLuckyGiftPostJob, the emoji image type); a class that is registered by an installed feature and missing from it, or worded differently, still fails.
 */
class CommandRegistriesGoldenTest extends TestCase
{
    use \Modules\Wallet\Tests\Support\NeedsOtherFeatures;

    private function golden(): array
    {
        return json_decode((string) file_get_contents(base_path('Modules/Wallet/Tests/Fixtures/command-registries-golden.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    /** a feature's class of the golden counts only where that feature is installed here (a registry fills from the providers of the installed ones) */
    private function installed(string $class): bool
    {
        if (preg_match('/^Modules\\\\([A-Za-z]+)\\\\/', $class, $m) !== 1) {
            return false;
        }

        return \Nwidart\Modules\Facades\Module::has($m[1]) && \Nwidart\Modules\Facades\Module::isEnabled($m[1]);
    }

    public function test_the_media_audit_targets_are_the_ones_the_command_listed(): void
    {
        $this->needs(['achievement_levels', 'coin_logs']);
        $now = MediaAuditTargets::all();
        $golden = array_filter($this->golden()['media_audit'], fn (array $targets, string $slug): bool => isset($now[$slug]) || $this->installed((string) ($targets[0][3] ?? '')), ARRAY_FILTER_USE_BOTH);
        ksort($now);
        ksort($golden);

        $this->assertSame($golden, $now);
    }

    public function test_the_kept_failed_jobs_are_the_same_classes_with_the_same_wording(): void
    {
        $this->needs(['achievement_levels', 'coin_logs']);
        $now = FailedJobRules::kept();
        $golden = array_filter($this->golden()['keep'], fn (string $text, string $class): bool => isset($now[$class]) || $this->installed($class), ARRAY_FILTER_USE_BOTH);
        ksort($now);
        ksort($golden);

        $this->assertSame($golden, $now);
    }

    public function test_the_never_replayed_jobs_are_the_same_with_the_same_wording(): void
    {
        $this->needs(['achievement_levels', 'coin_logs']);
        $now = FailedJobRules::denied();
        $golden = array_filter($this->golden()['deny'], fn (string $text, string $class): bool => isset($now[$class]) || $this->installed($class), ARRAY_FILTER_USE_BOTH);
        ksort($now);
        ksort($golden);

        $this->assertSame($golden, $now);
    }

    public function test_the_wallet_registers_its_two_ledger_jobs_and_replays_none(): void
    {
        try {
            FailedJobRules::flush();
            $this->assertSame([], FailedJobRules::kept());
            $this->assertSame([], FailedJobRules::denied());

            \Modules\Wallet\Support\WalletFailedJobRules::register();

            $this->assertSame([\Modules\Wallet\Jobs\LogUserCoinProfit::class, \Modules\Wallet\Jobs\LogUserCumulativeCoinProfit::class], array_keys(FailedJobRules::kept()));
            $this->assertSame([], FailedJobRules::denied(), 'the diamond job rule belongs to the agencies feature');
        } finally {
            FailedJobRules::flush(); // the next test boots its own app, whose providers register again
        }
    }

    public function test_retry_safe_with_no_deny_rule_does_not_treat_every_row_as_denied(): void
    {
        $uuid = (string) \Illuminate\Support\Str::uuid();
        DB::beginTransaction();
        try {
            DB::table('failed_jobs')->insert([
                'uuid' => $uuid,
                'connection' => 'database',
                'queue' => 'default',
                'payload' => json_encode(['displayName' => 'App\\Jobs\\SomeHarmlessJob', 'job' => 'x', 'data' => ['commandName' => 'App\\Jobs\\SomeHarmlessJob']]),
                'exception' => 'x',
                'failed_at' => now(),
            ]);
            FailedJobRules::flush();

            // answers "nothing to ask for" (no --class/--uuid) is not this case: the uuid selects the row, and it must not be refused as a never-replayed job
            $code = Artisan::call('queue:retry-safe', ['--uuid' => [$uuid], '--force' => true]);
            $out = Artisan::output();

            $this->assertStringNotContainsString('never re-queued', $out);
            $this->assertSame(0, $code, $out);
        } finally {
            DB::rollBack();
            FailedJobRules::flush();
        }
    }
}
