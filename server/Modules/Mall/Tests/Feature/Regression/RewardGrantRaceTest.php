<?php

namespace Modules\Mall\Tests\Feature\Regression;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #465: two reward grants of the same product to the same user at the same instant (a real race: two PHP processes
 * against committed rows, Modules/Mall/Tests/Support/Scripts/reward_grant_race.php). With no pack yet each used to create its own
 * row; with one, each would write absolute numbers over the other's. Both must end up in ONE pack, exactly once.
 * (The purchase half of the card's "reward and purchase" race is not here: it needs the whole store flow.)
 */
class RewardGrantRaceTest extends TestCase
{
    private function race(string $scenario, int $iterations = 3, int $workers = 2): array
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('A real race needs MySQL row locks.');
        }

        $process = proc_open(
            [PHP_BINARY, base_path('Modules/Mall/Tests/Support/Scripts/reward_grant_race.php'), 'drive', (string) $iterations, $scenario, (string) $workers],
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

    private function granted(array $iteration): int
    {
        return count(array_filter($iteration['workers'], fn ($w) => (json_decode($w, true)['granted'] ?? false) === true));
    }

    /**
     * Mariam, #465: locking the search (user_id, target_id) when the user has no pack takes a gap lock, and different
     * users without packs - next to users who have one - deadlocked on their inserts (1213); the catch swallowed it and
     * the reward was lost. Every one of N different users must get the reward.
     */
    public function test_many_different_users_without_packs_all_get_their_reward(): void
    {
        foreach ($this->race('gap', 4, 4) as $n => $it) {
            $this->assertSame($it['workers'], $it['landed'], "run {$n}: rewards were lost: " . json_encode($it));
            $this->assertSame($it['workers'], count(array_filter($it['answers'], fn ($w) => (json_decode($w, true)['granted'] ?? false) === true)), "run {$n}: " . json_encode($it));
        }
    }

    public function test_two_first_grants_at_once_are_one_pack_holding_both(): void
    {
        foreach ($this->race('first') as $n => $it) {
            $this->assertSame(2, $this->granted($it), "run {$n}: " . json_encode($it));
            $this->assertSame(1, $it['packs'], "run {$n}: two rewards, two packs: " . json_encode($it));
            $this->assertSame(60, $it['days'], "run {$n}: " . json_encode($it));
            $this->assertSame(2, $it['num'], "run {$n}: " . json_encode($it));
        }
    }

    public function test_two_grants_onto_a_held_pack_at_once_both_add_to_it(): void
    {
        foreach ($this->race('held') as $n => $it) {
            $this->assertSame(2, $this->granted($it), "run {$n}: " . json_encode($it));
            $this->assertSame(1, $it['packs'], "run {$n}: " . json_encode($it));
            $this->assertSame(90, $it['days'], "run {$n}: 30 held + 30 + 30, a lost update leaves 60: " . json_encode($it));
            $this->assertSame(3, $it['num'], "run {$n}: " . json_encode($it));
        }
    }
}
