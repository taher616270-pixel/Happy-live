<?php

namespace Modules\Mall\Tests\Feature\Regression;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Two senders, each with one unopened pack of the same product, hand it to the same receiver at the same instant (a real race: two PHP
 * processes against committed rows, Modules/Mall/Tests/Support/Scripts/send_pack_race.php). One lands, the other is refused as
 * "he has it already" (405) and the receiver keeps one row. The receiver's users row is locked with the senders' rows, in id order: without
 * it the two transactions meet on the receiver's packs and one of them dies in a deadlock (500) instead of being refused.
 */
class SendPackRaceTest extends TestCase
{
    public function test_two_senders_to_one_receiver_one_lands_and_the_other_is_refused_cleanly(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('A real race needs MySQL row locks.');
        }

        $process = proc_open(
            [PHP_BINARY, base_path('Modules/Mall/Tests/Support/Scripts/send_pack_race.php'), 'drive', '4'],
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
        $runs = json_decode((string) end($lines), true);
        $this->assertIsArray($runs, "the race driver printed no result:\n" . substr($stdout . $stderr, 0, 600));
        $this->assertCount(4, $runs);

        foreach ($runs as $n => $run) {
            $statuses = array_map(fn ($w) => json_decode($w, true)['status'] ?? $w, $run['workers']);
            sort($statuses);
            $this->assertSame([200, 405], $statuses, "run {$n}: one lands, the other is refused (not a 500 or a deadlock): " . json_encode($run));
            $this->assertSame(1, $run['receiver_rows'], "run {$n}: the receiver holds one row of the product: " . json_encode($run));
        }
    }
}
