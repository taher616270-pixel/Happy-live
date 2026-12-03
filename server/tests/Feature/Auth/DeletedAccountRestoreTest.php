<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\Setting;
use App\Models\User;
use App\Services\SettingsService;
use App\Support\Account\DeletedAccount;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * A deleted account, signing in again: inside the restore period the right password is told "account_deleted" (403, with the day it can be
 * restored until) and POST auth/restore-account brings it back; outside it, or with a wrong password, it is the ordinary failed sign-in.
 */
final class DeletedAccountRestoreTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'Correct-Horse-1';

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('x');
        $this->days(null);
    }

    private function days(?int $days): void
    {
        if ($days === null) {
            Setting::query()->where('key', DeletedAccount::SETTING)->delete();
        } else {
            (new SettingsService())->set(DeletedAccount::SETTING, (string) $days);
        }
        SettingsService::forgetSettingCaches(DeletedAccount::SETTING);
    }

    private function deletedAccount(int $daysAgo): User
    {
        $user = User::factory()->create(['email' => 'gone.' . bin2hex(random_bytes(4)) . '@example.test', 'password' => self::PASSWORD]);
        $user->delete();
        User::withTrashed()->whereKey($user->id)->update(['deleted_at' => now()->subDays($daysAgo)]);

        return $user;
    }

    private function login(string $email, string $password): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders(['X-Device-Token' => 'qa-device-deleted'])->postJson('/api/auth/login', ['type' => 'email_pass', 'email' => $email, 'password' => $password]);
    }

    private function restore(string $email, string $password): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders(['X-Device-Token' => 'qa-device-deleted'])->postJson('/api/auth/restore-account', ['email' => $email, 'password' => $password]);
    }

    public function test_the_right_password_of_a_deleted_account_inside_the_period_is_told_account_deleted_with_the_last_day(): void
    {
        $user = $this->deletedAccount(10);

        $response = $this->login($user->email, self::PASSWORD);

        $response->assertStatus(403)->assertJson(['code' => 'account_deleted', 'success' => false, 'restore_until' => now()->subDays(10)->addDays(60)->format('Y-m-d')]);
        $this->assertNotEmpty($response->json('message'));
        $this->assertSame($response->json('restore_until'), $response->json('data.restore_until'));
        $this->assertTrue(User::withTrashed()->find($user->id)->trashed(), 'signing in does not restore');
    }

    public function test_restore_account_brings_it_back_and_signs_in_with_the_login_reply(): void
    {
        $user = $this->deletedAccount(5);

        $response = $this->restore(strtoupper($user->email), self::PASSWORD);

        $response->assertOk()->assertJson(['success' => true]);
        $this->assertNotEmpty($response->json('data.auth_token'));
        $this->assertSame($user->id, $response->json('data.id'));
        $this->assertFalse(User::withTrashed()->find($user->id)->trashed());
        $this->login($user->email, self::PASSWORD)->assertOk();
    }
}
