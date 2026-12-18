<?php

namespace App\Services\Otp;

use Exception;
use Carbon\Carbon;
use App\Models\Code;
use App\Support\Otp\OtpChannel;
use Nette\Schema\ValidationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;


class OtpCodes
{
    /**
     * Wrong-code attempts allowed against a single phone-only OTP (the app's) before it is burned and
     * the caller is forced to request a new one. Enforced SERVER-SIDE per phone
     * so IP rotation cannot brute-force a code within its validity window.
     */
    public const MAX_VERIFY_ATTEMPTS = 5;

    /** How long a code issued FOR AN ACCOUNT (a panel password recovery) stays valid. The app's phone-only codes keep their hour. */
    public const ACCOUNT_CODE_MINUTES = 10;

    /**
     * A panel recovery code belongs to an account, and an account's owner must not be locked out by a stranger who merely knows the
     * e-mail. So what a stranger can spend is bound to (account + his own address); the account as a whole has higher ceilings:
     *  - guesses: 5 per code per address; the code is burnt after 30 wrong guesses from all addresses together (alert at 15);
     *  - sends: 10 a day and 2 minutes between them per address; 40 a day for the account as a whole.
     */
    public const GUESSES_PER_ADDRESS = 5;
    public const GUESSES_OVERALL = 30;
    public const GUESSES_ALERT = 15;
    public const SENDS_PER_DAY_PER_ADDRESS = 10;
    public const SENDS_PER_DAY_PER_ACCOUNT = 40;
    public const SEND_SPACING_SECONDS = 120;

    /**
     * @param string|null $accountId the admin_users id a panel recovery is for; null for the app's phone-only codes
     * @param string|null $source    the caller's address (the account's sends are limited per address)
     * @param OtpChannel $channel   the delivery channel a feature registered (OtpChannels)
     * @throws ValidationException
     */
    public function sendOtpMessage(OtpChannel $channel, string $phone, ?string $accountId = null, ?string $source = null)
    {
        if ($accountId === null) {
            $this->assertCanSend($phone);
        } else {
            $this->assertAccountCanSend($accountId, (string) $source);
        }

        $otp     = $this->generateOtp($phone, $accountId);
        //
        $message = $otp->code;
        $channel->send($phone, (string) $message);
    }

    /**
     * Shared OTP rate limit (10/day + 2 minutes between attempts) — so every
     * server-side OTP provider enforces the exact same limits.
     *
     * @throws Exception
     */
    public function assertCanSend(string $phone): void
    {
        $data = $this->getCodeInfo($phone);

        if ($data?->count >= 10) {
            throw new \Exception(__('you spend all chances'));
        } else if (Carbon::createFromTimeString($data?->created_at ?? now()->copy()->subDay()->toDateTimeString())->addMinutes(2) > now()) {
            throw new Exception(__('wait-2-minutes'));
        }
    }

    /**
     * The send limits of an account's recovery, per (account + address) with a higher ceiling for the account. Each is a counter taken
     * with one atomic increment (RateLimiter::hit) BEFORE the answer is decided, so parallel requests cannot all slip under it.
     *
     * @throws Exception
     */
    public function assertAccountCanSend(string $accountId, string $source): void
    {
        if (RateLimiter::hit("otp-send-wait|{$accountId}|{$source}", self::SEND_SPACING_SECONDS) > 1) {
            throw new Exception(__('wait-2-minutes'));
        }
        if (RateLimiter::hit("otp-send-day|{$accountId}|{$source}", 86400) > self::SENDS_PER_DAY_PER_ADDRESS) {
            throw new Exception(__('you spend all chances'));
        }
        if (RateLimiter::hit("otp-send-account|{$accountId}", 86400) > self::SENDS_PER_DAY_PER_ACCOUNT) {
            Log::error('otp: an account reached its daily ceiling of recovery codes', ['account_id' => $accountId]);
            throw new Exception(__('you spend all chances'));
        }
    }

    /**
     * @return Model(['phone', 'created_at', 'count'])
     * */
    public function getCodeInfo(string $phone)
    {
        return Code::query()->selectRaw('phone, max(created_at) as created_at, count(code) as count')->where('phone', $phone)->whereBetween('created_at', \App\Support\Boundaries::window())->groupBy('phone')->first();
    }

    /**
     * $accountId ties the code to ONE account (the codes.aid column, an admin_users id): a code issued for an account
     * verifies for that account only, even when several accounts share the phone number, and a phone-only code (the
     * app's) never verifies for an account or the other way round.
     */
    public function generateOtp(string $phone, ?string $accountId = null)
    {
        // Logically invalidate any still-valid code for this phone instead of
        // hard-deleting the row: the day's rows must survive so getCodeInfo can
        // count them for the 10/day cap. Only the freshly inserted code
        // stays verifiable, so an older code can never be replayed.
        Code::where('phone', $phone)->where('aid', $accountId)->where('used', false)->update(['used' => true]);

        $otp = new Code();
        $otp->phone = $phone;
        $otp->aid = $accountId;
        // a panel recovery code is 8 digits (an account's code can be guessed at from several addresses); a phone-only app code keeps 6
        $otp->code = $accountId === null ? random_int(100000, 999999) : random_int(10000000, 99999999);
        $otp->save();
        return $otp;
    }

    /**
     * Verify a code against the phone's newest still-valid OTP. Every guess first takes an atomic per-(code + caller's address)
     * hit: after GUESSES_PER_ADDRESS from one address that address is refused for this code without touching it. Every wrong
     * guess also increments a SERVER-SIDE per-code counter; once GUESSES_OVERALL wrong guesses have come in (from all addresses
     * together) the code is burned (used=true) and the caller must request a new one. So a stranger who only knows the number
     * cannot burn the owner's code, and IP rotation still ends at the overall ceiling. Only the latest unused code within its
     * validity window is ever considered valid, so invalidated/older codes always fail.
     *
     * The increment-and-burn is ONE conditional UPDATE: parallel guesses cannot read the same counter and all pass.
     * (A panel recovery uses redeem(), which also spends the code atomically.)
     */
    public function isValidate(string $phone, string $code, ?string $accountId = null, ?string $source = null): bool
    {
        $otp = $this->latestUsable($phone, $accountId);

        if (!$otp) {
            return false;
        }

        // taken first by an atomic increment, per (code + the caller's address): a stranger's guesses end at his own address's
        // limit and never touch the owner's code, which only GUESSES_OVERALL wrong guesses from everywhere burn
        $source ??= (string) (request()->ip() ?? '');
        if (RateLimiter::hit("otp-guess|{$otp->id}|{$source}", self::ACCOUNT_CODE_MINUTES * 60) > self::GUESSES_PER_ADDRESS) {
            return false;
        }

        if (hash_equals((string) $otp->code, (string) $code)) {
            return true;
        }

        $this->countWrongGuess($otp->id, self::GUESSES_OVERALL);

        return false;
    }

    /**
     * A panel recovery: check the code of THIS account and spend it in one step. True for exactly one caller: the spend is a
     * conditional UPDATE (used = 0, not burnt) and only the request that changed the row proceeds, so two parallel correct
     * submissions cannot both pass.
     *
     * Wrong guesses are counted against (this code + the caller's address): after GUESSES_PER_ADDRESS from one address that
     * address is refused for this code, without touching the code, so a stranger cannot burn the owner's code. The code as a
     * whole is burnt only after GUESSES_OVERALL wrong guesses from everywhere (an alert is logged well before).
     */
    public function redeem(string $phone, string $code, string $accountId, string $source): bool
    {
        $otp = $this->latestUsable($phone, $accountId);
        if (!$otp) {
            return false;
        }

        // taken first, by an atomic increment: the sixth guess of one address is refused whatever the others are doing
        if (RateLimiter::hit("otp-guess|{$otp->id}|{$source}", self::ACCOUNT_CODE_MINUTES * 60) > self::GUESSES_PER_ADDRESS) {
            return false;
        }

        if (hash_equals((string) $otp->code, $code)) {
            return Code::where('id', $otp->id)
                ->where('used', false)
                ->where('attempts', '<', self::GUESSES_OVERALL)
                ->update(['used' => true]) === 1;
        }

        $attempts = $this->countWrongGuess($otp->id, self::GUESSES_OVERALL);
        if ($attempts === self::GUESSES_ALERT) {
            Log::error('otp: many wrong recovery guesses on one code, from several addresses', ['account_id' => $accountId, 'attempts' => $attempts]);
        }

        return false;
    }

    private function latestUsable(string $phone, ?string $accountId): ?Code
    {
        return Code::query()
            ->where('phone', $phone)
            ->where('aid', $accountId)
            ->where('used', false)
            ->where('created_at', '>', $accountId === null ? Carbon::now()->subHours()->toDate() : Carbon::now()->subMinutes(self::ACCOUNT_CODE_MINUTES)->toDate())
            ->latest('id')
            ->first();
    }

    /**
     * One wrong guess, counted and (at $burnAt) burnt in ONE statement; the new count is returned, or null when the code was
     * already burnt or spent. MySQL evaluates the assignments left to right, so `used` sees the incremented counter.
     */
    private function countWrongGuess(int $codeId, int $burnAt): ?int
    {
        $changed = DB::update(
            'UPDATE codes SET attempts = attempts + 1, used = IF(attempts >= ?, 1, 0) WHERE id = ? AND used = 0',
            [$burnAt, $codeId]
        );

        return $changed === 1 ? (int) Code::where('id', $codeId)->value('attempts') : null;
    }

    public function resetCodes(string $phone)
    {
        return Code::where('phone', $phone)->delete();
    }

    /**
     * A code that did its job is spent: marked used, the row kept (deleting it would also reset the day's count the
     * 10-a-day cap reads, and hand whoever just recovered an account a fresh allowance of codes).
     */
    public function consume(string $phone, ?string $accountId = null): int
    {
        return Code::where('phone', $phone)->where('aid', $accountId)->where('used', false)->update(['used' => true]);
    }
}
