<?php

namespace Modules\Mall\Tests\Feature\Regression;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#423 (Adam's finding): two purchases of the same item by the same user at the same
 * instant. Each read the pack, decided "extend it" and wrote ABSOLUTE values built from what it had read - so the second
 * overwrote the first: paid 200, got 14 days / 2 units (8 runs of 8).
 *
 * This is a real race: two PHP processes (Modules/Mall/Tests/Support/Scripts/mall_buy_race.php) call MallService::buyWares() at the
 * same microsecond against COMMITTED rows, which a test inside a transaction cannot do. Every purchase that answered 200
 * must be in the pack, exactly once, and every one that did not must have cost nothing.
 */
class PurchaseRaceTest extends TestCase
{
    use \Modules\Mall\Tests\Support\OpensTheWallet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWallet();
    }

    private function race(string $scenario, int $iterations = 3): array
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('A real race needs MySQL row locks.');
        }

        $process = proc_open(
            [PHP_BINARY, base_path('Modules/Mall/Tests/Support/Scripts/mall_buy_race.php'), 'drive', (string) $iterations, $scenario],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            base_path(),
            array_merge(getenv(), ['APP_ENV' => 'testing'])
        );
        $this->assertIsResource($process);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        proc_close($process);

        $lines = array_values(array_filter(array_map('trim', explode("\n", $stdout))));
        $decoded = json_decode((string) end($lines), true);
        $this->assertIsArray($decoded, "the race driver printed no result:\n" . substr($stdout . $stderr, 0, 600));

        return $decoded;
    }

    private function succeeded(array $iteration): int
    {
        return count(array_filter($iteration['workers'], fn ($w) => (json_decode($w, true)['status'] ?? null) === 200));
    }

    public function test_two_parallel_purchases_over_an_unstarted_pack_are_both_in_it(): void
    {
        foreach ($this->race('unstarted') as $n => $it) {
            $won = $this->succeeded($it);

            $this->assertGreaterThanOrEqual(1, $won, "run {$n}: neither purchase went through: " . json_encode($it));
            $this->assertSame($won, $it['units_paid_for'], "run {$n}: coins taken for a different number of purchases than succeeded: " . json_encode($it));
            $this->assertSame(1 + $won, $it['num'], "run {$n}: paid for {$won} unit(s), the pack holds " . ($it['num'] - 1) . ': ' . json_encode($it));
            $this->assertSame(7 + 7 * $won, $it['days'], "run {$n}: paid for {$won} x 7 days, the pack holds " . ($it['days'] - 7) . ': ' . json_encode($it));
        }
    }

    public function test_two_parallel_purchases_over_a_running_pack_both_extend_it(): void
    {
        foreach ($this->race('running') as $n => $it) {
            $won = $this->succeeded($it);

            $this->assertGreaterThanOrEqual(1, $won, "run {$n}: " . json_encode($it));
            $this->assertSame($won, $it['units_paid_for'], "run {$n}: " . json_encode($it));
            $this->assertSame(1 + $won, $it['num'], "run {$n}: " . json_encode($it));
            $this->assertEqualsWithDelta(7 * $won, $it['expire_added_days'], 0.01, "run {$n}: paid for {$won} x 7 days, the end moved " . $it['expire_added_days'] . ': ' . json_encode($it));
        }
    }

    // Two DIFFERENT people gifting the same receiver: service() locks each sender's own users row, so the senders do not
    // wait for each other - only the lock on the receiver's pack row makes the second one add to what the first left.
    public function test_two_senders_gifting_the_same_unstarted_pack_are_both_in_it(): void
    {
        foreach ($this->race('gift_unstarted') as $n => $it) {
            $won = $this->succeeded($it);

            $this->assertGreaterThanOrEqual(1, $won, "run {$n}: " . json_encode($it));
            $this->assertSame($won, $it['units_paid_for'], "run {$n}: " . json_encode($it));
            $this->assertSame(1 + $won, $it['num'], "run {$n}: paid for {$won} gift(s), the pack holds " . ($it['num'] - 1) . ': ' . json_encode($it));
            $this->assertSame(7 + 7 * $won, $it['days'], "run {$n}: " . json_encode($it));
        }
    }

    public function test_two_senders_gifting_the_same_running_pack_both_extend_it(): void
    {
        foreach ($this->race('gift_running') as $n => $it) {
            $won = $this->succeeded($it);

            $this->assertGreaterThanOrEqual(1, $won, "run {$n}: " . json_encode($it));
            $this->assertSame($won, $it['units_paid_for'], "run {$n}: " . json_encode($it));
            $this->assertSame(1 + $won, $it['num'], "run {$n}: " . json_encode($it));
            $this->assertEqualsWithDelta(7 * $won, $it['expire_added_days'], 0.01, "run {$n}: " . json_encode($it));
        }
    }
}
