<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Modules\PaymentGateways\Tests\Support\PricesByConversion;
use Modules\Wallet\Support\ConvertRates;

use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Services\ChargeRepoService;

/**
 * Owner rule 2026-11-05: the number shown on a card (users.uid, a worn special id) is for finding a person; once picked, every transfer goes
 * by users.id, which never changes and can never repeat. A wears the number that is B's id: sending to that number must reach B only,
 * and a value that is not a whole id is refused 422 with no balance moved.
 */
class ChargeNamesTheReceiverByIdOnlyTest extends AgencyRegressionTestCase
{
    use PricesByConversion;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['charges', 'user_settings', 'configs', 'personal_access_tokens', 'agency_wallets'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
        // the public-number add-on on: a typed number is matched against users.uid as well (this is the shape that made the old lookup pick A)
        if (! UserPayload::has('uid')) {
            UserPayload::register('uid', 'profile', fn ($user) => ($uid = $user?->getAttributes()['uid'] ?? null) !== null && $uid !== '' ? (string) $uid : null);
        }
        $this->assertTrue(UserPayload::has('uid'), 'the fixture needs the public-number add-on on');

        Http::fake();
        Queue::fake();
        Cache::put('host_agency', 1);
        Cache::forget('app_feature_status_agencies');
        $this->priceByConversion(ConvertRates::USER, 50);
        foreach (['stop_charge' => '0', 'withdraw_from_day' => '1', 'withdraw_to_day' => '31'] as $k => $v) {
            DB::table('settings')->updateOrInsert(['key' => $k], ['value' => $v, 'updated_at' => now(), 'created_at' => now()]);
            Cache::forget($k);
        }
    }

    private int $agencyId = 0;

    /** @return array{0: User, 1: User, 2: User} the sender (a shipping agency owner with 1000 coins), A (wears B's id as his number) and B */
    private function trio(): array
    {
        $sender = $this->makeUser(['coin_balance' => 1000, 'earnings_transfer_enabled' => 0, 'is_bd' => 0]);
        // the send spends the agency coins (owner 2026-11-21); the sender holds as many of his own, which must not move
        $this->agencyId = $this->insertAgency(['app_owner_id' => $sender->id, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 1000, 'country_id' => $this->sharedCountryId()]);
        $a = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0]);
        $b = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0]);
        DB::table('users')->where('id', $a->id)->update(['uid' => (string) $b->id]);
        $this->assertLessThan($b->id, $a->id, 'A is found first by a number lookup, the shape of the bug');

        return [$sender->fresh(), $a->fresh(), $b->fresh()];
    }

    private function coins(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    private function actingAsUser(User $user): self
    {
        $token = $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);

        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    public function test_the_service_sends_to_the_user_whose_id_it_is_not_the_one_wearing_it_as_a_number(): void
    {
        [$sender, $a, $b] = $this->trio();

        $this->actingAs($sender);
        app(ChargeRepoService::class)->sendMoney($sender, (string) $b->id, 300);

        $this->assertSame(300, $this->coins($b), 'B, whose id it is, gets the coins');
        $this->assertSame(0, $this->coins($a), 'A, who only wears the number, gets nothing');
        $this->assertSame(700, (int) DB::table('agencies')->where('id', $this->agencyId)->value('coins'), 'the agency pays');
        $this->assertSame(1000, $this->coins($sender), 'not his own coins');
    }

    public function test_the_endpoint_sends_by_to_user_id(): void
    {
        [$sender, $a, $b] = $this->trio();

        $this->actingAsUser($sender)->postJson('/api/agencies/charge_co_for_users', ['amount' => 300, 'to_user_id' => $b->id])->assertOk();

        $this->assertSame(300, $this->coins($b));
        $this->assertSame(0, $this->coins($a));
        $this->assertSame(700, (int) DB::table('agencies')->where('id', $this->agencyId)->value('coins'), 'the agency pays');
        $this->assertSame(1000, $this->coins($sender), 'not his own coins');
    }

    public function test_the_old_parameter_name_is_gone(): void
    {
        [$sender, $a, $b] = $this->trio();

        $this->actingAsUser($sender)->postJson('/api/agencies/charge_co_for_users', ['amount' => 300, 'user_id' => $b->id])->assertStatus(422);

        $this->assertSame([0, 0, 1000], [$this->coins($a), $this->coins($b), $this->coins($sender)]);
    }

    /** @return array<string, array{0: mixed}> */
    public static function notAnId(): array
    {
        return [
            'digits then text' => ['5000abc'],
            'text' => ['qa-no-such-uid'],
            'decimal' => ['5000.0'],
            'exponent' => ['1e3'],
            'signed' => ['-5'],
            'leading plus' => ['+5'],
            'leading zero' => ['05'],
            'space' => [' 5'],
            'zero' => ['0'],
            'empty' => [''],
            'array' => [[5]],
        ];
    }

    /** @dataProvider notAnId */
    public function test_send_money_refuses_a_value_that_is_not_a_whole_id(mixed $value): void
    {
        [$sender, $a, $b] = $this->trio();

        $this->actingAsUser($sender)->postJson('/api/agencies/charge_co_for_users', ['amount' => 300, 'to_user_id' => $value])->assertStatus(422);

        $this->assertSame([0, 0, 1000], [$this->coins($a), $this->coins($b), $this->coins($sender)]);
        $this->assertSame(0, DB::table('charges')->count());
    }

    /** @dataProvider notAnId */
    public function test_the_agency_to_user_transfer_refuses_a_value_that_is_not_a_whole_id(mixed $value): void
    {
        [$sender, $a, $b] = $this->trio();
        DB::table('agencies')->where('app_owner_id', $sender->id)->update(['coins' => 1000]);

        $this->actingAsUser($sender)->postJson('/api/agencies/charge-agency', ['type' => 'user', 'id' => $value, 'amount' => 300])->assertStatus(422);

        $this->assertSame([0, 0], [$this->coins($a), $this->coins($b)]);
        $this->assertSame(1000, (int) DB::table('agencies')->where('app_owner_id', $sender->id)->value('coins'));
    }

    public function test_the_agency_to_user_transfer_reaches_the_id_not_the_number(): void
    {
        [$sender, $a, $b] = $this->trio();
        DB::table('agencies')->where('app_owner_id', $sender->id)->update(['coins' => 1000]);

        $this->actingAsUser($sender)->postJson('/api/agencies/charge-agency', ['type' => 'user', 'id' => $b->id, 'amount' => 300])->assertOk();

        $this->assertSame(300, $this->coins($b));
        $this->assertSame(0, $this->coins($a));
    }
}
