<?php

namespace Modules\AgencyApp\Tests\Feature\Withdrawal;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Support\Withdrawal\HostAgencyWithdrawerKind;
use Modules\Withdrawal\Entities\WithdrawalMethod;
use Modules\Withdrawal\Entities\WithdrawalRequest;
use Modules\Withdrawal\Services\WithdrawalRefused;
use Modules\Withdrawal\Services\WithdrawalService;
use Modules\Withdrawal\Support\WithdrawerKinds;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * Owner 11-10: the host agency withdraws its dollars through the general withdrawal. The agency is a kind of withdrawer the agencies
 * register: its pot is its own dollar wallet, a request holds the dollars, a refusal gives them back, an approval takes them for good,
 * a frozen agency may not move them, and a pot that is gone by the verdict is told to the admin rather than paid from nothing.
 */
final class HostAgencyWithdrawerKindTest extends AgencyRegressionTestCase
{
    private User $owner;

    private int $agency;

    private WithdrawalMethod $method;

    private array $users = [];

    private array $agencies = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (! class_exists(WithdrawerKinds::class) || ! Schema::hasTable('f_withdrawal__methods') || ! Schema::hasTable('agency_wallets')) {
            $this->markTestSkipped('needs the withdrawal add-on installed (its tables): feature:install withdrawal');
        }
        DB::table('app_features')->updateOrInsert(['slug' => 'withdrawal'], ['name' => 'Withdrawal', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        WithdrawerKinds::flush();
        WithdrawerKinds::register(new HostAgencyWithdrawerKind(), 'agencies');

        $this->owner = $this->person();
        $this->agency = $this->makeAgency($this->owner);
        $this->fund($this->agency, '100.00');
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
        DB::table('agency_wallets')->whereIn('agency_id', $this->agencies)->delete();
        DB::table('agencies')->whereIn('id', $this->agencies)->delete();
        DB::table('users')->whereIn('id', $this->users)->delete();
        WithdrawerKinds::flush();
        Cache::forget('all_settings');
        parent::tearDown();
    }

    private function person(): User
    {
        $user = User::create(['name' => 'wd-hag-' . uniqid(), 'uid' => 'WHA' . random_int(1000000, 9999999), 'email' => uniqid('wha') . '@example.test']);
        $this->users[] = $user->id;

        return $user;
    }

    private function makeAgency(User $owner, array $extra = []): int
    {
        $id = (int) DB::table('agencies')->insertGetId(array_merge([
            'name' => 'WHA ' . uniqid(), 'type' => 1, 'status' => 1, 'app_owner_id' => $owner->id, 'country_id' => $this->sharedCountryId(),
            'created_at' => now(), 'updated_at' => now(),
        ], $extra));
        $this->agencies[] = $id;

        return $id;
    }

    private function fund(int $agencyId, string $balance): void
    {
        DB::table('agency_wallets')->updateOrInsert(['agency_id' => $agencyId], ['balance' => $balance, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function wallet(): object
    {
        return DB::table('agency_wallets')->where('agency_id', $this->agency)->first();
    }

    private function ask(string $amount, ?User $user = null): WithdrawalRequest
    {
        $service = app(WithdrawalService::class);
        $user ??= $this->owner;
        $quote = $service->quote($user, HostAgencyWithdrawerKind::KEY, $this->method->id, $amount)['quote_id'];

        return $service->request($user, HostAgencyWithdrawerKind::KEY, $this->method->id, $amount, [], $quote);
    }

    public function test_the_kind_is_dollars_with_two_decimals_and_a_rate_of_one(): void
    {
        $kind = WithdrawerKinds::require('host_agency');

        $this->assertSame('usd', $kind->currency());
        $this->assertSame(2, $kind->decimals());
        $this->assertSame('1', $kind->defaultRate());
    }

    public function test_only_the_owner_of_a_live_host_agency_has_a_pot(): void
    {
        $kind = WithdrawerKinds::require('host_agency');
        $this->assertSame($this->agency, $kind->requesterSourceId($this->owner));

        $this->assertNull($kind->requesterSourceId($this->person()), 'a user who owns no agency');

        $shipping = $this->person();
        $this->makeAgency($shipping, ['type' => 2]);
        $this->assertNull($kind->requesterSourceId($shipping), 'a shipping agency is not a host agency');

        $gone = $this->person();
        $this->makeAgency($gone, ['deleted_at' => now()]);
        $this->assertNull($kind->requesterSourceId($gone), 'a deleted agency');
    }

    public function test_a_request_holds_the_dollars_and_what_can_be_asked_for_is_the_rest(): void
    {
        $this->ask('30.00');

        $this->assertSame('70.00', WithdrawerKinds::require('host_agency')->available($this->agency));
        $this->assertSame(['100.00', '30.00'], [number_format((float) $this->wallet()->balance, 2, '.', ''), number_format((float) $this->wallet()->pending_amount, 2, '.', '')]);
    }

    public function test_more_than_the_agency_has_is_refused_and_holds_nothing(): void
    {
        $this->ask('60.00');
        try {
            $this->ask('50.00');
            $this->fail('the second request exceeds what is available');
        } catch (WithdrawalRefused $e) {
            $this->assertSame('insufficient', $e->reason);
        }

        $this->assertSame('60.00', number_format((float) $this->wallet()->pending_amount, 2, '.', ''));
        $this->assertSame(1, DB::table('f_withdrawal__requests')->where('requester_id', $this->owner->id)->count());
    }

    public function test_a_refusal_gives_the_hold_back_and_an_approval_takes_it_for_good(): void
    {
        $refused = $this->ask('10.00');
        $approved = $this->ask('20.00');
        $service = app(WithdrawalService::class);

        $service->decide($refused->id, false, null, 'no');
        $this->assertSame('80.00', WithdrawerKinds::require('host_agency')->available($this->agency), 'refused: the hold is back');

        $service->decide($approved->id, true, null);
        $this->assertSame('80.00', WithdrawerKinds::require('host_agency')->available($this->agency), 'approved: the dollars left for good');
        $this->assertSame(['0.00', '20.00'], [number_format((float) $this->wallet()->pending_amount, 2, '.', ''), number_format((float) $this->wallet()->cut_amount, 2, '.', '')]);
    }

    public function test_a_frozen_agency_does_not_move_its_dollars(): void
    {
        DB::table('agencies')->where('id', $this->agency)->update(['status' => 0]);

        try {
            $this->ask('10.00');
            $this->fail('a frozen agency must be refused');
        } catch (WithdrawalRefused $e) {
            $this->assertSame('not_allowed', $e->reason);
        }
        $this->assertSame('0.00', number_format((float) $this->wallet()->pending_amount, 2, '.', ''));
    }

    public function test_a_pot_that_is_gone_by_the_verdict_is_told_to_the_admin_and_the_request_stays_pending(): void
    {
        $request = $this->ask('10.00');
        DB::table('agencies')->where('id', $this->agency)->update(['type' => 2]);

        try {
            app(WithdrawalService::class)->decide($request->id, true, null);
            $this->fail('an approval with the pot gone must be refused');
        } catch (WithdrawalRefused $e) {
            $this->assertSame('pot_gone', $e->reason);
        }
        $this->assertSame('pending', DB::table('f_withdrawal__requests')->where('id', $request->id)->value('status'));
    }
}
