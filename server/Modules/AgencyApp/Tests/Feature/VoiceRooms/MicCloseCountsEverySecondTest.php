<?php

namespace Modules\AgencyApp\Tests\Feature\VoiceRooms;

use Modules\AgencyApp\Entities\RealtimeProject;
use Illuminate\Support\Facades\DB;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * HostingHours::closeTodayTimer adds the closed session's seconds to the month's audio usage of the engine (realtime_projects.used). It did
 * that with `$project->used += $second; $project->save()`: two hosts leaving the mic in the same moment read the same total and the second
 * save wrote it back without the first one's seconds. Two REAL processes, committed rows.
 */
class MicCloseCountsEverySecondTest extends TestCase
{
    private const WORKER = 'Modules/AgencyApp/Tests/Support/close_timer_worker.php';

    private array $users = [];

    protected function tearDown(): void
    {
        DB::table('live_times')->whereIn('uid', $this->users)->delete();
        DB::table('users')->whereIn('id', $this->users)->delete();
        parent::tearDown();
    }

    private function host(): int
    {
        $id = DB::table('users')->insertGetId(['name' => 'qa-mic ' . uniqid(), 'email' => uniqid() . '@example.test', 'password' => 'x']);
        DB::table('live_times')->insert(['uid' => $id, 'user_id' => $id, 'start_time' => time() - 3600, 'end_time' => null, 'hours' => 0, 'days' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->users[] = $id;

        return $id;
    }

    private function used(): int
    {
        $project = RealtimeProject::where('type', 'audio')->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->first()
            ?? RealtimeProject::create(['type' => 'audio']);

        return (int) $project->fresh()->used;
    }

    public function test_one_close_adds_its_seconds(): void
    {
        $a = $this->host();
        $before = $this->used();

        app(\Modules\VoiceRooms\Contracts\HostingHours::class)->closeTodayTimer($a);

        $this->assertEqualsWithDelta(3600, $this->used() - $before, 5);
    }

    public function test_two_hosts_closing_at_once_both_count(): void
    {
        $rounds = 6;
        $lost = 0;
        for ($i = 0; $i < $rounds; $i++) {
            $a = $this->host();
            $b = $this->host();
            $before = $this->used();

            $r = TwoProcessRace::run(base_path(self::WORKER), [$a], [$b], rounds: 1, options: ['ready' => true])[0];
            foreach (['a', 'b'] as $side) {
                $this->assertFalse($r[$side]['timed_out'], $r[$side]['stderr']);
                $this->assertStringStartsWith('ok', trim($r[$side]['out']), "worker {$side}: " . $r[$side]['out']);
            }

            if (($this->used() - $before) < 7100) {
                $lost++;
            }
        }

        $this->assertSame(0, $lost, "a closed session was lost from the audio usage in {$lost} of {$rounds} rounds");
    }
}
