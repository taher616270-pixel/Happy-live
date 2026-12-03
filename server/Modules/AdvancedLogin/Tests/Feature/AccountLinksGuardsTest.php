<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AdvancedLogin\Support\LinkHint;
use Tests\TestCase;

/**
 * The guards in front of GET account/links and what its answer never carries: a superseded session, a banned account and a closed switch
 * are refused, no platform id is in the answer, and a mask never hands over a whole address or most of a number.
 * Mariam's review 2026-11-04 (D3, D4, D5, D6, D7).
 */
final class AccountLinksGuardsTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Cache::forget('app_feature_status_advanced_login');
        parent::tearDown();
    }

    private function links(string $token)
    {
        // the sanctum guard keeps the first person it authenticated for the whole test: forget it so the next token is judged on its own
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->getJson('/api/account/links');
    }

    public function test_D3_no_identifier_value_of_any_method_is_in_the_answer(): void
    {
        $user = User::factory()->create([
            'email' => 'zed.d3@example.com', 'phone' => '+201055555553', 'google_id' => 'G-SECRET-SUB-D3', 'apple_id' => 'A-SECRET-SUB-D3',
            'huawei_id' => 'H-SECRET-ID-D3', 'facebook_id' => 'F-SECRET-ID-D3', 'firebase_uid' => 'FB-SECRET-UID-D3',
        ]);

        $response = $this->links($user->createToken('app')->plainTextToken)->assertOk();

        foreach (['SECRET-SUB-D3', 'SECRET-ID-D3', 'SECRET-UID-D3', 'zed.d3@example.com', '+201055555553', '201055555553', '055555553', '$2y$', 'remember_token', 'device_token'] as $needle) {
            $this->assertStringNotContainsString($needle, $response->getContent(), 'the answer leaks ' . $needle);
        }
    }

    public function test_D4_a_mask_never_hands_over_a_whole_address_or_most_of_a_number(): void
    {
        $leaks = [];
        foreach (['a@x.example', 'ab@x.example', 'abc@x.example', 'abcd@x.example', 'verylongaddress@x.example'] as $email) {
            [$local] = explode('@', $email, 2);
            [$shown] = explode('•••@', (string) LinkHint::email($email), 2);
            if (mb_strlen($shown) >= mb_strlen($local)) {
                $leaks[] = $email . ' shows its whole local part';
            }
        }
        foreach (['+201012345678', '201012345678', '+966512345678', '123456789', '12345678', '1234567', '123456'] as $phone) {
            $visible = preg_replace('/[•]/u', '', (string) LinkHint::phone($phone));
            if (mb_strlen($visible) > mb_strlen($phone) / 2) {
                $leaks[] = $phone . ' shows ' . mb_strlen($visible) . ' of ' . mb_strlen($phone);
            }
        }

        $this->assertSame([], $leaks);
        $this->assertSame('ta•••@example.com', LinkHint::email('tamer.owner@example.com'));
        $this->assertSame('+20••••••••78', LinkHint::phone('+201012345678'));
        $this->assertSame('•••@x.example', LinkHint::email('a@x.example'));
        $this->assertSame('•••••', LinkHint::phone('12345'));
    }

    public function test_D5_a_superseded_session_token_is_refused(): void
    {
        $user = User::factory()->create(['email' => 'old.token.d5@example.com']);
        $old = $user->createToken('app')->plainTextToken;
        $new = $user->createToken('app')->plainTextToken;

        $this->links($old)->assertStatus(505);
        $this->links($new)->assertOk();
    }

    public function test_D6_an_account_banned_from_signing_in_is_refused(): void
    {
        $user = User::factory()->create(['email' => 'banned.d6@example.com']);
        $this->mock(\App\Services\BanGuard::class, function ($mock) {
            $mock->shouldReceive('activeLoginBan')->andReturn(['type' => 'account', 'id' => 1, 'device_number' => null]);
            $mock->shouldReceive('loginRefusal')->andReturn(response()->json(['success' => false, 'code' => 'banned'], 403));
        });

        $response = $this->links($user->createToken('app')->plainTextToken);

        $this->assertSame(403, $response->status());
        $this->assertStringNotContainsString('banned.d6', $response->getContent());
    }

    public function test_D7_a_closed_advanced_login_switch_answers_403_and_nothing(): void
    {
        $user = User::factory()->create(['email' => 'switch.d7@example.com']);
        DB::table('app_features')->updateOrInsert(['slug' => 'advanced_login'], ['name' => 'advanced_login', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('app_feature_status_advanced_login');

        $response = $this->links($user->createToken('app')->plainTextToken);

        $this->assertSame(403, $response->status());
        $this->assertStringNotContainsString('switch.d7', $response->getContent());
    }
}
