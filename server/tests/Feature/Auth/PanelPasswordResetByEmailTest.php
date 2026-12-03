<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Admin\Controllers\Concerns\AuthPortalTrait;
use App\Admin\Controllers\Concerns\AuthenticatesPanelStaff;
use App\Helpers\Common;
use App\Http\Middleware\AuthenticateWeb;
use App\Mail\PanelPasswordResetMail;
use App\Models\Admin;
use App\Models\Setting;
use App\Services\Auth\EmailCodes;
use App\Services\Auth\PanelPasswordReset;
use App\Services\SettingsService;
use App\Support\Otp\OtpChannel;
use App\Support\Otp\OtpChannels;
use App\Support\PanelSessionBinding;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Forgot password of the panel by e-mail: the link on the sign-in page, the e-mail form, a one-time link with a short life, the
 * new-password page, and what the change does to the account's other sessions. Every case is a request against the real routes;
 * the mail server is "set up" through the same settings the panel writes, and Mail is faked (a message is what would have been sent).
 */
final class PanelPasswordResetByEmailTest extends TestCase
{
    use DatabaseTransactions;

    private const GOOD = ['mail_driver' => 'smtp', 'smtp_host' => 'smtp.example.test', 'smtp_port' => '587', 'mail_from_address' => 'no-reply@example.test'];

    protected function setUp(): void
    {
        parent::setUp();
        View::share('errors', new ViewErrorBag());
        Cache::flush();
        Mail::fake();
        config(['mail.mailers.smtp.host' => '', 'mail.from.address' => '', 'app.url' => 'https://panel.example.test']);
        $this->mail(['mail_driver' => '', 'smtp_host' => '', 'smtp_port' => '', 'mail_from_address' => '']);
    }

    private function mail(array $values): void
    {
        Common::withGuardedKeyWrite(function () use ($values): void {
            foreach ($values as $key => $value) {
                Setting::updateOrCreate(['key' => $key], ['value' => $value]);
                SettingsService::forgetSettingCaches($key);
            }
        });
    }

    private function account(string $type = 'employee', ?string $email = null, string $password = 'old-password-1'): int
    {
        return DB::table('admin_users')->insertGetId([
            'email' => $email ?? ('reset-' . uniqid() . '@example.test'), 'password' => Hash::make($password), 'name' => 'QA Reset',
            'type' => $type, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function emailOf(int $id): string
    {
        return (string) DB::table('admin_users')->where('id', $id)->value('email');
    }

    private function passwordHashOf(int $id): string
    {
        return (string) DB::table('admin_users')->where('id', $id)->value('password');
    }

    /** @return list<string> */
    private function sentLinks(): array
    {
        return Mail::sent(PanelPasswordResetMail::class)->map(fn ($m) => $m->link)->values()->all();
    }

    private function tokenOf(string $link): string
    {
        $this->assertMatchesRegularExpression('#^https://panel\.example\.test/admin/password/reset/[a-f0-9]{64}$#', $link);

        return substr($link, -64);
    }

    private function ask(string $email, string $portal = 'admin', array $server = []): TestResponse
    {
        $response = $this->withServerVariables($server)->post(admin_url('password/forgot'), ['email' => $email, 'portal' => $portal]);

        return $response;
    }

    private function newPassword(string $token, string $password = 'brand-new-pass-9', ?string $confirmation = null): TestResponse
    {
        return $this->post(admin_url('password/reset'), ['token' => $token, 'password' => $password, 'password_confirmation' => $confirmation ?? $password]);
    }

    private function askAndTake(int $id): string
    {
        $this->ask($this->emailOf($id));

        return $this->tokenOf(array_last($this->sentLinks()));
    }

    // ---- the link on the sign-in page, and the pages themselves, exist only while the mail really delivers

    public function test_the_forgot_link_is_shown_only_when_the_mail_server_really_delivers(): void
    {
        $this->get(admin_url('login'))->assertOk()->assertDontSee('forgot-link', false);

        $this->mail(['mail_driver' => 'log', 'mail_from_address' => 'no-reply@example.test']);
        $this->get(admin_url('login'))->assertOk()->assertDontSee('forgot-link', false);   // the log driver sends nothing

        $this->mail(self::GOOD);
        $this->get(admin_url('login'))->assertOk()->assertSee('forgot-link', false)->assertSee(admin_url('password/forgot'), false);
    }

    public function test_a_registered_phone_channel_does_not_bring_back_a_dead_link(): void
    {
        OtpChannels::register('probe', new class implements OtpChannel {
            public function send(string $phone, string $code): void {}

            public function configured(): bool
            {
                return true;
            }
        });

        try {
            $this->assertTrue(OtpChannels::any());
            $this->get(admin_url('login'))->assertOk()->assertDontSee('forgot-link', false)->assertDontSee('href="#"', false);
        } finally {
            OtpChannels::flush();
        }
    }

    public function test_without_a_delivering_server_the_pages_are_not_there_and_nothing_is_sent(): void
    {
        $id = $this->account();

        $this->get(admin_url('password/forgot'))->assertNotFound();
        $this->ask($this->emailOf($id))->assertNotFound();
        $this->get(admin_url('password/reset/' . str_repeat('a', 64)))->assertNotFound();
        $this->newPassword(str_repeat('a', 64))->assertNotFound();
        Mail::assertNothingSent();
    }

    public function test_the_forgot_form_renders_from_the_kit_with_its_texts(): void
    {
        $this->mail(self::GOOD);

        $this->get(admin_url('password/forgot'))->assertOk()
            ->assertSee(__('dashboard.password_reset.forgot_title'))
            ->assertSee('name="email"', false)->assertSee('name="_token"', false);
    }

    public function test_an_unknown_portal_key_is_not_found(): void
    {
        $this->mail(self::GOOD);

        $this->get(admin_url('password/forgot') . '?portal=nope')->assertNotFound();
        $this->ask('x@example.test', 'nope')->assertNotFound();
    }

    // ---- one answer

    public function test_the_answer_is_the_same_for_an_account_an_unknown_address_and_another_panels_account(): void
    {
        $this->mail(self::GOOD);
        $known = $this->account('employee');
        $other = $this->account('country_qa');

        $answers = [];
        foreach ([$this->emailOf($known), 'nobody-' . uniqid() . '@example.test', $this->emailOf($other)] as $email) {
            $r = $this->from(admin_url('password/forgot'))->ask($email);
            $answers[] = [$r->getStatusCode(), $r->headers->get('Location'), session('status'), json_encode(session('errors'))];
            $this->flushSession();
        }

        $this->assertSame($answers[0], $answers[1]);
        $this->assertSame($answers[0], $answers[2]);
        $this->assertSame(__('dashboard.password_reset.sent'), $answers[0][2]);
        $this->assertCount(1, $this->sentLinks(), 'only the account of this panel got a link');
    }

    public function test_the_address_is_matched_in_lower_case_and_trimmed(): void
    {
        $this->mail(self::GOOD);
        $this->account('employee', 'mixed.case@example.test');

        $this->ask('  Mixed.Case@Example.TEST ');

        $this->assertCount(1, $this->sentLinks());
    }

    public function test_a_failing_mail_server_gets_the_same_answer_as_a_working_one(): void
    {
        $this->mail(['mail_driver' => 'smtp', 'smtp_host' => '127.0.0.1', 'smtp_port' => '1', 'smtp_encryption' => 'none', 'mail_from_address' => 'no-reply@example.test']);
        Mail::swap(app(\Illuminate\Mail\MailManager::class));   // the real one: nothing listens on 127.0.0.1:1
        $id = $this->account();

        $r = $this->ask($this->emailOf($id));

        $this->assertSame(302, $r->getStatusCode());
        $this->assertSame(__('dashboard.password_reset.sent'), session('status'));
    }

    // ---- the link

    public function test_the_link_is_built_from_the_sites_own_address_not_the_host_header(): void
    {
        $this->mail(self::GOOD);
        $id = $this->account();

        $this->ask($this->emailOf($id), 'admin', ['HTTP_HOST' => 'evil.example.test']);

        $links = $this->sentLinks();
        $this->assertCount(1, $links);
        $this->tokenOf($links[0]);   // asserts the https://panel.example.test/... shape
    }

    public function test_the_token_is_not_stored_raw_and_has_a_short_life(): void
    {
        $this->mail(self::GOOD);
        $token = $this->askAndTake($this->account());

        $rows = DB::table('auth_email_codes')->where('purpose', PanelPasswordReset::PURPOSE)->get();
        $this->assertCount(1, $rows);
        $this->assertStringNotContainsString($token, json_encode($rows));
        $this->assertSame(64, strlen($rows[0]->code_hash));
        $this->assertEqualsWithDelta(PanelPasswordReset::LINK_MINUTES * 60, strtotime($rows[0]->expires_at) - time(), 5);
    }

    public function test_the_link_opens_the_new_password_page_without_putting_the_token_in_a_referer(): void
    {
        $this->mail(self::GOOD);
        $token = $this->askAndTake($this->account());

        $page = $this->get(admin_url('password/reset/' . $token));
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $page->assertOk()
            ->assertSee('<meta name="referrer" content="no-referrer">', false)
            ->assertSee('name="password_confirmation"', false)
            ->assertSee('name="token" value="' . $token . '"', false);
    }

    public function test_a_wrong_link_goes_back_to_the_form_with_one_message(): void
    {
        $this->mail(self::GOOD);

        $this->get(admin_url('password/reset/' . str_repeat('a', 64)))->assertRedirect(admin_url('password/forgot'))
            ->assertSessionHasErrors(['email' => __('dashboard.password_reset.invalid_link')]);
        $this->get(admin_url('password/reset/not-a-token'))->assertNotFound();
    }

    public function test_an_expired_link_changes_nothing(): void
    {
        $this->mail(self::GOOD);
        $id = $this->account();
        $token = $this->askAndTake($id);
        DB::table('auth_email_codes')->where('purpose', PanelPasswordReset::PURPOSE)->update(['expires_at' => now()->subMinute()]);

        $this->get(admin_url('password/reset/' . $token))->assertRedirect(admin_url('password/forgot'));
        $this->newPassword($token)->assertRedirect(admin_url('password/forgot'))->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('old-password-1', $this->passwordHashOf($id)));
    }

    // ---- the change

    public function test_the_new_password_is_set_and_the_old_one_stops_working(): void
    {
        $this->mail(self::GOOD);
        $id = $this->account();
        $token = $this->askAndTake($id);

        $this->newPassword($token)->assertRedirect('/admin/login')->assertSessionHas('success', __('dashboard.password_reset.done'));

        $this->assertTrue(Hash::check('brand-new-pass-9', $this->passwordHashOf($id)));
        $this->assertFalse(Hash::check('old-password-1', $this->passwordHashOf($id)));
    }

    public function test_the_link_works_once(): void
    {
        $this->mail(self::GOOD);
        $id = $this->account();
        $token = $this->askAndTake($id);

        $this->newPassword($token, 'brand-new-pass-9')->assertRedirect('/admin/login');
        $this->newPassword($token, 'another-pass-77')->assertRedirect(admin_url('password/forgot'))->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('brand-new-pass-9', $this->passwordHashOf($id)));
        $this->get(admin_url('password/reset/' . $token))->assertRedirect(admin_url('password/forgot'));
    }

    public function test_a_newer_link_retires_the_older_one(): void
    {
        $this->mail(self::GOOD);
        $id = $this->account();
        $first = $this->askAndTake($id);
        Cache::flush();
        $second = $this->askAndTake($id);

        $this->newPassword($first)->assertSessionHasErrors('email');
        $this->newPassword($second)->assertRedirect('/admin/login');
    }

    public function test_a_confirmation_that_differs_or_a_short_password_changes_nothing_and_keeps_the_link(): void
    {
        $this->mail(self::GOOD);
        $id = $this->account();
        $token = $this->askAndTake($id);

        $this->newPassword($token, 'brand-new-pass-9', 'different-pass-9')->assertSessionHasErrors('password');
        $this->newPassword($token, 'short', 'short')->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('old-password-1', $this->passwordHashOf($id)));
        $this->assertNotNull(app(EmailCodes::class)->peekLink(PanelPasswordReset::PURPOSE, $token), 'the link survives a refused form');
    }

    public function test_every_session_and_the_remember_cookie_of_the_account_end_with_the_change(): void
    {
        $this->mail(self::GOOD);
        $id = $this->account();
        $bystander = $this->account();
        DB::table('admin_users')->where('id', $id)->update(['remember_token' => 'remember-me-token']);
        foreach ([$id, $id, $bystander] as $n => $uid) {
            DB::table('sessions')->insert(['id' => 'qa-sess-' . $id . '-' . $n, 'user_id' => $uid, 'ip_address' => '127.0.0.1', 'user_agent' => 'qa', 'payload' => 'x', 'last_activity' => time()]);
        }
        // a session of the account on a driver that has no sessions table (redis): it is bound to a digest of the password hash
        $store = app('session.store');
        $store->start();
        PanelSessionBinding::rebind($id, $store);
        $this->assertTrue(PanelSessionBinding::holds($store, Admin::find($id)));

        $token = $this->askAndTake($id);
        $this->newPassword($token)->assertRedirect('/admin/login');

        $this->assertSame(0, DB::table('sessions')->where('user_id', $id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $bystander)->count(), 'another account is not touched');
        $this->assertNull(DB::table('admin_users')->where('id', $id)->value('remember_token'));
        $this->assertFalse(PanelSessionBinding::holds($store, Admin::find($id)), 'a session of the old password no longer matches');
    }

    public function test_a_link_does_not_outlive_a_change_of_the_account_it_was_issued_for(): void
    {
        $this->mail(self::GOOD);
        $id = $this->account();
        $original = $this->emailOf($id);
        $token = $this->askAndTake($id);

        DB::table('admin_users')->where('id', $id)->update(['email' => 'moved-' . uniqid() . '@example.test']);
        $this->newPassword($token)->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('old-password-1', $this->passwordHashOf($id)));
        $this->assertNotNull(app(EmailCodes::class)->peekLink(PanelPasswordReset::PURPOSE, $token), 'a refused write gives the link back');

        DB::table('admin_users')->where('id', $id)->update(['email' => $original, 'type' => 'region_qa']);
        $this->newPassword($token)->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('old-password-1', $this->passwordHashOf($id)));
    }

    public function test_a_deleted_account_gets_no_link(): void
    {
        $this->mail(self::GOOD);
        $id = $this->account();
        DB::table('admin_users')->where('id', $id)->update(['deleted_at' => now()]);

        $this->ask($this->emailOf($id));

        Mail::assertNothingSent();
    }

    // ---- limits

    public function test_one_address_gets_a_limited_number_of_links_an_hour_and_the_answer_does_not_change(): void
    {
        $this->mail(self::GOOD);
        $id = $this->account();
        $this->withoutMiddleware(\App\Http\Middleware\ThrottlePortalRecovery::class);   // this is the service's own ceiling

        $statuses = [];
        for ($i = 0; $i < PanelPasswordReset::SENDS_PER_HOUR_PER_EMAIL + 3; $i++) {
            $statuses[] = $this->ask($this->emailOf($id))->getStatusCode();
        }

        $this->assertCount(PanelPasswordReset::SENDS_PER_HOUR_PER_EMAIL, $this->sentLinks());
        $this->assertSame([302], array_values(array_unique($statuses)));
    }

    public function test_the_route_throttle_refuses_a_flood_from_one_address(): void
    {
        $this->mail(self::GOOD);
        $id = $this->account();

        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $codes[] = $this->ask($this->emailOf($id))->getStatusCode();
        }

        $this->assertContains(429, $codes);
        $this->assertLessThanOrEqual(5, count($this->sentLinks()));
    }

    // ---- the panels that sign in through AuthPortalTrait

    public function test_a_portal_account_recovers_through_the_trait_and_only_from_its_own_portal(): void
    {
        $this->mail(self::GOOD);
        AuthenticateWeb::registerPortal('qaportal', ['segment' => 'qaportal', 'login' => 'qaportal/login', 'types' => ['qa_portal', 'qa_portal_sub'], 'home' => '/qaportal', 'message' => 'x']);
        Route::middleware('web')->post('/qaportal/send-recovery-code', [PanelResetQaPortalController::class, 'sendRecoveryCode']);
        $mine = $this->account('qa_portal');
        $staff = $this->account('employee');

        $a = $this->postJson('/qaportal/send-recovery-code', ['email' => $this->emailOf($mine)]);
        $b = $this->postJson('/qaportal/send-recovery-code', ['email' => $this->emailOf($staff)]);
        $c = $this->postJson('/qaportal/send-recovery-code', ['email' => 'nobody@example.test']);

        $this->assertSame($a->getContent(), $b->getContent());
        $this->assertSame($a->getContent(), $c->getContent());
        $this->assertCount(1, $this->sentLinks());

        // the link finishes on the portal's own sign-in page; the staff account was never offered one by this door
        $this->newPassword($this->tokenOf($this->sentLinks()[0]))->assertRedirect('/qaportal/login');
        $this->assertTrue(Hash::check('brand-new-pass-9', $this->passwordHashOf($mine)));
        $this->assertFalse(Hash::check('brand-new-pass-9', $this->passwordHashOf($staff)));

        AuthenticateWeb::flushRegisteredPortals();
    }

    public function test_the_phone_channel_keeps_working_when_the_mail_does_not_deliver(): void
    {
        OtpChannels::flush();
        $log = new \ArrayObject();
        OtpChannels::register('qa', new class($log) implements OtpChannel {
            public function __construct(private \ArrayObject $log)
            {
            }

            public function send(string $phone, string $code): void
            {
                $this->log[] = $phone;
            }

            public function configured(): bool
            {
                return true;
            }
        });
        AuthenticateWeb::registerPortal('qaportal', ['segment' => 'qaportal', 'login' => 'qaportal/login', 'types' => ['qa_portal'], 'home' => '/qaportal', 'message' => 'x']);
        Route::middleware('web')->post('/qaportal/send-recovery-code', [PanelResetQaPortalController::class, 'sendRecoveryCode']);
        $id = $this->account('qa_portal');
        DB::table('admin_users')->where('id', $id)->update(['phone_code' => '+20', 'phone' => '1012345678']);

        $this->postJson('/qaportal/send-recovery-code', ['email' => $this->emailOf($id)])->assertOk();

        $this->assertSame(['+201012345678'], $log->getArrayCopy());
        Mail::assertNothingSent();
        OtpChannels::flush();
        AuthenticateWeb::flushRegisteredPortals();
    }
}

/** the smallest portal login controller that uses the shared trait: what a feature's own portal does */
class PanelResetQaPortalController extends Controller
{
    use AuthenticatesPanelStaff;
    use AuthPortalTrait;

    protected function passwordView(): string { return 'panel.password'; }

    protected function allowedAccountTypes(): array { return ['qa_portal', 'qa_portal_sub']; }

    protected function accountType(): string { return 'qa_portal'; }

    protected function pwResetSessionKey(): string { return 'qa_pw_reset'; }

    protected function ownAccountType(): string { return 'qa_portal'; }

    protected function subAccountType(): ?string { return 'qa_portal_sub'; }

    protected function homeRouteName(): string { return 'qa.home'; }

    protected function redirectSubManager($user, Request $request) { return redirect('/qaportal'); }

    protected function portalUrl(string $path = ''): string { return url('/qaportal/' . ltrim($path, '/')); }

    protected function ownLoginPathSegment(): string { return 'qaportal'; }

    protected function portalRootUrl(): string { return url('/qaportal'); }

    protected function loginView(): string { return 'panel.login'; }

    protected function logoutFallbackUrl(): string { return url('/qaportal/login'); }
}
