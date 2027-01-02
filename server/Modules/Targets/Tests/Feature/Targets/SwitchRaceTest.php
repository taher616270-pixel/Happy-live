<?php

namespace Modules\Targets\Tests\Feature\Targets;

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\Targets\Jobs\ReconcileTargetSystemSwitchCarry;
use Modules\Targets\Jobs\SettleTargetSystemSwitch;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Modules\Targets\Tests\Concerns\BuildsASwitchCarryWorld;

/**
 * The switch tiered->unit with gifts on BOTH sides of T, late bucket writes,
 * and the settlement itself in TWO concurrent OS processes (a duplicated delivery of the job).
 */
class SwitchRaceTest extends AgencyRegressionTestCase
{
    use BuildsASwitchCarryWorld;

    private const UNIT = 10000;
    private const INITIAL = 40000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTheWorld();
        Bus::fake([ReconcileTargetSystemSwitchCarry::class, SettleTargetSystemSwitch::class]);
    }

    protected function tearDown(): void
    {
        $this->cleanUpTheWorld();
        parent::tearDown();
    }

    public function test_gifts_on_both_sides_late_buckets_and_two_settlers(): void
    {
        $this->ladder(100000000);
        $hosts = [$this->host(), $this->host()];
        foreach ($hosts as $h) {
            $this->receivedThisMonth($h, self::INITIAL);
            DB::table('users_wallets')->insertOrIgnore(['user_id' => $h->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('agency_wallets')->insertOrIgnore(['agency_id' => $this->agencyId, 'created_at' => now(), 'updated_at' => now()]);
        $this->policy(self::UNIT, '1.0000');
        $agencyBefore = $this->agencyBalance();

        $baseline = (int) DB::table('unit_target_system_changes')->max('id');
        $t0 = (int) ((microtime(true) + (int) (getenv('QA_LEAD') ?: 18)) * 1000000);
        $switchAt = $t0 + 600000;
        $procs = [];
        $gifts = [3000, 7000, 1500, 9000, 2500, 4000];
        $i = 0;
        // 12 live gifts spread over 1.2s around T (+0.6s)
        for ($k = 0; $k < 12; $k++) {
            $h = $hosts[$k % 2];
            $procs[] = $this->spawn('gift_worker.php', [(string) $h->id, (string) $this->agencyId, (string) $gifts[$k % 6], (string) ($t0 + random_int(0, (int) (getenv("QA_SPREAD") ?: 6000000))), 'live', '0']);
        }
        // 4 gifts sent BEFORE T whose bucket write lands after the settlement (IncreaseDiamondJob late)
        for ($k = 0; $k < 4; $k++) {
            $h = $hosts[$k % 2];
            $procs[] = $this->spawn('gift_worker.php', [(string) $h->id, (string) $this->agencyId, '2000', (string) ($t0 + random_int(0, 300000)), 'late', (string) ($t0 + 9000000)]);
        }
        // the settlement, delivered twice, racing the live gifts
        $procs[] = $this->spawn('settle_worker.php', [(string) ($switchAt + 50000), (string) $baseline], 'sync');
        $procs[] = $this->spawn('settle_worker.php', [(string) ($switchAt + 50000), (string) $baseline], 'sync');

        while ((int) (microtime(true) * 1000000) < $switchAt) {
            usleep(200);
        }
        $switchMs = (int) (microtime(true) * 1000);
        $changeId = $this->switchTo(UnitTargetSystem::UNIT);
        fwrite(STDERR, "QA switch change={$changeId} at_ms={$switchMs}\n");

        $results = $this->collect($procs);
        $ok = [];
        foreach ($results as $r) {
            if (preg_match('/^OK (\{.*\})$/m', $r['stdout'], $m) === 1) {
                $ok[] = json_decode($m[1], true);
            }
        }
        $this->assertCount(count($procs), $ok, 'every process must confirm: ' . json_encode($results));

        foreach ([1, 2, 3, 4] as $pass) {
            (new ReconcileTargetSystemSwitchCarry($changeId, $pass))->handle($this->ledger());
        }

        $sides = ['before' => 0, 'after' => 0, 'late' => 0];
        foreach ($ok as $c) {
            if (isset($c['mode'])) {
                $sides[$c['mode'] === 'late' ? 'late' : ($c['saw_unit'] ? 'after' : 'before')]++;
            }
        }
        fwrite(STDERR, 'QA sides ' . json_encode($sides) . "\n");

        $unitsAll = 0;
        foreach ($hosts as $h) {
            $sent = self::INITIAL;
            foreach ($ok as $c) {
                if (($c['user_id'] ?? null) === (int) $h->id) {
                    $sent += $c['diamonds'];
                }
            }
            $counter = $this->counterOf($h);
            $accrued = (int) DB::table('unit_target_accruals')->where('user_id', $h->id)->sum('diamonds');
            $units = intdiv($sent, self::UNIT);
            $unitsAll += $units;
            fwrite(STDERR, "QA host {$h->id} sent={$sent} accrued={$accrued} counted={$counter->counted_diamonds} units_paid={$counter->units_paid} wallet={$this->hostBalance($h)}\n");
            foreach (DB::table('unit_target_accruals')->where('user_id', $h->id)->orderBy('id')->get(['id','source_type','diamonds','epoch','created_at']) as $a) { fwrite(STDERR, 'QA   accrual ' . json_encode($a) . "
"); }
            fwrite(STDERR, 'QA   queue ' . json_encode(DB::table('f_targets__switch_hosts')->where('user_id', $h->id)->first()) . "
");
            foreach ($ok as $c) { if (($c['user_id'] ?? null) === (int) $h->id) { fwrite(STDERR, 'QA   gift ' . json_encode($c) . "
"); } }
            $this->assertSame($sent, $accrued, 'receipts = diamonds sent');
            $this->assertSame($sent, (int) $counter->counted_diamonds, 'no diamond lost or counted twice');
            $this->assertSame($units, (int) $counter->units_paid);
            $this->assertSame(0, bccomp(bcmul('1.0000', (string) $units, 4), $this->hostBalance($h), 4), 'host wallet = units x $1');
            $this->assertSame(1, DB::table('f_targets__switch_hosts')->where('change_id', $changeId)->where('user_id', $h->id)->count());
        }
        $this->assertSame(0, bccomp(bcadd($agencyBefore, bcmul('0.1000', (string) $unitsAll, 4), 4), $this->agencyBalance(), 4), 'agency wallet = units x $0.10');
    }

    private function spawn(string $script, array $args, string $queue = 'sync'): array
    {
        $env = getenv();
        $env['QA_ROOT'] = base_path();
        $env['QA_QUEUE'] = $queue;
        $env['QA_FAKE_RECONCILE'] = '1';
        $p = proc_open(array_merge([PHP_BINARY, __DIR__ . DIRECTORY_SEPARATOR . $script, DB::getDatabaseName()], $args),
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
        $this->assertTrue(is_resource($p));
        fclose($pipes[0]);

        return ['proc' => $p, 'pipes' => $pipes, 'script' => $script];
    }

    private function collect(array $procs): array
    {
        $out = [];
        foreach ($procs as $i => $e) {
            $so = stream_get_contents($e['pipes'][1]);
            $se = stream_get_contents($e['pipes'][2]);
            fclose($e['pipes'][1]);
            fclose($e['pipes'][2]);
            $code = proc_close($e['proc']);
            $out[] = ['exit' => $code, 'stdout' => trim($so), 'stderr' => trim($se)];
            if ($e["script"] !== "gift_worker.php" || getenv("QA_VERBOSE")) fwrite(STDERR, sprintf("QA %s[%d] exit=%d out=%s err=%s\n", $e['script'], $i, $code, trim($so) ?: '-', substr(trim($se), 0, 300) ?: '-'));
        }

        return $out;
    }
}
