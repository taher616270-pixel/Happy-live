<?php

declare(strict_types=1);

namespace App\Services\Auth;

use Illuminate\Support\Facades\DB;

/**
 * One-time email codes (register, reset). Only an HMAC of the code is stored; a code lives TTL_MINUTES and survives
 * MAX_ATTEMPTS wrong tries; issuing a new one for the same email and purpose retires the older ones.
 */
class EmailCodes
{
    public const PURPOSE_REGISTER = 'register';

    public const PURPOSE_RESET = 'reset';

    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    /** @param array<string, mixed>|null $payload kept with the row (never the plain password) */
    public function issue(string $email, string $purpose, ?array $payload = null): string
    {
        $email = self::normalize($email);

        // rows past their day hold nothing worth keeping (a pending sign-up's payload is the point)
        DB::table('auth_email_codes')->where('expires_at', '<', now()->subDay())->delete();
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        DB::table('auth_email_codes')->where('email', $email)->where('purpose', $purpose)->whereNull('consumed_at')
            ->update(['consumed_at' => now(), 'payload' => null, 'updated_at' => now()]);

        DB::table('auth_email_codes')->insert([
            'email' => $email,
            'purpose' => $purpose,
            'code_hash' => $this->hash($email, $purpose, $code),
            'payload' => $payload === null ? null : json_encode($payload),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $code;
    }

    /**
     * @return array{id:int,payload:array<string,mixed>}|null the matching live row, or null (wrong, expired, used, or locked out)
     */
    public function verify(string $email, string $purpose, string $code): ?array
    {
        $email = self::normalize($email);

        $row = DB::table('auth_email_codes')
            ->where('email', $email)->where('purpose', $purpose)
            ->whereNull('consumed_at')->where('expires_at', '>', now())
            ->orderByDesc('id')->first();

        if ($row === null) {
            return null;
        }

        // count the try BEFORE comparing, in one conditional UPDATE: parallel requests cannot all pass a read-then-compare check,
        // so MAX_ATTEMPTS is a hard limit however many requests (or source addresses) arrive together
        $counted = DB::table('auth_email_codes')->where('id', $row->id)->where('attempts', '<', self::MAX_ATTEMPTS)->increment('attempts');
        if ($counted !== 1) {
            return null;
        }

        if (! hash_equals((string) $row->code_hash, $this->hash($email, $purpose, $code))) {
            return null;
        }

        return ['id' => (int) $row->id, 'payload' => $row->payload === null ? [] : (array) json_decode((string) $row->payload, true)];
    }

    /**
     * Claims the code: true for exactly one caller. Two requests carrying the same right code at the same moment cannot both
     * go on to create the account / change the password; the pending sign-up's hashed password goes with the claim.
     */
    public function consume(int $id): bool
    {
        return DB::table('auth_email_codes')->where('id', $id)->whereNull('consumed_at')
            ->update(['consumed_at' => now(), 'payload' => null, 'updated_at' => now()]) === 1;
    }

    /**
     * A one-time LINK token instead of a short code: 256 random bits, so there is nothing to guess and nothing to count (a stranger
     * cannot burn the owner's link with wrong tries). Only an HMAC of the token is stored. Issuing a new one for the same email and
     * purpose retires the older ones.
     *
     * @param array<string, mixed> $payload kept with the row until the link is claimed
     */
    public function issueLink(string $email, string $purpose, array $payload, int $minutes): string
    {
        $email = self::normalize($email);

        DB::table('auth_email_codes')->where('expires_at', '<', now()->subDay())->delete();
        DB::table('auth_email_codes')->where('email', $email)->where('purpose', $purpose)->whereNull('consumed_at')
            ->update(['consumed_at' => now(), 'payload' => null, 'updated_at' => now()]);

        $token = bin2hex(random_bytes(32));
        DB::table('auth_email_codes')->insert([
            'email' => $email,
            'purpose' => $purpose,
            'code_hash' => $this->linkHash($purpose, $token),
            'payload' => json_encode($payload),
            'expires_at' => now()->addMinutes($minutes),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $token;
    }

    /** @return array{id:int,email:string,payload:array<string,mixed>}|null the live row of this link token (nothing is spent), or null */
    public function peekLink(string $purpose, string $token): ?array
    {
        $row = DB::table('auth_email_codes')
            ->where('code_hash', $this->linkHash($purpose, $token))->where('purpose', $purpose)
            ->whereNull('consumed_at')->where('expires_at', '>', now())
            ->first();

        return $row === null ? null : ['id' => (int) $row->id, 'email' => (string) $row->email, 'payload' => (array) json_decode((string) $row->payload, true)];
    }

    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    private function linkHash(string $purpose, string $token): string
    {
        return hash_hmac('sha256', 'link|' . $purpose . '|' . $token, (string) config('app.key'));
    }

    private function hash(string $email, string $purpose, string $code): string
    {
        return hash_hmac('sha256', $email . '|' . $purpose . '|' . $code, (string) config('app.key'));
    }
}
