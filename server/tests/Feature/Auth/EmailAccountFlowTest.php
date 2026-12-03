<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Mail\AuthCodeMail;
use App\Models\Setting;
use App\Models\User;
use App\Services\Auth\EmailCodes;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Email sign-up (a code to the mailbox, the code creates the account) and password reset, in the base.
 */
final class EmailAccountFlowTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->setting('smtp_host', 'smtp.example.test');
        $this->setting('mail_from_address', 'no-reply@example.test');
        $this->setting('email_register_verification', '1');
    }

    private function setting(string $key, string $value): void
    {
        // the SMTP keys are protected: only the sanctioned writer may store them (that is what AccountMailSettingsAreProtectedTest pins)
        \App\Helpers\Common::withGuardedKeyWrite(fn () => Setting::updateOrCreate(['key' => $key], ['value' => $value]));
        SettingsService::forgetSettingCaches($key);
    }

    private function email(): string
    {
        return 'flow.' . bin2hex(random_bytes(4)) . '@example.test';
    }

    private function call_(string $path, array $body): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders(['X-Device-Token' => 'qa-device-flow'])->postJson('/api/auth/email/' . $path, $body);
    }

    /** the code the mailbox received */
    private function sentCode(): string
    {
        $sent = Mail::sent(AuthCodeMail::class);
        $this->assertCount(1, $sent, 'exactly one code mail');

        return $sent->first()->code;
    }

    public function test_register_sends_a_code_and_the_code_creates_the_account_and_a_session(): void
    {
        $email = $this->email();

        $this->call_('register', ['email' => $email, 'password' => 'Correct-Horse-1', 'name' => 'Flow User'])->assertOk();
        $this->assertSame(0, User::where('email', $email)->count(), 'nothing is created before the code');

        $code = $this->sentCode();
        $response = $this->call_('verify', ['email' => $email, 'code' => $code, 'password' => 'Correct-Horse-1']);

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $user = User::where('email', $email)->firstOrFail();
        $this->assertNotNull($user->email_verified_at, 'the mailbox is confirmed');
        $this->assertTrue(Hash::check('Correct-Horse-1', $user->password));
        $this->assertSame($user->id, $response->json('data.id'));
        $this->assertNotSame('', (string) $response->json('data.auth_token'));
        // the details screen belongs to the profile feature: a base alone asks for nothing, the person goes straight in
        $this->assertFalse((bool) $response->json('data.is_first'));
        $this->assertFalse((bool) $response->json('data.needs_info'));

        // the account signs in with the same email and password
        $this->withHeaders(['X-Device-Token' => 'qa-device-flow'])->postJson('/api/auth/login', ['type' => 'email_pass', 'email' => $email, 'password' => 'Correct-Horse-1'])->assertOk();
    }

    public function test_a_wrong_code_makes_no_account_and_five_wrong_tries_lock_the_code(): void
    {
        $email = $this->email();
        $this->call_('register', ['email' => $email, 'password' => 'Correct-Horse-1'])->assertOk();
        $code = $this->sentCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < EmailCodes::MAX_ATTEMPTS; $i++) {
            $this->call_('verify', ['email' => $email, 'code' => $wrong, 'password' => 'Correct-Horse-1'])->assertStatus(422);
        }
        $this->call_('verify', ['email' => $email, 'code' => $code, 'password' => 'Correct-Horse-1'])->assertStatus(422);   // even the right one is locked now

        $this->assertSame(0, User::where('email', $email)->count());
    }

    public function test_forgot_and_reset_change_the_password_and_end_the_old_sessions(): void
    {
        $user = User::forceCreate(['name' => 'Resetter', 'uid' => 'qa-reset-' . bin2hex(random_bytes(3)), 'email' => $this->email(), 'password' => 'Old-Password-1', 'status' => 1]);
        $user->createToken('api_token');
        $this->assertSame(1, $user->tokens()->count());

        $this->call_('forgot', ['email' => $user->email])->assertOk();
        $code = $this->sentCode();
        $this->call_('reset', ['email' => $user->email, 'code' => $code, 'password' => 'New-Password-2'])->assertOk();

        $this->assertTrue(Hash::check('New-Password-2', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count(), 'every session of the old password ended');
        $this->call_('reset', ['email' => $user->email, 'code' => $code, 'password' => 'Third-Password-3'])->assertStatus(422);   // a code works once
    }

    public function test_without_the_confirmation_an_email_of_a_deleted_account_cannot_be_used_to_restore_it(): void
    {
        $this->setting('email_register_verification', '0');
        $deleted = User::forceCreate(['name' => 'Gone', 'uid' => 'qa-gone-' . bin2hex(random_bytes(3)), 'email' => $this->email(), 'password' => 'Their-Password-1', 'status' => 1]);
        $oldHash = $deleted->password;
        $deleted->delete();

        $response = $this->call_('register', ['email' => $deleted->email, 'password' => 'Attacker-Pass-9']);

        $this->assertSame(200, $response->getStatusCode(), 'the same reply as for any email');
        $stillDeleted = User::onlyTrashed()->find($deleted->id);
        $this->assertNotNull($stillDeleted, 'the account stays deleted');
        $this->assertSame($oldHash, $stillDeleted->password, 'and keeps its password');
    }
}
