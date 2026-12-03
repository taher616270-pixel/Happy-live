<?php

declare(strict_types=1);

namespace Modules\SwitchAccount\Tests\Feature;

use App\Models\User;
use App\Support\DeviceSessionTokens;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\SwitchAccount\Entities\UserAccount;
use Tests\TestCase;

/** Every way to add or switch into an account without its owner, against AccountProof (Youssef's attack set). */
final class AccountSwitchAttackTest extends TestCase
{
    use DatabaseTransactions;

    private User $me;

    private User $victim;

    private string $myToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->me = User::factory()->create();
        $this->victim = User::factory()->create();
        $this->myToken = $this->me->createToken('api_token')->plainTextToken;
        Cache::forget('all_configs');
        Cache::flush();
    }

    private function add(string|array $proof, ?string $as = null)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . ($as ?? $this->myToken))->postJson('/api/add-account', ['token_new_account' => $proof]);
    }

    private function linked(User $a, User $b): bool
    {
        return UserAccount::where('parent_user_id', $a->id)->where('child_user_id', $b->id)->exists();
    }

    private function tokenId(string $plain): int
    {
        return (int) explode('|', $plain)[0];
    }

    private function switchInto(string $key, string $proof, ?string $as = null)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . ($as ?? $this->myToken))->postJson('/api/switch-account', ['key' => $key, 'token' => $proof]);
    }

    public function test_a_replaced_token_stays_dead_after_the_owner_logs_out(): void
    {
        $old = $this->victim->createToken('api_token')->plainTextToken;   // stolen / leaked copy
        $new = $this->victim->createToken('api_token')->plainTextToken;   // the owner signs in again: old is dead
        $this->add($old)->assertStatus(400);
        $this->assertFalse($this->linked($this->me, $this->victim));

        // the owner logs out on his phone (UserController::logout deletes the CURRENT token only)
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $new)->postJson('/api/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();

        $res = $this->add($old);
        $this->assertFalse($this->linked($this->me, $this->victim), 'the owner logged out; the token he had replaced must not prove ownership');
    }

    public function test_a_replaced_token_stays_dead_on_the_ordinary_api_after_the_owner_logs_out(): void
    {
        $old = $this->victim->createToken('api_token')->plainTextToken;
        $new = $this->victim->createToken('api_token')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $old)->getJson('/api/my-accounts')->assertStatus(505);
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $new)->postJson('/api/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $res = $this->withHeader('Authorization', 'Bearer ' . $old)->getJson('/api/my-accounts');
        // logout deletes every session token of the account: the replaced one is gone (401), never accepted
        $this->assertContains($res->getStatusCode(), [401, 505]);
    }

    public function test_the_proof_of_one_account_never_switches_into_another(): void
    {
        $third = User::factory()->create();
        $thirdSession = $third->createToken('api_token')->plainTextToken;
        $victimSession = $this->victim->createToken('api_token')->plainTextToken;
        $this->add($victimSession)->assertOk();
        $key = UserAccount::where('parent_user_id', $this->me->id)->value('key');
        // the key names the victim; the proof presented is somebody else's valid latest session
        $this->switchInto($key, $thirdSession)->assertStatus(422);
        $this->assertSame(0, $this->me->tokens()->count() - 1);
    }

    public function test_somebody_outside_the_link_cannot_use_its_key_even_with_both_proofs(): void
    {
        $victimSession = $this->victim->createToken('api_token')->plainTextToken;
        $this->add($victimSession)->assertOk();
        $key = UserAccount::where('parent_user_id', $this->me->id)->value('key');
        $mallory = User::factory()->create();
        $malloryToken = $mallory->createToken('api_token')->plainTextToken;
        $meSession = $this->me->tokens()->latest('id')->first();
        $this->switchInto($key, $victimSession, $malloryToken)->assertStatus(403);
        $this->switchInto($key, $this->myToken, $malloryToken)->assertStatus(403);
    }

    public function test_the_fourteen_day_edge_and_a_missing_timestamp(): void
    {
        $t = $this->victim->createToken('api_token')->plainTextToken;
        $id = $this->tokenId($t);
        DB::table('personal_access_tokens')->where('id', $id)->update(['created_at' => now()->subDays(14)->addMinutes(2)]);
        $this->add($t)->assertOk();
        UserAccount::query()->delete();
        DB::table('personal_access_tokens')->where('id', $id)->update(['created_at' => now()->subDays(14)->subMinutes(2)]);
        $this->add($t)->assertStatus(400);
        DB::table('personal_access_tokens')->where('id', $id)->update(['created_at' => null]);
        $this->add($t)->assertStatus(400);
        $this->assertFalse($this->linked($this->me, $this->victim));
    }

    public function test_odd_payload_shapes_are_refused_without_a_500(): void
    {
        foreach ([['a' => 'b'], ['x'], '0', '|', '1|', '|abc', str_repeat('A', 5000), "1|abc\0def"] as $bad) {
            $res = $this->add($bad);
            $this->assertContains($res->getStatusCode(), [400, 422], 'payload ' . substr(json_encode($bad), 0, 40) . ' answered ' . $res->getStatusCode());
        }
        $this->assertFalse($this->linked($this->me, $this->victim));
    }

    public function test_adding_yourself_with_another_session_of_your_own_is_refused(): void
    {
        $this->add($this->myToken)->assertStatus(400);
        $second = $this->me->createToken('api_token')->plainTextToken;
        $this->add($second, $second)->assertStatus(400);
        $this->assertSame(0, UserAccount::count() - UserAccount::whereNotIn('parent_user_id', [$this->me->id])->count());
    }

    public function test_a_service_token_minted_after_the_session_does_not_hide_the_session_proof(): void
    {
        $session = $this->victim->createToken('api_token')->plainTextToken;
        $this->victim->createToken('game', DeviceSessionTokens::SERVICE_ABILITIES);
        $this->victim->createToken('webview', ['read']);   // some other named-ability token
        $this->add($session)->assertOk();
    }

    public function test_a_token_with_a_narrow_ability_is_not_a_session(): void
    {
        $narrow = $this->victim->createToken('api_token', ['read'])->plainTextToken;
        $this->add($narrow)->assertStatus(400);
        $this->assertFalse($this->linked($this->me, $this->victim));
    }

    public function test_a_proof_spent_on_a_switch_cannot_be_replayed(): void
    {
        $victimSession = $this->victim->createToken('api_token')->plainTextToken;
        $this->add($victimSession)->assertOk();
        $key = UserAccount::where('parent_user_id', $this->me->id)->value('key');
        $this->switchInto($key, $victimSession)->assertOk();
        // the proof just spent is now stale (a newer session exists): it cannot be played again
        $this->switchInto($key, $victimSession)->assertStatus(422);
    }

    public function test_a_token_past_its_expires_at_proves_nothing(): void
    {
        $t = $this->victim->createToken('api_token', ['*'], now()->subDay())->plainTextToken;
        $res = $this->add($t);
        $this->assertSame(400, $res->getStatusCode(), 'a token the framework itself calls expired must not prove ownership');
    }

    public function test_a_soft_deleted_account_cannot_be_added_by_proof(): void
    {
        $t = $this->victim->createToken('api_token')->plainTextToken;
        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'deleted_at')) {
            DB::table('users')->where('id', $this->victim->id)->update(['deleted_at' => now()]);
            $res = $this->add($t);
            $this->assertSame(400, $res->getStatusCode());
        } else {
            $this->markTestSkipped('no soft deletes on users');
        }
    }

    public function test_with_the_single_device_rule_off_somebody_elses_session_does_not_prove_this_account(): void
    {
        $victimSession = $this->victim->createToken('api_token')->plainTextToken;
        $this->add($victimSession)->assertOk();
        $key = UserAccount::where('parent_user_id', $this->me->id)->value('key');
        $third = User::factory()->create();
        $thirdSession = $third->createToken('api_token')->plainTextToken;
        $this->switchInto($key, $thirdSession)->assertStatus(422);
        $this->switchInto($key, $victimSession)->assertOk();
    }
}
