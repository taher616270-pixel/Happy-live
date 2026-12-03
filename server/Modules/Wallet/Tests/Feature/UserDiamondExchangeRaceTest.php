<?php

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Support\UserDiamondRate;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * Two REAL processes at the same instant on one user's diamonds, committed rows (no transaction wrapper): the same key twice is one
 * conversion and one replay; two keys for the whole balance are one conversion and one refusal. Needs the suite to be the only run on its database.
 */
class UserDiamondExchangeRaceTest extends TestCase
{
    private const WORKER = 'Modules/Wallet/Tests/Support/user_diamond_race_worker.php';

    private array $users = [];
    private ?string $oldRate = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs real row locks (MySQL/MariaDB).');
        }
        $this->oldRate = DB::table('settings')->where('key', UserDiamondRate::KEY)->value('value');
        DB::table('settings')->where('key', UserDiamondRate::KEY)->delete();
        DB::table('settings')->insert(['key' => UserDiamondRate::KEY, 'value' => '2000', 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        foreach ($this->users as $id) {
            DB::table('f_wallet__diamond_logs')->where('user_id', $id)->delete();
            DB::table('user_coin_logs')->where('user_id', $id)->delete();
            DB::table('users')->where('id', $id)->delete();
        }
        DB::table('settings')->where('key', UserDiamondRate::KEY)->delete();
        if ($this->oldRate !== null) {
            DB::table('settings')->insert(['key' => UserDiamondRate::KEY, 'value' => $this->oldRate, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::flush();
        parent::tearDown();
    }

    private function user(int $diamonds): int
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'race', 'uid' => 'RC' . random_int(1000000, 9999999), 'coin_balance' => 0, 'exchange_diamonds' => $diamonds,
            'type_user' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->users[] = $id;
    }

    private function statuses(array $round): array
    {
        $out = array_map(fn (string $o): array => json_decode(trim($o), true) ?? ['status' => 'RAW', 'raw' => $o], [$round['a']['out'], $round['b']['out']]);
        $statuses = array_map(fn (array $r): string => $r['status'] . (($r['replayed'] ?? false) ? '+replay' : ''), $out);
        sort($statuses);

        return $statuses;
    }

    public function test_the_same_key_at_once_converts_once_and_the_other_side_replays(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $id = $this->user(100);
            $round = TwoProcessRace::run(base_path(self::WORKER), [$id, 100, 'same-key-' . $i], [$id, 100, 'same-key-' . $i], 1, ['ready' => true])[0];

            $this->assertSame(['ok', 'ok+replay'], $this->statuses($round), "round {$i}: " . json_encode([$round['a']['out'], $round['b']['out']]));
            $this->assertSame([0, 20], [(int) DB::table('users')->where('id', $id)->value('exchange_diamonds'), (int) DB::table('users')->where('id', $id)->value('coin_balance')]);
            $this->assertSame(1, DB::table('f_wallet__diamond_logs')->where('user_id', $id)->count());
            $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $id)->count());
        }
    }

    public function test_two_keys_for_the_whole_balance_at_once_convert_once_and_refuse_the_other(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $id = $this->user(100);
            $round = TwoProcessRace::run(base_path(self::WORKER), [$id, 100, 'key-a-' . $i], [$id, 100, 'key-b-' . $i], 1, ['ready' => true])[0];

            $this->assertSame(['insufficient', 'ok'], $this->statuses($round), "round {$i}: " . json_encode([$round['a']['out'], $round['b']['out']]));
            $this->assertSame([0, 20], [(int) DB::table('users')->where('id', $id)->value('exchange_diamonds'), (int) DB::table('users')->where('id', $id)->value('coin_balance')]);
            $this->assertSame(1, DB::table('f_wallet__diamond_logs')->where('user_id', $id)->count());
        }
    }
}
