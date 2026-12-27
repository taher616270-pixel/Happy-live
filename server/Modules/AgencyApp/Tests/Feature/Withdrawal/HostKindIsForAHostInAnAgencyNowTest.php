<?php

namespace Modules\AgencyApp\Tests\Feature\Withdrawal;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Tests\TestCase;

/**
 * Owner 11-14: the dollars are in the agency page, for the host only; the wallet is coins and user diamonds. Black box through the app's
 * GET withdrawal/kinds: `host` is offered to a user who is a host in an agency NOW (agency_id > 0), whatever else he is, and to nobody
 * else (owner 11-14: a host, a host agency's owner, a charge agency's owner and a BD are separate roles; type_user holds only one of them).
 * A host who left has none (with dollars or not) until he joins another agency; an owner who is a host in his own agency has `host` and
 * `host_agency`; a charge agency's owner who is no host, and a BD who is no host, have no `host`.
 * my-data no longer answers `shows_earnings` (the app stopped reading it).
 */
class HostKindIsForAHostInAnAgencyNowTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        DB::table('app_features')->updateOrInsert(['slug' => 'withdrawal'], ['name' => 'Withdrawal', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
    }

    /** a user as a live server holds him: the columns set by hand (the saving hook would derive is_host from agency_id anyway) */
    private function user(int $agencyId = 0, int $type = 0): User
    {
        $user = User::factory()->create(['is_logout' => 0]);
        DB::table('users')->where('id', $user->id)->update(['agency_id' => $agencyId, 'is_host' => $agencyId > 0 ? 1 : 0, 'type_user' => $type]);

        return $user->fresh();
    }

    private function host(int $agencyId = 987654): User
    {
        return $this->user($agencyId, 1);
    }

    private function leave(User $user, int $agencyId = 987654): void
    {
        DB::table('users')->where('id', $user->id)->update(['agency_id' => 0, 'is_host' => 0, 'type_user' => 0]);
        UsersJoinedAgency::create(['agency_id' => $agencyId, 'user_id' => $user->id, 'type' => UsersJoinedAgency::JOINED_AS_MEMBER, 'join_date' => now()->subDays(10), 'leave_date' => now()]);
    }

    private function dollars(User $user, string $balance): void
    {
        DB::table('users_wallets')->updateOrInsert(['user_id' => $user->id], ['balance' => $balance, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function bd(User $user): void
    {
        DB::table('admin_users')->insert([
            'email' => 'kind-bd-' . uniqid(), 'password' => 'x', 'name' => 'kind bd', 'type' => 'bd', 'app_id' => $user->id,
            'earnings_transfer_enabled' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return list<string> the kinds' keys the app is offered */
    private function kinds(User $user): array
    {
        Sanctum::actingAs($user);
        $kinds = $this->getJson('api/withdrawal/kinds')->assertOk()->json('data.kinds');
        $this->assertIsArray($kinds);

        return array_column($kinds, 'key');
    }

    public function test_a_user_never_in_an_agency_with_nothing_is_offered_no_kind_and_my_data_has_no_earnings_flag(): void
    {
        $user = $this->user();

        $this->assertSame([], $this->kinds($user));
        $data = $this->getJson('api/my-data')->assertOk()->json('data');
        $this->assertIsArray($data);
        $this->assertArrayNotHasKey('shows_earnings', $data, 'the app no longer reads it');
        $this->assertArrayHasKey('user_jobs', $data, 'the agencies still answer their other my-data field');
    }

    public function test_a_host_in_an_agency_is_offered_the_host_kind(): void
    {
        $this->assertSame(['host'], $this->kinds($this->host()));
    }

    public function test_a_host_who_left_with_dollars_is_offered_no_host_kind_until_he_joins_another_agency(): void
    {
        $user = $this->host();
        $this->dollars($user, '20.00');
        $this->leave($user);
        $this->assertNotContains('host', $this->kinds($user->fresh()), 'left with 20 dollars: no host kind');

        DB::table('users')->where('id', $user->id)->update(['agency_id' => 987655, 'is_host' => 1, 'type_user' => 1]);
        $this->assertContains('host', $this->kinds($user->fresh()), 'joined another agency: back');
    }

    public function test_dollars_alone_are_no_host(): void
    {
        $user = $this->user();
        $this->dollars($user, '12.50');

        $this->assertNotContains('host', $this->kinds($user));
    }

    /** an agency row: a host agency (type 1) or a charge agency (type 2) */
    private function agency(int $ownerId, int $type): int
    {
        Schema::disableForeignKeyConstraints();
        $id = (int) DB::table('agencies')->insertGetId([
            'name' => 'kind-' . uniqid(), 'app_owner_id' => $ownerId, 'type' => $type, 'is_frozen' => 0, 'coins' => 0, 'country_id' => 0,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();

        return $id;
    }

    /** the owner of a host agency who is a host in it (as the agency's form leaves him: type_user 2, in his own agency) */
    public function test_an_agency_owner_who_is_a_host_in_his_own_agency_is_offered_the_host_kind_and_his_agency_kind(): void
    {
        $owner = $this->user();
        $agency = $this->agency($owner->id, 1);
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $agency, 'is_host' => 1, 'type_user' => 2]);
        $this->dollars($owner, '9.00');

        $kinds = $this->kinds($owner->fresh());

        $this->assertContains('host', $kinds, 'a host in his own agency: his host dollars');
        $this->assertContains('host_agency', $kinds, 'his agency\'s kind stays (its own page)');
    }

    /** a host who also owns a charge agency is a host: type_user says only one of the two (3, "Charging Agent", here) */
    public function test_a_host_who_owns_a_charge_agency_is_offered_the_host_kind(): void
    {
        foreach ([3, 4] as $type) {
            $user = $this->user(987654, $type);
            $this->agency($user->id, 2);

            $this->assertContains('host', $this->kinds($user->fresh()), "type_user {$type} in an agency");
        }
    }

    /** the owner of a charge agency who is in no agency is no host */
    public function test_a_charge_agency_owner_who_is_no_host_is_not_offered_the_host_kind(): void
    {
        $user = $this->user(0, 3);
        $this->agency($user->id, 2);
        $this->dollars($user, '5.00');

        $this->assertNotContains('host', $this->kinds($user->fresh()));
    }

    public function test_a_bd_is_offered_his_own_kind_never_the_host_kind(): void
    {
        $user = $this->user();
        $this->bd($user);
        $this->dollars($user, '7.00');

        $kinds = $this->kinds($user);

        $this->assertNotContains('host', $kinds);
        $this->assertContains('bd', $kinds, 'the BD\'s kind stays (his own page)');
    }

    public function test_a_bd_who_is_also_a_host_in_an_agency_is_offered_both(): void
    {
        $user = $this->host();
        $this->bd($user);

        $kinds = $this->kinds($user);

        $this->assertContains('host', $kinds);
        $this->assertContains('bd', $kinds);
    }
}
