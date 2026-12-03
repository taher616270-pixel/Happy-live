<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Domain\Services\AuthService;
use App\Exceptions\CValidationException;
use App\Models\User;
use App\Support\Account\AccountForfeiters;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\HasAFeatureMap;
use Tests\TestCase;

/**
 * A restore settles what late credits the deleted row got (AccountForfeiters). When that cannot be recorded, or a listener halts the restore, the
 * sign-in that asked for the account back is told so with one translated message: the account stays deleted and it is never a 500.
 */
final class RestoreIsRefusedWhenItsSettlingFailsTest extends TestCase
{
    use DatabaseTransactions;
    use HasAFeatureMap;

    private const PASSWORD = 'Correct-Horse-1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->useAStandInFeatureMapWhenTheRealOneIsEmpty();
        $this->declareNoSettlersOfTheInstalledFeatures();
        RateLimiter::clear('x');
    }

    private function deletedAccount(): User
    {
        $user = User::factory()->create(['email' => 'gone.' . bin2hex(random_bytes(4)) . '@example.test', 'password' => self::PASSWORD]);
        $user->delete();

        return $user;
    }

    private function settlerThatFails(): void
    {
        $forfeiters = new AccountForfeiters();
        $forfeiters->register('rs_down', 'user', function (int $id): array {
            throw new \RuntimeException('ledger down');
        });
        $this->app->instance(AccountForfeiters::class, $forfeiters);
    }

    private function message(): string
    {
        return __('We cannot restore your account right now, please contact support.');
    }

    public function test_restore_account_answers_the_message_and_keeps_the_account_deleted_when_the_settling_fails(): void
    {
        $user = $this->deletedAccount();
        $this->settlerThatFails();

        $response = $this->withHeaders(['X-Device-Token' => 'qa-device-restore'])->postJson('/api/auth/restore-account', ['email' => $user->email, 'password' => self::PASSWORD]);

        $response->assertStatus(422);
        $this->assertSame($this->message(), $response->json('message'));
        $this->assertTrue(User::withTrashed()->find($user->id)->trashed(), 'the account stays deleted');
    }

    public function test_restore_account_answers_the_message_when_a_listener_halts_the_restore(): void
    {
        $user = $this->deletedAccount();
        User::restoring(fn () => false);

        $response = $this->withHeaders(['X-Device-Token' => 'qa-device-restore'])->postJson('/api/auth/restore-account', ['email' => $user->email, 'password' => self::PASSWORD]);

        $response->assertStatus(422);
        $this->assertSame($this->message(), $response->json('message'));
        $this->assertTrue(User::withTrashed()->find($user->id)->trashed());
    }

    public function test_a_verified_sign_in_that_restores_is_refused_with_the_message(): void
    {
        $user = $this->deletedAccount();
        $this->settlerThatFails();

        try {
            app(AuthService::class)->restoreDeleted(User::withTrashed()->find($user->id));
            $this->fail('the restore must be refused');
        } catch (CValidationException $e) {
            $this->assertSame($this->message(), $e->getMessage());
            $this->assertSame(422, $e->getStatusCode());
        }
        $this->assertTrue(User::withTrashed()->find($user->id)->trashed());
    }

    public function test_the_message_is_translated(): void
    {
        $this->assertNotSame('We cannot restore your account right now, please contact support.', trans('We cannot restore your account right now, please contact support.', [], 'ar'));
    }
}
