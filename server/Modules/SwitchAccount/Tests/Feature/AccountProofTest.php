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

/**
 * What proves ownership of the OTHER account to add-account and switch-account: its own live device session token, and nothing else
 * (Mariam's A/B: a service token and a token the account has since replaced both used to prove it).
 */
final class AccountProofTest extends TestCase
{
    use DatabaseTransactions;

    private User $me;

    private User $other;

    private string $myToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->me = User::factory()->create();
        $this->other = User::factory()->create();
        $this->myToken = $this->me->createToken('api_token')->plainTextToken;
        Cache::forget('all_configs');
    }

    private function add(string $proof): \Illuminate\Testing\TestResponse
    {
        return $this->withHeader('Authorization', 'Bearer ' . $this->myToken)->postJson('/api/add-account', ['token_new_account' => $proof]);
    }

    private function linked(): bool
    {
        return UserAccount::where('parent_user_id', $this->me->id)->where('child_user_id', $this->other->id)->exists();
    }

    public function test_the_other_accounts_live_session_token_is_accepted(): void
    {
        $this->add($this->other->createToken('api_token')->plainTextToken)->assertOk();
        $this->assertTrue($this->linked());
    }

    public function test_a_service_token_proves_nothing(): void
    {
        $session = $this->other->createToken('api_token')->plainTextToken;
        $service = $this->other->createToken('game', DeviceSessionTokens::SERVICE_ABILITIES)->plainTextToken;

        $this->add($service)->assertStatus(400);
        $this->assertFalse($this->linked());
        $this->add($session)->assertOk();
    }

    public function test_a_token_the_account_has_since_replaced_proves_nothing(): void
    {
        $old = $this->other->createToken('api_token')->plainTextToken;
        $new = $this->other->createToken('api_token')->plainTextToken;

        $this->add($old)->assertStatus(400);
        $this->assertFalse($this->linked());
        $this->add($new)->assertOk();
    }

    public function test_a_session_token_older_than_two_weeks_proves_nothing(): void
    {
        $old = $this->other->createToken('api_token')->plainTextToken;
        DB::table('personal_access_tokens')->where('tokenable_id', $this->other->id)->update(['created_at' => now()->subDays(15)]);

        $this->add($old)->assertStatus(400);
        $this->assertFalse($this->linked());
    }

    public function test_an_older_session_no_longer_proves_once_a_newer_one_exists(): void
    {
        $old = $this->other->createToken('api_token')->plainTextToken;
        $this->other->createToken('api_token');

        $this->add($old)->assertStatus(400);
        $this->assertFalse($this->linked());
    }

    public function test_a_garbage_or_foreign_user_token_proves_nothing(): void
    {
        foreach (['', 'nonsense', '999999|nonsense', ' '] as $bad) {
            $this->add($bad)->assertStatus(in_array($bad, ['', ' '], true) ? 422 : 400);
        }
        $this->assertFalse($this->linked());
    }

    private function link(): string
    {
        $proof = $this->other->createToken('api_token')->plainTextToken;
        $this->add($proof)->assertOk();

        return $proof;
    }

    private function switchWith(string $proof): \Illuminate\Testing\TestResponse
    {
        $key = UserAccount::where('parent_user_id', $this->me->id)->value('key');

        return $this->withHeader('Authorization', 'Bearer ' . $this->myToken)->postJson('/api/switch-account', ['key' => $key, 'token' => $proof]);
    }

    public function test_switching_needs_the_other_accounts_latest_session_token(): void
    {
        $saved = $this->link();
        $replacement = $this->other->createToken('api_token')->plainTextToken;
        $service = $this->other->createToken('game', DeviceSessionTokens::SERVICE_ABILITIES)->plainTextToken;

        $this->switchWith($saved)->assertStatus(422);
        $this->switchWith($service)->assertStatus(422);
        $this->switchWith($replacement)->assertOk();
    }
}
