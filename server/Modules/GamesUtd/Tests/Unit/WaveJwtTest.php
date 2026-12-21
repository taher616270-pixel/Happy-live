<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Unit;

use Modules\GamesUtd\Support\Wave\WaveJwt;
use PHPUnit\Framework\TestCase;

/**
 * The token check never trusts the token: a changed header, payload or signature, a wrong audience and a past end are
 * all refused.
 */
final class WaveJwtTest extends TestCase
{
    private const SECRET = 'unit-secret-0123456789abcdef0123456789abcdef';
    private const NOW = 1_800_000_000;

    private function claims(array $override = []): array
    {
        return array_merge(['sub' => '77', 'aud' => 'wave', 'exp' => self::NOW + 60, 'jti' => str_repeat('a', 32)], $override);
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    public function test_a_whole_token_is_read_and_returns_its_claims(): void
    {
        $claims = WaveJwt::verify(WaveJwt::sign($this->claims(), self::SECRET), self::SECRET, self::NOW);
        $this->assertSame('77', $claims['sub']);
    }

    public function test_the_end_is_exclusive_one_second_before_passes_and_the_second_itself_does_not(): void
    {
        $token = WaveJwt::sign($this->claims(['exp' => self::NOW + 10]), self::SECRET);
        $this->assertNotNull(WaveJwt::verify($token, self::SECRET, self::NOW + 9));
        $this->assertNull(WaveJwt::verify($token, self::SECRET, self::NOW + 10));
    }

    public function test_another_secret_a_swapped_payload_and_a_cut_signature_are_refused(): void
    {
        $token = WaveJwt::sign($this->claims(), self::SECRET);
        $this->assertNull(WaveJwt::verify($token, 'another-secret-another-secret-another', self::NOW));

        [$h, , $s] = explode('.', $token);
        $swapped = $h . '.' . self::b64((string) json_encode($this->claims(['sub' => '78']))) . '.' . $s;
        $this->assertNull(WaveJwt::verify($swapped, self::SECRET, self::NOW), 'a payload for another player with the old signature');

        $this->assertNull(WaveJwt::verify(substr($token, 0, -2), self::SECRET, self::NOW));
        $this->assertNull(WaveJwt::verify($token . 'x', self::SECRET, self::NOW));
    }

    public function test_alg_none_and_another_algorithm_are_refused_even_with_a_matching_shape(): void
    {
        foreach (['none', 'HS512', 'hs256'] as $alg) {
            $h = self::b64((string) json_encode(['typ' => 'JWT', 'alg' => $alg]));
            $p = self::b64((string) json_encode($this->claims()));
            $sig = $alg === 'none' ? '' : self::b64(hash_hmac('sha256', "$h.$p", self::SECRET, true));
            $this->assertNull(WaveJwt::verify("$h.$p.$sig", self::SECRET, self::NOW), $alg);
        }
    }

    public function test_the_audience_the_player_and_the_session_id_must_be_well_formed(): void
    {
        foreach ([['aud' => 'other'], ['aud' => null], ['sub' => '0'], ['sub' => '-5'], ['sub' => 'abc'], ['sub' => 77], ['jti' => 'short'], ['jti' => null], ['exp' => '9999999999']] as $bad) {
            $token = WaveJwt::sign($this->claims($bad), self::SECRET);
            $this->assertNull(WaveJwt::verify($token, self::SECRET, self::NOW), json_encode($bad));
        }
    }

    public function test_garbage_is_refused_and_never_throws(): void
    {
        foreach (['', 'a', 'a.b', 'a.b.c', '...', str_repeat('x', 5000), "a.b.c\n", '😀.😀.😀'] as $garbage) {
            $this->assertNull(WaveJwt::verify($garbage, self::SECRET, self::NOW));
        }
    }
}
