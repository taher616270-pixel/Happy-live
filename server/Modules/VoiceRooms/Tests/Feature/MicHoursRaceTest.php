<?php

namespace Modules\VoiceRooms\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * Two REAL processes at the same instant, committed rows (no transaction wrapper): two closers of one session must credit it once, and two
 * publishes of the same user must open one timer. Needs the suite to be the only run on its database.
 */
class MicHoursRaceTest extends TestCase
{
    private const WORKER = 'Modules/VoiceRooms/Tests/Support/mic_race_worker.php';

    /** @var list<int> */
    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs real row locks (MySQL/MariaDB).');
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->users as $id) {
            DB::table('live_times')->where('uid', $id)->delete();
            DB::table('users')->where('id', $id)->delete();
        }
        parent::tearDown();
    }

    private function user(): int
    {
        $id = (int) User::factory()->create()->id;
        $this->users[] = $id;

        return $id;
    }

    private function why(array $round): string
    {
        return json_encode([
            'out' => [$round['a']['out'], $round['b']['out']],
            'timed_out' => [$round['a']['timed_out'] ?? null, $round['b']['timed_out'] ?? null],
            'stderr' => [substr((string) ($round['a']['stderr'] ?? ''), 0, 300), substr((string) ($round['b']['stderr'] ?? ''), 0, 300)],
        ]);
    }

    public function test_two_closers_of_one_session_credit_it_once(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $uid = $this->user();
            $start = time() - 7200;
            DB::table('live_times')->insert(['uid' => $uid, 'start_time' => $start, 'end_time' => null, 'hours' => null, 'created_at' => date('Y-m-d H:i:s', $start), 'updated_at' => date('Y-m-d H:i:s', $start)]);

            $round = TwoProcessRace::run(base_path(self::WORKER), ['close', $uid], ['close', $uid], 1, ['timeout' => 300, 'ready' => true])[0];

            $this->assertStringContainsString('ok', $round['a']['out'], $this->why($round));
            $this->assertStringContainsString('ok', $round['b']['out'], $this->why($round));
            $total = (float) DB::table('live_times')->where('uid', $uid)->sum('hours');
            $this->assertGreaterThanOrEqual(2.0, $total, "round {$i}: " . $this->why($round));
            $this->assertLessThan(2.02, $total, "round {$i}: a 2 hour session was credited {$total} hours");
            $this->assertSame(0, DB::table('live_times')->where('uid', $uid)->whereNull('end_time')->count());
        }
    }

    public function test_two_publishes_of_one_user_open_one_timer(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $uid = $this->user();

            $round = TwoProcessRace::run(base_path(self::WORKER), ['publish', $uid], ['publish', $uid], 1, ['timeout' => 300, 'ready' => true])[0];

            $this->assertStringContainsString('ok', $round['a']['out'], $this->why($round));
            $this->assertStringContainsString('ok', $round['b']['out'], $this->why($round));
            $this->assertSame(1, DB::table('live_times')->where('uid', $uid)->whereNull('end_time')->count(), "round {$i}: " . $this->why($round));
        }
    }
}
