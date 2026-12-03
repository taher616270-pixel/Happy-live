<?php

declare(strict_types=1);

namespace Tests\Feature\Otp;

use App\Models\Code;
use App\Services\Otp\OtpCodes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A code is burnt by the OVERALL ceiling: GUESSES_OVERALL (30) wrong guesses from all addresses together. Each address has only 5 guesses of its own
 * (GUESSES_PER_ADDRESS), so reaching the ceiling takes guesses from many addresses: this is the part that stops a stranger who rotates his address.
 * The numbers are written out here on purpose (a test that reads the constant follows whatever it is changed to). Nothing held the number: 29 wrong guesses leave the code alive for its owner, the 30th burns it and a right code after that is refused, and the alert
 * is written once, at the 15th, before the burn.
 */
class OtpCodesOverallGuessCeilingTest extends TestCase
{
    use DatabaseTransactions;

    private const ACCOUNT = '987654';

    private const PHONE = 'qa-otp-ceiling@example.test';

    private OtpCodes $otp;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->otp = new OtpCodes();
    }

    /** the two ways a code is guessed at: a panel recovery (redeem, bound to an account) and the app's phone-only code (isValidate) */
    public static function ways(): array
    {
        return ['a panel recovery (redeem)' => ['redeem'], 'the app phone-only code (isValidate)' => ['isValidate']];
    }

    /** a code of its own kind, and the right answer of the way chosen from an address of its own */
    private function issue(string $way): Code
    {
        return $this->otp->generateOtp(self::PHONE, $way === 'redeem' ? self::ACCOUNT : null);
    }

    private function guess(string $way, string $code, string $address): bool
    {
        return $way === 'redeem'
            ? $this->otp->redeem(self::PHONE, $code, self::ACCOUNT, $address)
            : $this->otp->isValidate(self::PHONE, $code, null, $address);
    }

    /** n wrong guesses, each from an address that has not guessed before */
    private function wrongGuesses(string $way, Code $code, int $n, int $from = 1): void
    {
        $wrong = $code->code === '1' ? '2' : '1';
        for ($i = $from; $i < $from + $n; $i++) {
            $this->assertFalse($this->guess($way, $wrong, '10.0.0.' . $i), 'wrong guess ' . $i . ' was accepted');
        }
    }

    #[DataProvider('ways')]
    public function test_29_wrong_guesses_from_different_addresses_leave_the_code_alive_for_its_owner(string $way): void
    {
        Log::spy();
        $code = $this->issue($way);

        $this->wrongGuesses($way, $code, 29);

        $fresh = Code::findOrFail($code->id);
        $this->assertSame(29, (int) $fresh->attempts);
        $this->assertFalse((bool) $fresh->used, 'the code is not burnt by 29 wrong guesses');
        $this->assertTrue($this->guess($way, (string) $code->code, '192.168.1.1'), 'the owner, from his own address, still gets in');
    }

    #[DataProvider('ways')]
    public function test_the_30th_wrong_guess_burns_the_code_and_a_right_code_after_it_is_refused(string $way): void
    {
        $code = $this->issue($way);

        $this->wrongGuesses($way, $code, 30);

        $fresh = Code::findOrFail($code->id);
        $this->assertSame(30, (int) $fresh->attempts);
        $this->assertTrue((bool) $fresh->used, 'the code is burnt by the 30th wrong guess');
        $this->assertFalse($this->guess($way, (string) $code->code, '192.168.1.1'), 'the right code is refused once it is burnt, from a clean address');
    }

    public function test_the_alert_of_a_recovery_is_written_once_at_the_15th_wrong_guess_and_before_the_burn(): void
    {
        Log::spy();
        $code = $this->issue('redeem');
        $message = 'otp: many wrong recovery guesses on one code, from several addresses';

        $this->wrongGuesses('redeem', $code, 14);
        Log::shouldNotHaveReceived('error', [$message, \Mockery::any()]);

        $this->wrongGuesses('redeem', $code, 1, 15);
        Log::shouldHaveReceived('error')->with($message, ['account_id' => self::ACCOUNT, 'attempts' => 15])->once();
        $this->assertFalse((bool) Code::findOrFail($code->id)->used, 'the alert comes while the code is alive');

        $this->wrongGuesses('redeem', $code, 15, 16);
        Log::shouldHaveReceived('error')->with($message, \Mockery::any())->once();
        $this->assertTrue((bool) Code::findOrFail($code->id)->used);
    }

    public function test_one_address_alone_never_reaches_the_ceiling(): void
    {
        $code = $this->issue('redeem');

        for ($i = 0; $i < 35; $i++) {
            $this->otp->redeem(self::PHONE, '0', self::ACCOUNT, '10.9.9.9');
        }

        $fresh = Code::findOrFail($code->id);
        $this->assertSame(5, (int) $fresh->attempts, 'a stranger from one address is stopped at his own 5 and counts no more');
        $this->assertFalse((bool) $fresh->used, 'and cannot burn the owner code');
    }
}
