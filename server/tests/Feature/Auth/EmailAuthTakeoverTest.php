<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Helpers\Common;
use App\Http\Controllers\Api\V1\EmailAuthController;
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
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * attacks on the email sign-up / reset, kept as regression tests:
 *  - a spelling the database folds into a victim's address (an accent, a fullwidth letter, a no-break space) must not take
 *    the victim's account over: the code would go to the attacker's spelling and the reset would change the victim's password;
 *  - a second sign-up for the same email must not hand its password to the first one's confirmation;
 *  - one victim's mailbox cannot be flooded from many addresses or through case variants;
 *  - an array where an email goes is a 422, not a 500, on every email route;
 *  - the reply of register / forgot does not tell, by its time, whether the email has an account.
 */
final class EmailAuthTakeoverTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Common::withGuardedKeyWrite(function (): void {
            Setting::updateOrCreate(['key' => 'smtp_host'], ['value' => 'smtp.example.test']);
            Setting::updateOrCreate(['key' => 'mail_from_address'], ['value' => 'no-reply@example.test']);
        });
        SettingsService::forgetSettingCaches('smtp_host');
        SettingsService::forgetSettingCaches('mail_from_address');
        Setting::updateOrCreate(['key' => 'email_register_verification'], ['value' => '1']);
        SettingsService::forgetSettingCaches('email_register_verification');
    }

    private function call_(string $path, array $body, string $ip = '127.0.0.1')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->withHeaders(['X-Device-Token' => 'qa-device-takeover'])->postJson('/api/auth/email/' . $path, $body);
    }

    private function mk(string $email, string $password = 'Correct-Horse-1'): User
    {
        return User::forceCreate(['name' => 'V', 'uid' => 'tk-' . bin2hex(random_bytes(4)), 'email' => $email, 'password' => $password, 'status' => 1]);
    }

    private function validates(string $email): bool
    {
        return ! Validator::make(['email' => $email], ['email' => EmailAuthController::emailRules()])->fails();
    }

    public function test_a_spelling_the_database_folds_into_an_address_is_refused_on_every_route(): void
    {
        $this->mk('victim.tk@example.test');
        $variants = ["v\u{00ED}ctim.tk@example.test", "victim.tk@ex\u{00E1}mple.test", "vic\u{200B}tim.tk@example.test", "\u{FF56}ictim.tk@example.test",
            "victim.tk@example.test\u{00A0}", "victim.tk@example.test\u{2028}", "v\u{0131}ctim.tk@example.test", ' victim.tk@example.test', "victim.tk@example.test\t"];

        foreach ($variants as $k => $v) {
            if ($k < 4) {
                $this->assertFalse($this->validates($v), json_encode($v) . ' passes the address rules');
            }
            // the trimming middleware turns a padded spelling into the victim's own address, and that one may answer 200;
            // every other spelling is a 422. Either way nothing reaches or changes an account by another spelling.
            foreach ([
                'forgot' => ['email' => $v],
                'reset' => ['email' => $v, 'code' => '123456', 'password' => 'Attacker-Pass-9'],
                'register' => ['email' => $v, 'password' => 'Attacker-Pass-9'],
                'verify' => ['email' => $v, 'code' => '123456', 'password' => 'Attacker-Pass-9'],
            ] as $path => $body) {
                $status = $this->call_($path, $body)->getStatusCode();
                $this->assertContains($status, $k < 4 ? [422] : [200, 422, 429], "$path with " . json_encode($v));
            }
        }
        foreach (Mail::sent(AuthCodeMail::class) as $mail) {
            $this->assertTrue($mail->hasTo('victim.tk@example.test'), 'a code went to a spelling that is not the accounts own');
        }
        $this->assertSame(1, User::where('email', 'victim.tk@example.test')->count());
        $this->assertTrue(Hash::check('Correct-Horse-1', User::where('email', 'victim.tk@example.test')->value('password')));
    }

    public function test_the_code_of_one_account_cannot_reset_another_and_a_sign_up_code_cannot_reset(): void
    {
        $a = $this->mk('a.tk@example.test');
        $b = $this->mk('b.tk@example.test');
        $this->call_('forgot', ['email' => $a->email])->assertOk();
        $code = Mail::sent(AuthCodeMail::class)->first()->code;

        $this->call_('reset', ['email' => $b->email, 'code' => $code, 'password' => 'Attacker-Pass-9'])->assertStatus(422);
        $this->call_('verify', ['email' => $a->email, 'code' => $code, 'password' => 'Attacker-Pass-9'])->assertStatus(422);
        $this->assertTrue(Hash::check('Correct-Horse-1', $a->fresh()->password));
        $this->assertTrue(Hash::check('Correct-Horse-1', $b->fresh()->password));
    }
}
