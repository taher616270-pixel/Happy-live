<?php

namespace Modules\VoiceRooms\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Services\RoomEarningsToCoins;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Turning a room's earnings into coins:
 *  - the amount is a whole number of dollars. room_target_earnings.cut_amount is INT(11), so a fraction (0.49) minted coins at the full rate while
 *    the cut rounded to zero: 20 calls on a $1 salary gave 80 coins and cut nothing. The guard lives in the service (the controller repeats it).
 *  - the charge row names the room owner as a `user` sender. Written as `host_agency` its charger_id (a user id) was read as an agency number, so
 *    the agency whose number equalled the user's id saw the transfer in its own portal.
 *  - the eager list of a user's room carries only relations that exist on Room.
 */
class RoomEarningsToCoinsWholeDollarsTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['rooms', 'room_target_earnings', 'charges'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    /** @return array{0:User,1:int} */
    private function ownerWithSalary(int $usd): array
    {
        $owner = $this->makeUser(['coin_balance' => 0]);
        $roomId = DB::table('rooms')->insertGetId([
            'numid' => 'N' . bin2hex(random_bytes(8)), 'uid' => $owner->id, 'room_name' => 'WD-ROOM', 'type' => 'audio',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('room_target_earnings')->insert([
            'room_id' => $roomId, 'earning_usd' => $usd, 'cut_amount' => 0, 'month' => (int) date('m'), 'year' => (int) date('Y'),
            'is_paid' => 0, 'diamond' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$owner->fresh(), $roomId];
    }

    private function coins(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    private function cut(int $roomId): float
    {
        return (float) DB::table('room_target_earnings')->where('room_id', $roomId)->value('cut_amount');
    }

    public static function notWholePositiveDollars(): array
    {
        return [
            'fraction under one' => ['0.49'],
            'one and a half' => ['1.49'],
            'half' => ['0.5'],
            'zero' => ['0'],
            'negative' => ['-1'],
            'float half' => [0.5],
            'float fraction' => [1.49],
            'zero int' => [0],
            'negative int' => [-1],
            'text' => ['abc'],
            'exponent' => ['1e0'],
            'padded fraction' => ['1.0'],
            'null' => [null],
            'true' => [true],
            'array' => [[1]],
        ];
    }

    /** @dataProvider notWholePositiveDollars */
    public function test_service_refuses_an_amount_that_is_not_a_whole_positive_number(mixed $amount): void
    {
        [$owner, $roomId] = $this->ownerWithSalary(1);
        Auth::login($owner);

        $threw = false;
        try {
            app(RoomEarningsToCoins::class)->chargeCoinsFromOwner($amount, $owner->id, $owner->uid);
        } catch (\Throwable $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'a non-whole amount must be refused');
        $this->assertSame(0, $this->coins($owner->id), 'no coins minted');
        $this->assertSame(0.0, $this->cut($roomId), 'salary untouched');
        $this->assertSame(0, DB::table('charges')->where('user_id', $owner->id)->count(), 'no charge row');
    }

    public function test_the_repeated_fraction_exploit_mints_nothing(): void
    {
        [$owner, $roomId] = $this->ownerWithSalary(1);
        Auth::login($owner);
        $service = app(RoomEarningsToCoins::class);

        $ok = 0;
        for ($i = 0; $i < 20; $i++) {
            try {
                $service->chargeCoinsFromOwner('0.49', $owner->id, $owner->uid);
                $ok++;
            } catch (\Throwable $e) {
            }
        }

        $this->assertSame(0, $ok);
        $this->assertSame(0, $this->coins($owner->id));
    }

    public function test_a_whole_amount_still_cuts_and_credits_and_names_the_owner_as_a_user(): void
    {
        [$owner, $roomId] = $this->ownerWithSalary(3);
        Auth::login($owner);

        app(RoomEarningsToCoins::class)->chargeCoinsFromOwner('2', $owner->id, $owner->uid);

        $this->assertSame(2.0, $this->cut($roomId));
        $this->assertGreaterThan(0, $this->coins($owner->id));
        $row = DB::table('charges')->where('user_id', $owner->id)->first();
        $this->assertNotNull($row);
        $this->assertSame('user', $row->charger_type);
        $this->assertSame((int) $owner->id, (int) $row->charger_id);
    }

    public function test_an_agency_numbered_like_the_user_does_not_see_the_transfer(): void
    {
        [$owner, $roomId] = $this->ownerWithSalary(3);
        Auth::login($owner);
        app(RoomEarningsToCoins::class)->chargeCoinsFromOwner(1, $owner->id, $owner->uid);

        // what every host_agency reader asks for an agency whose number equals the user's id (Agency::senderCharges / charges)
        $asSender = DB::table('charges')->where('charger_type', 'host_agency')->where('charger_id', $owner->id)->count();
        $asReceiver = DB::table('charges')->where('user_type', 'host_agency')->where('user_id', $owner->id)->count();

        $this->assertSame(0, $asSender, 'the agency with the same number must not see the owner\'s transfer as its own');
        $this->assertSame(0, $asReceiver);
    }

    public function test_the_http_route_answers_422_for_a_fraction_and_moves_nothing(): void
    {
        [$owner, $roomId] = $this->ownerWithSalary(1);
        \App\Models\AppFeature::query()->updateOrCreate(['slug' => 'voice_rooms'], ['name' => 'voice_rooms', 'status' => 1]);
        \Illuminate\Support\Facades\Cache::flush();
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        Sanctum::actingAs($owner);

        foreach (['0.49', '1.49', '0.5', '0', '-1'] as $amount) {
            $response = $this->postJson('/api/rooms/charge_dollar_for_owner', ['amount' => $amount, 'id' => $owner->uid], ['Idempotency-Key' => 'wd-' . bin2hex(random_bytes(6))]);
            $this->assertSame(422, $response->getStatusCode(), "amount {$amount} must be refused with 422, got " . $response->getStatusCode() . ' ' . $response->getContent());
        }

        $this->assertSame(0, $this->coins($owner->id));
        $this->assertSame(0.0, $this->cut($roomId));
    }

    public function test_the_users_room_eager_list_names_only_relations_room_has(): void
    {
        $with = \App\Support\UserPayload::value(null, 'user_room_eager', null, []);

        $this->assertNotContains('room.background', $with);
        $user = $this->makeUser();
        // loading every named relation must not throw "Call to undefined relationship"
        $loaded = User::query()->with($with)->whereKey($user->id)->first();
        $this->assertNotNull($loaded);
    }
}
