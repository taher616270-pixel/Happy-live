<?php

namespace Modules\AgencyApp\Tests\Feature\Withdrawal;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Modules\AgencyApp\Support\Withdrawal\HostWithdrawerKind;
use Modules\Withdrawal\Entities\WithdrawalMethod;
use Modules\Withdrawal\Entities\WithdrawalRequest;
use Modules\Withdrawal\Services\WithdrawalRefused;
use Modules\Withdrawal\Services\WithdrawalService;
use Modules\Withdrawal\Support\WithdrawerKinds;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Owner 11-10: the host withdraws his dollars through the general withdrawal (a plain user withdraws nothing). The host is a kind of
 * withdrawer the agencies register: his pot is his dollar wallet, a request holds the dollars (pending_amount), a refusal gives them
 * back, an approval takes them for good, a frozen host may not move them, and more than he has is refused with nothing held.
 */
final class HostWithdrawerKindTest extends RegressionTestCase
{
    private User $host;

    private WithdrawalMethod $method;

    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (! class_exists(WithdrawerKinds::class) || ! Schema::hasTable('f_withdrawal__methods') || ! Schema::hasTable('users_wallets')) {
            $this->markTestSkipped('needs the withdrawal add-on installed (its tables): feature:install withdrawal');
        }
        DB::table('app_features')->updateOrInsert(['slug' => 'withdrawal'], ['name' => 'Withdrawal', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        WithdrawerKinds::flush();
        WithdrawerKinds::register(new HostWithdrawerKind(), 'agencies');

        // a host is a member of an agency now (type_user 1, agency_id > 0)
        $this->host = $this->person(['is_host' => 1]);
        $this->inAgency($this->host);
        $this->fund($this->host, '100.00');
        $this->method = WithdrawalMethod::create(['name' => 'Bank', 'name_en' => 'Bank transfer', 'fee_percent' => 0, 'min_amount' => 1, 'is_active' => true]);
        $settings = app(SettingsService::class);
        $settings->set(WithdrawalService::WINDOW_FROM, 1);
        $settings->set(WithdrawalService::WINDOW_TO, 31);
        Cache::forget('all_settings');
    }

    protected function tearDown(): void
    {
        if (Schema::hasTable('f_withdrawal__requests')) {
            DB::table('f_withdrawal__requests')->whereIn('requester_id', $this->users)->delete();
        }
        if (isset($this->method)) {
            DB::table('f_withdrawal__methods')->where('id', $this->method->id)->delete();
        }
        DB::table('users_wallets')->whereIn('user_id', $this->users)->delete();
        DB::table('users_joined_agencies')->whereIn('user_id', $this->users)->delete();
        DB::table('agencies')->whereIn('app_owner_id', $this->users)->delete();
        DB::table('users')->whereIn('id', $this->users)->delete();
        WithdrawerKinds::flush();
        Cache::forget('all_settings');
        parent::tearDown();
    }

    private function person(array $extra = []): User
    {
        $user = User::create(array_merge(['name' => 'wd-host-' . uniqid(), 'uid' => 'WDH' . random_int(1000000, 9999999), 'email' => uniqid('wdh') . '@example.test'], $extra));
        $this->users[] = $user->id;

        return $user;
    }

    /** a member of an agency now: type_user 1 (UserHostType::HOST), agency_id set, is_host follows */
    private function inAgency(User $user, int $agencyId = 987654): void
    {
        DB::table('users')->where('id', $user->id)->update(['agency_id' => $agencyId, 'is_host' => 1, 'type_user' => 1]);
    }

    /** a member who left: his join log row (as a member) stays, his agency_id is 0 */
    private function leftAgency(User $user, int $agencyId = 987654): void
    {
        DB::table('users')->where('id', $user->id)->update(['agency_id' => 0, 'is_host' => 0, 'type_user' => 0]);
        DB::table('users_joined_agencies')->insert(['agency_id' => $agencyId, 'user_id' => $user->id, 'type' => UsersJoinedAgency::JOINED_AS_MEMBER, 'join_date' => now()->subDays(10), 'leave_date' => now()->subDay(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function fund(User $user, string $balance): void
    {
        DB::table('users_wallets')->updateOrInsert(['user_id' => $user->id], ['balance' => $balance, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function wallet(?User $user = null): object
    {
        return DB::table('users_wallets')->where('user_id', ($user ?? $this->host)->id)->first();
    }

    private function ask(string $amount, ?User $user = null): WithdrawalRequest
    {
        $service = app(WithdrawalService::class);
        $user ??= $this->host;
        $quote = $service->quote($user, HostWithdrawerKind::KEY, $this->method->id, $amount)['quote_id'];

        return $service->request($user, HostWithdrawerKind::KEY, $this->method->id, $amount, [], $quote);
    }

    public function test_the_kind_is_dollars_with_two_decimals_and_a_rate_of_one(): void
    {
        $kind = WithdrawerKinds::require('host');

        $this->assertSame('usd', $kind->currency());
        $this->assertSame(2, $kind->decimals());
        $this->assertSame('1', $kind->defaultRate(), 'dollars are dollars: no rate for the admin to set');
    }

    /**
     * Owner 11-14 (the dollars are in the agency page, for the host only; a host, a host agency's owner, a charge agency's owner and a BD
     * are separate roles): a user in an agency NOW has a pot, whatever his type_user (an owner in his own agency, a host who owns a charge
     * agency, type_user 0 with an agency). A host who left (with dollars or not), a balance alone, is_host or type_user 1 with no agency, a
     * deleted user: none.
     */
    public function test_a_host_in_an_agency_now_has_a_pot_and_nobody_else(): void
    {
        $kind = WithdrawerKinds::require('host');
        $pot = [];

        $pot['a host in an agency'] = [$this->host, true];

        $left = $this->person();
        $this->leftAgency($left);
        $this->fund($left, '12.50');
        $pot['a host who left, holding dollars'] = [$left, false];

        $owner = $this->person();
        $agency = (int) DB::table('agencies')->insertGetId(['name' => 'wd-own-' . uniqid(), 'app_owner_id' => $owner->id, 'type' => 1, 'is_frozen' => 0, 'coins' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $agency, 'is_host' => 1, 'type_user' => 2]);
        $this->fund($owner, '9.00');
        $pot['an agency owner who is a host in his own agency (type_user 2)'] = [$owner, true];

        $pot['a plain user with no wallet'] = [$this->person(), false];
        $rich = $this->person();
        $this->fund($rich, '12.50');
        $pot['dollars alone, never in an agency'] = [$rich, false];
        $typed = $this->person();
        DB::table('users')->where('id', $typed->id)->update(['type_user' => 1, 'is_host' => 1, 'agency_id' => 0]);
        $this->fund($typed, '5.00');
        $pot['type_user 1 with no agency'] = [$typed, false];
        $member = $this->person();
        DB::table('users')->where('id', $member->id)->update(['type_user' => 0, 'agency_id' => 987654]);
        $pot['in an agency with type_user 0'] = [$member, true];
        foreach ([3 => 'Charging Agent', 4 => 'Host Agent & Charging Agent', 5 => 'Admin'] as $type => $label) {
            $other = $this->person();
            DB::table('users')->where('id', $other->id)->update(['type_user' => $type, 'is_host' => 1, 'agency_id' => 987654]);
            $pot["in an agency with type_user {$type} ({$label})"] = [$other, true];
        }
        $charger = $this->person();
        DB::table('users')->where('id', $charger->id)->update(['type_user' => 3, 'is_host' => 0, 'agency_id' => 0]);
        $this->fund($charger, '4.00');
        $pot['a charge agency owner in no agency (type_user 3)'] = [$charger, false];

        foreach ($pot as $name => [$user, $has]) {
            $this->assertSame($has ? $user->id : null, $kind->requesterSourceId($user), $name);
        }

        $gone = $this->person();
        $this->inAgency($gone);
        DB::table('users')->where('id', $gone->id)->update(['deleted_at' => now()]);
        $this->assertNull($kind->requesterSourceId($gone), 'a deleted user');
    }

    /** a host who left has no kind; he joins another agency and it is back */
    public function test_a_host_who_left_gets_the_kind_back_when_he_joins_another_agency(): void
    {
        $kind = WithdrawerKinds::require('host');
        $this->leftAgency($this->host);
        $this->assertNull($kind->requesterSourceId($this->host), 'left: no kind, his 100 dollars stay in his wallet');
        $this->assertSame('100.00', number_format((float) $this->wallet()->balance, 2, '.', ''));

        $this->inAgency($this->host, 987655);
        $this->assertSame($this->host->id, $kind->requesterSourceId($this->host), 'joined another agency: the kind is back');
        $this->assertSame('100.00', $kind->available($this->host->id), 'with his dollars');
    }

    /** the kind reads the user again: a join after the token's model was loaded counts */
    public function test_the_kind_reads_the_membership_as_it_is_now_not_as_the_token_model_holds_it(): void
    {
        $user = $this->person();
        $loaded = User::query()->findOrFail($user->id);
        $this->inAgency($user);

        $this->assertSame($user->id, WithdrawerKinds::require('host')->requesterSourceId($loaded));
    }

    public function test_a_request_holds_the_dollars_and_what_can_be_asked_for_is_the_rest(): void
    {
        $this->ask('30.00');

        $this->assertSame('70.00', WithdrawerKinds::require('host')->available($this->host->id));
        $this->assertSame(['100.00', '30.00'], [number_format((float) $this->wallet()->balance, 2, '.', ''), number_format((float) $this->wallet()->pending_amount, 2, '.', '')], 'the request holds, it takes nothing yet');
    }

    public function test_more_than_the_host_has_is_refused_and_holds_nothing(): void
    {
        $this->ask('60.00');
        try {
            $this->ask('50.00');
            $this->fail('the second request exceeds what is available');
        } catch (WithdrawalRefused $e) {
            $this->assertSame('insufficient', $e->reason);
        }

        $this->assertSame('60.00', number_format((float) $this->wallet()->pending_amount, 2, '.', ''));
        $this->assertSame(1, DB::table('f_withdrawal__requests')->where('requester_id', $this->host->id)->count(), 'the refused request left no row');
    }

    public function test_a_refusal_gives_the_hold_back_and_an_approval_takes_it_for_good(): void
    {
        $refused = $this->ask('10.00');
        $approved = $this->ask('20.00');
        $service = app(WithdrawalService::class);

        $service->decide($refused->id, false, null, 'no');
        $this->assertSame('80.00', WithdrawerKinds::require('host')->available($this->host->id), 'refused: the hold is back');
        $this->assertSame('20.00', number_format((float) $this->wallet()->pending_amount, 2, '.', ''));

        $service->decide($approved->id, true, null);
        $this->assertSame('80.00', WithdrawerKinds::require('host')->available($this->host->id), 'approved: the dollars left for good');
        $this->assertSame('0.00', number_format((float) $this->wallet()->pending_amount, 2, '.', ''));
        $this->assertSame('20.00', number_format((float) $this->wallet()->cut_amount, 2, '.', ''));
    }

    public function test_a_frozen_host_does_not_move_his_dollars(): void
    {
        DB::table('users')->where('id', $this->host->id)->update(['earnings_transfer_enabled' => 1]);

        try {
            $this->ask('10.00');
            $this->fail('a frozen host must be refused');
        } catch (WithdrawalRefused $e) {
            $this->assertSame('not_allowed', $e->reason);
        }
        $this->assertSame('0.00', number_format((float) $this->wallet()->pending_amount, 2, '.', ''));
        $this->assertSame(0, DB::table('f_withdrawal__requests')->where('requester_id', $this->host->id)->count());
    }
}
