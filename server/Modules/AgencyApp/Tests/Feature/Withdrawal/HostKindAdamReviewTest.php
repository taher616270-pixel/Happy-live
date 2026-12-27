<?php

namespace Modules\AgencyApp\Tests\Feature\Withdrawal;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\AgencyApp\Support\Withdrawal\HostWithdrawerKind;
use Modules\Withdrawal\Entities\WithdrawalMethod;
use Modules\Withdrawal\Entities\WithdrawalRequest;
use Modules\Withdrawal\Services\WithdrawalRefused;
use Modules\Withdrawal\Services\WithdrawalService;
use Modules\Withdrawal\Support\WithdrawerKinds;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Adam's review of the host's withdrawal kind (11-14), taken into the module: a former host over HTTP (no quote, no request, no methods, no
 * kind), a request still pending when its host left (decided once, either way), the host leaving between the add-on's seat and its hold
 * (refused, nothing held), every type_user in an agency (owner 11-14: the membership decides, not type_user), and my-data without
 * `shows_earnings`.
 */
final class HostKindAdamReviewTest extends RegressionTestCase
{
    private WithdrawalMethod $method;
    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('app_features')->updateOrInsert(['slug' => 'withdrawal'], ['name' => 'Withdrawal', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        WithdrawerKinds::flush();
        WithdrawerKinds::register(new HostWithdrawerKind(), 'agencies');
        if (! class_exists(WithdrawerKinds::class) || ! \Illuminate\Support\Facades\Schema::hasTable('f_withdrawal__methods') || ! \Illuminate\Support\Facades\Schema::hasTable('users_wallets')) {
            $this->markTestSkipped('needs the withdrawal add-on installed (its tables): feature:install withdrawal');
        }
        $this->method = WithdrawalMethod::create(['name' => 'Bank', 'name_en' => 'Bank transfer', 'fee_percent' => 0, 'min_amount' => 1, 'is_active' => true]);
        $s = app(SettingsService::class);
        $s->set(WithdrawalService::WINDOW_FROM, 1);
        $s->set(WithdrawalService::WINDOW_TO, 31);
        Cache::forget('all_settings');
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\GeneralBanMiddleware::class, \App\Http\Middleware\UpdateLastSeen::class]);
    }

    protected function tearDown(): void
    {
        if (isset($this->method)) {
            DB::table('f_withdrawal__requests')->whereIn('requester_id', $this->users)->delete();
            DB::table('f_withdrawal__methods')->where('id', $this->method->id)->delete();
        }
        DB::table('users_wallets')->whereIn('user_id', $this->users)->delete();
        DB::table('users')->whereIn('id', $this->users)->delete();
        WithdrawerKinds::flush();
        Cache::forget('all_settings');
        parent::tearDown();
    }

    private function person(int $agency = 0, int $type = 0, string $bal = '100.00'): User
    {
        $u = User::create(['name' => 'adam-' . uniqid(), 'uid' => 'ADM' . random_int(1000000, 9999999), 'email' => uniqid('adm') . '@example.test']);
        $this->users[] = $u->id;
        DB::table('users')->where('id', $u->id)->update(['agency_id' => $agency, 'is_host' => $agency > 0 ? 1 : 0, 'type_user' => $type]);
        DB::table('users_wallets')->updateOrInsert(['user_id' => $u->id], ['balance' => $bal, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return $u->fresh();
    }

    private function leave(User $u): void
    {
        DB::table('users')->where('id', $u->id)->update(['agency_id' => 0, 'is_host' => 0, 'type_user' => 0]);
    }

    private function wallet(User $u): array
    {
        $w = DB::table('users_wallets')->where('user_id', $u->id)->first();

        return [number_format((float) $w->balance, 2, '.', ''), number_format((float) $w->pending_amount, 2, '.', ''), number_format((float) $w->cut_amount, 2, '.', '')];
    }

    private function ask(User $u, string $amt): WithdrawalRequest
    {
        $svc = app(WithdrawalService::class);
        $q = $svc->quote($u, 'host', $this->method->id, $amt)['quote_id'];

        return $svc->request($u, 'host', $this->method->id, $amt, [], $q);
    }

    public function test_T1_former_host_cannot_quote_or_request_over_http(): void
    {
        $h = $this->person(987654, 1);
        $svc = app(WithdrawalService::class);
        $q = $svc->quote($h, 'host', $this->method->id, '10')['quote_id'];
        $this->leave($h);
        Sanctum::actingAs($h->fresh());
        $this->postJson('api/withdrawal/quote', ['kind' => 'host', 'method_id' => $this->method->id, 'amount' => '10'])->assertStatus(403);
        $r = $this->postJson('api/withdrawal/requests', ['kind' => 'host', 'method_id' => $this->method->id, 'amount' => '10', 'quote_id' => $q]);
        $this->assertSame(403, $r->status(), $r->getContent());
        $this->assertSame(0, DB::table('f_withdrawal__requests')->where('requester_id', $h->id)->count());
        $this->assertSame(['100.00', '0.00', '0.00'], $this->wallet($h));
        $this->getJson('api/withdrawal/methods')->assertStatus(403);
        $kinds = $this->getJson('api/withdrawal/kinds')->assertOk()->json('data.kinds');
        $this->assertSame([], $kinds);
    }

    public function test_T2_pending_request_of_a_host_who_left_is_settled_once_each_way(): void
    {
        $a = $this->person(987654, 1);
        $b = $this->person(987654, 1);
        $ra = $this->ask($a, '30');
        $rb = $this->ask($b, '40');
        $this->leave($a);
        $this->leave($b);
        $svc = app(WithdrawalService::class);
        $svc->decide($ra->id, true, null);
        $this->assertSame(['100.00', '0.00', '30.00'], $this->wallet($a));
        try {
            $svc->decide($ra->id, true, null);
            $this->fail('twice');
        } catch (WithdrawalRefused $e) {
            $this->assertSame('already_decided', $e->reason);
        }
        try {
            $svc->decide($ra->id, false, null);
            $this->fail('flip');
        } catch (WithdrawalRefused $e) {
            $this->assertSame('already_decided', $e->reason);
        }
        $this->assertSame(['100.00', '0.00', '30.00'], $this->wallet($a));
        $svc->decide($rb->id, false, null, 'no');
        $this->assertSame(['100.00', '0.00', '0.00'], $this->wallet($b));
        $this->assertSame('approved', DB::table('f_withdrawal__requests')->where('id', $ra->id)->value('status'));
        // he joins another agency: his remaining 70 are his to ask for again, nothing doubled
        DB::table('users')->where('id', $a->id)->update(['agency_id' => 987655, 'is_host' => 1, 'type_user' => 1]);
        $this->assertSame('70.00', WithdrawerKinds::require('host')->available($a->id));
    }

    /** he leaves between the add-on's seat (before its transaction) and the hold: the kind reads him again under his row's lock and refuses */
    public function test_T3_race_member_leaves_between_seat_and_hold(): void
    {
        $h = $this->person(987654, 1);
        $svc = app(WithdrawalService::class);
        $q = $svc->quote($h, 'host', $this->method->id, '25')['quote_id'];
        $fired = false;
        DB::listen(function ($qry) use ($h, &$fired) {
            if (! $fired && str_contains($qry->sql, 'insert into `f_withdrawal__requests`')) {
                $fired = true;
                DB::table('users')->where('id', $h->id)->update(['agency_id' => 0, 'is_host' => 0, 'type_user' => 0]);
            }
        });
        try {
            $svc->request($h, 'host', $this->method->id, '25', [], $q);
            $this->fail('a request was held for a user who is no longer in an agency');
        } catch (WithdrawalRefused $e) {
            $this->assertSame('not_allowed', $e->reason);
        }
        $this->assertTrue($fired);
        $this->assertSame(0, DB::table('f_withdrawal__requests')->where('requester_id', $h->id)->count());
        $this->assertSame(['100.00', '0.00', '0.00'], $this->wallet($h));
    }

    public function test_T4_other_types_and_edge_users(): void
    {
        $k = WithdrawerKinds::require('host');
        // owner 11-14: the roles are separate, so in an agency every type_user is a host (an owner in his own agency, a charging agent ...)
        foreach ([0, 1, 2, 3, 4, 5] as $t) {
            $u = $this->person(987654, $t);
            $this->assertSame($u->id, $k->requesterSourceId($u), "type_user $t in an agency");
        }
        foreach ([1, 2, 3, 4] as $t) {
            $this->assertNull($k->requesterSourceId($this->person(0, $t)), "type_user $t in no agency");
        }
        $rel = User::query()->find($this->person(987654, 1)->id);
        DB::table('users')->where('id', $rel->id)->update(['agency_id' => 0, 'type_user' => 0, 'is_host' => 0]);
        $this->assertNull($k->requesterSourceId($rel), 'stale loaded model must not win');
        $stale = User::query()->find($this->person(0, 0)->id);
        DB::table('users')->where('id', $stale->id)->update(['agency_id' => 987654, 'type_user' => 1, 'is_host' => 1]);
        $this->assertSame($stale->id, $k->requesterSourceId($stale), 'a join after the model was loaded counts');
        $gone = $this->person(987654, 1);
        DB::table('users')->where('id', $gone->id)->update(['deleted_at' => now()]);
        $this->assertNull($k->requesterSourceId($gone), 'deleted');
    }

    public function test_T5_my_data_has_no_shows_earnings_and_the_user_method_is_gone(): void
    {
        $u = $this->person(987654, 1);
        Sanctum::actingAs($u);
        $d = $this->getJson('api/my-data')->assertOk()->json('data');
        $this->assertArrayNotHasKey('shows_earnings', $d);
        try {
            $u->showsEarnings();
            $this->fail('showsEarnings should be gone');
        } catch (\BadMethodCallException $e) {
            $this->assertTrue(true);
        }
    }
}
