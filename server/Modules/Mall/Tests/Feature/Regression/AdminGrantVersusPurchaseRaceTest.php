<?php

namespace Modules\Mall\Tests\Feature\Regression;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * An admin gift and a purchase of the same item by the same user at the same instant (two real PHP processes against
 * committed rows, Modules/Mall/Tests/Support/Scripts/admin_grant_vs_buy_race.php). Each used to read the pack and write absolute numbers
 * built from that read, so the later writer erased the earlier one. Every grant that answered must be in the pack exactly once.
 */
class AdminGrantVersusPurchaseRaceTest extends TestCase
{
    use ProvisionsAdminRbac;

    private function race(string $scenario, string $tool, int $iterations = 3): array
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('A real race needs MySQL row locks.');
        }

        // No transaction here, so the row is committed and the driver process sees it.
        $this->adminRoleId('administrator');

        $process = proc_open(
            [PHP_BINARY, base_path('Modules/Mall/Tests/Support/Scripts/admin_grant_vs_buy_race.php'), 'drive', (string) $iterations, $scenario, $tool],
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

    /** @return array<string, array{0: string}> */
    public static function tools(): array
    {
        return ['WareDedicateAction' => ['ware'], 'DedicateAction (row action)' => ['row']];
    }

    /** @dataProvider tools */
    public function test_a_gift_and_a_purchase_over_an_unstarted_pack_are_both_in_it(string $tool): void
    {
        foreach ($this->race('unstarted', $tool) as $n => $it) {
            $gave = count(array_filter($it['answers'], fn ($a) => (json_decode($a, true)['type'] ?? null) === 'success'));
            $bought = $it['units_bought'];

            $this->assertSame(1, $it['packs'], "run {$n}: " . json_encode($it));
            $this->assertSame(1, $gave, "run {$n}: the gift was refused: " . json_encode($it));
            $this->assertSame(1 + 1 + $bought, $it['num'], "run {$n}: held 1 + gift 1 + {$bought} bought: " . json_encode($it));
            $this->assertSame(7 + 5 + 7 * $bought, $it['days'], "run {$n}: 7 held + 5 gifted + 7 x {$bought} bought: " . json_encode($it));
        }
    }

    /** @dataProvider tools */
    public function test_a_gift_and_a_purchase_over_a_running_pack_both_extend_it(string $tool): void
    {
        foreach ($this->race('running', $tool) as $n => $it) {
            $gave = count(array_filter($it['answers'], fn ($a) => (json_decode($a, true)['type'] ?? null) === 'success'));
            $bought = $it['units_bought'];

            $this->assertSame(1, $it['packs'], "run {$n}: " . json_encode($it));
            $this->assertSame(1, $gave, "run {$n}: the gift was refused: " . json_encode($it));
            $this->assertEqualsWithDelta(5 + 7 * $bought, $it['expire_added_days'], 0.01, "run {$n}: 5 gifted + 7 x {$bought} bought: " . json_encode($it));
            $this->assertSame(2 + $bought, $it['num'], "run {$n}: " . json_encode($it));
        }
    }
}
