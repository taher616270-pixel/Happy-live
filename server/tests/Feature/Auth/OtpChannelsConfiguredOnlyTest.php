<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Admin\Controllers\Concerns\AuthenticatesPanelStaff;
use App\Admin\Controllers\Concerns\AuthPortalTrait;
use App\Http\Middleware\AuthenticateWeb;
use App\Support\Otp\OtpChannel;
use App\Support\Otp\OtpChannels;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A messaging channel registers as soon as its feature is installed, set up or not. Recovery by code must offer and use only a
 * channel that can really deliver: the unauthenticated preview must not confirm an e-mail or show a number for a code that cannot
 * be sent, and the send must not say "sent" for a code nobody generated.
 */
final class OtpChannelsConfiguredOnlyTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        OtpChannels::flush();
        AuthenticateWeb::registerPortal('qaotp', ['segment' => 'qaotp', 'login' => 'qaotp/login', 'types' => ['qa_otp'], 'home' => '/qaotp', 'message' => 'x']);
        Route::middleware('web')->post('/qaotp/send-recovery-code', [OtpQaPortalController::class, 'sendRecoveryCode']);
        Route::middleware('web')->post('/qaotp/send-recovery-code-preview', [OtpQaPortalController::class, 'send_recovery_code_preview']);
    }

    protected function tearDown(): void
    {
        OtpChannels::flush();
        AuthenticateWeb::flushRegisteredPortals();
        parent::tearDown();
    }

    private function channel(bool $configured, ?\ArrayObject $log = null): OtpChannel
    {
        return new class($configured, $log ?? new \ArrayObject()) implements OtpChannel {
            public function __construct(private bool $configured, private \ArrayObject $log)
            {
            }

            public function send(string $phone, string $code): void
            {
                $this->log[] = $phone;
            }

            public function configured(): bool
            {
                return $this->configured;
            }
        };
    }

    /** @return array{0: string, 1: string} email and the number as stored */
    private function accountWithPhone(): array
    {
        $email = 'otp-' . uniqid() . '@example.test';
        DB::table('admin_users')->insert([
            'email' => $email, 'password' => Hash::make('old-password-1'), 'name' => 'QA Otp', 'type' => 'qa_otp',
            'phone_code' => '+20', 'phone' => '1012345678', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$email, '+201012345678'];
    }

    private function preview(string $email)
    {
        return $this->postJson('/qaotp/send-recovery-code-preview', ['email' => $email, 'type' => 'qa_otp']);
    }

    public function test_the_registry_offers_only_a_channel_that_is_set_up(): void
    {
        $this->assertNull(OtpChannels::first());
        $this->assertFalse(OtpChannels::any());

        OtpChannels::register('whatsapp', $this->channel(false));
        $this->assertSame(['whatsapp'], OtpChannels::names(), 'registered');
        $this->assertNull(OtpChannels::first());
        $this->assertFalse(OtpChannels::any());

        $ready = $this->channel(true);
        OtpChannels::register('sms', $ready);
        $this->assertSame($ready, OtpChannels::first(), 'the one that can deliver, not the first registered');
        $this->assertTrue(OtpChannels::any());
    }

    public function test_the_preview_without_a_set_up_channel_confirms_nothing_and_shows_no_number(): void
    {
        [$email] = $this->accountWithPhone();

        foreach ([null, $this->channel(false)] as $channel) {
            OtpChannels::flush();
            if ($channel !== null) {
                OtpChannels::register('whatsapp', $channel);
            }
            $r = $this->preview($email)->assertOk();
            $this->assertFalse($r->json('status'));
            $this->assertArrayNotHasKey('masked_number', $r->json());
            $this->assertStringNotContainsString('1012', $r->getContent());
        }
    }

    public function test_the_preview_with_a_set_up_channel_works(): void
    {
        [$email] = $this->accountWithPhone();
        OtpChannels::register('whatsapp', $this->channel(false));
        OtpChannels::register('sms', $this->channel(true));

        $r = $this->preview($email)->assertOk();

        $this->assertTrue($r->json('status'));
        $this->assertSame('+2010123***', $r->json('masked_number'));
    }

    public function test_the_send_uses_a_set_up_channel_only_and_a_refusal_looks_like_a_send(): void
    {
        [$email, $phone] = $this->accountWithPhone();

        $off = new \ArrayObject();
        OtpChannels::register('whatsapp', $this->channel(false, $off));
        $refused = $this->postJson('/qaotp/send-recovery-code', ['email' => $email])->assertOk();
        $this->assertSame([], $off->getArrayCopy(), 'nothing is handed to a channel that is not set up');

        OtpChannels::flush();
        $on = new \ArrayObject();
        OtpChannels::register('whatsapp', $this->channel(false, $off));
        OtpChannels::register('sms', $this->channel(true, $on));
        $sent = $this->postJson('/qaotp/send-recovery-code', ['email' => $email])->assertOk();

        $this->assertSame([$phone], $on->getArrayCopy());
        $this->assertSame([], $off->getArrayCopy());
        $this->assertSame($refused->json(), $sent->json(), 'the answer is the same either way');
    }
}

class OtpQaPortalController extends Controller
{
    use AuthenticatesPanelStaff;
    use AuthPortalTrait;

    protected function passwordView(): string { return 'panel.password'; }

    protected function allowedAccountTypes(): array { return ['qa_otp', 'qa_otp_sub']; }

    protected function accountType(): string { return 'qa_otp'; }

    protected function pwResetSessionKey(): string { return 'qa_otp_reset'; }

    protected function ownAccountType(): string { return 'qa_otp'; }

    protected function subAccountType(): ?string { return 'qa_otp_sub'; }

    protected function homeRouteName(): string { return 'qa.otp.home'; }

    protected function redirectSubManager($user, Request $request) { return redirect('/qaotp'); }

    protected function portalUrl(string $path = ''): string { return url('/qaotp/' . ltrim($path, '/')); }

    protected function ownLoginPathSegment(): string { return 'qaotp'; }

    protected function portalRootUrl(): string { return url('/qaotp'); }

    protected function loginView(): string { return 'panel.login'; }

    protected function logoutFallbackUrl(): string { return url('/qaotp/login'); }
}
