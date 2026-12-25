<?php

namespace Modules\VoiceRooms\Tests\Feature\SpecialMessage;

use App\Models\Config;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * Two REAL processes send a special message at the same instant with a balance that pays for one: one is sent and charged, the other is refused,
 * and the balance never goes below zero. The same message under the same key, twice at the same instant, is one charge and one broadcast. Committed rows (no transaction wrapper); needs the suite to be the only run on its database.
 */
class SpecialMessageRaceTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;

    private const WORKER = 'Modules/VoiceRooms/Tests/Support/special_message_race_worker.php';

    /** @var list<int> */
    private array $users = [];
    /** @var list<int> */
    private array $rooms = [];

    protected function setUp(): void
    {
        parent::setUp();
        Config::updateOrCreate(['name' => 'special_message_coin'], ['value' => '50']);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        DB::table('user_coin_logs')->whereIn('user_id', $this->users)->delete();
        DB::table('rooms')->whereIn('id', $this->rooms)->delete();
        DB::table('users')->whereIn('id', $this->users)->delete();
        Config::where('name', 'special_message_coin')->delete();
        Cache::flush();
        parent::tearDown();
    }

    private function user(array $a = []): User
    {
        $u = User::factory()->create($a);
        $this->users[] = (int) $u->id;

        return $u;
    }

    public function test_two_sends_with_a_balance_for_one_charge_once(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $sender = $this->user(['coin_balance' => 50]);
            $room = $this->rooms[] = $this->roomOwnedBy($this->user());

            $round = TwoProcessRace::run(base_path(self::WORKER), [$sender->id, $room], [$sender->id, $room], 1, ['timeout' => 300, 'ready' => true])[0];

            $outs = [trim((string) $round['a']['out']), trim((string) $round['b']['out'])];
            sort($outs);
            $this->assertSame(['refused', 'sent'], $outs, "round {$i}: " . json_encode($round));
            $this->assertSame(0, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'), "round {$i}");
            $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $sender->id)->count(), "round {$i}");
        }
    }

    public function test_the_same_key_twice_at_the_same_instant_is_one_charge_and_one_broadcast(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $sender = $this->user(['coin_balance' => 500]);
            $room = $this->rooms[] = $this->roomOwnedBy($this->user());
            $args = [$sender->id, $room, "sm-race-{$i}"];

            $round = TwoProcessRace::run(base_path(self::WORKER), $args, $args, 1, ['timeout' => 300, 'ready' => true])[0];

            $outs = [trim((string) $round['a']['out']), trim((string) $round['b']['out'])];
            sort($outs);
            $this->assertSame(['sent 0', 'sent 1'], $outs, "round {$i}: both are told it was sent, one flies: " . json_encode($round));
            $this->assertSame(450, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'), "round {$i}");
            $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $sender->id)->count(), "round {$i}");
        }
    }
}
