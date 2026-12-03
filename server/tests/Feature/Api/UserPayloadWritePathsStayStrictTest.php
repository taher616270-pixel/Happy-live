<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Admin\Support\AdminCreatesUser;
use App\Models\AccountDeletionRequest;
use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The show paths skip a failing feature addition (UserPayloadExtrasFailureDoesNotDropTheAnswerTest); the WRITE paths of the base must not:
 * a failing snapshot stops the account deletion (nothing is lost), a failing new-account field stops the account being created
 * (no half-made account without its country).
 */
final class UserPayloadWritePathsStayStrictTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
    }

    public function test_a_failing_deletion_snapshot_stops_the_deletion(): void
    {
        UserPayload::extend('account_deletion_snapshot', 'jt_broken', function () {
            throw new \RuntimeException('snapshot failed');
        });
        $user = $this->appUser();
        $before = AccountDeletionRequest::count();

        $res = $this->withHeaders(['Authorization' => 'Bearer ' . $user->createToken('api_token')->plainTextToken])->postJson('/api/account/delete');

        $this->assertNotSame(200, $res->status(), 'the call fails out loud');
        $this->assertNotNull(User::query()->find($user->id), 'the account is still there');
        $this->assertSame($before, AccountDeletionRequest::count(), 'and no half-made request was recorded');
        $this->assertSame(1, $user->tokens()->count(), 'its sign-in was not revoked either');
    }

    public function test_a_failing_new_account_field_stops_the_admin_creating_an_account(): void
    {
        UserPayload::extend('new_account_fields', 'jt_broken', function () {
            throw new \RuntimeException('country failed');
        });
        $email = 'strict-' . bin2hex(random_bytes(4)) . '@example.com';

        try {
            app(AdminCreatesUser::class)->create(['email' => $email, 'password' => 'a-long-password-1', 'name' => 'Strict']);
            $this->fail('the creation had to fail');
        } catch (\RuntimeException $e) {
            $this->assertSame('country failed', $e->getMessage());
        }

        $this->assertFalse(User::withTrashed()->where('email', $email)->exists(), 'no account without its country');
    }
}
