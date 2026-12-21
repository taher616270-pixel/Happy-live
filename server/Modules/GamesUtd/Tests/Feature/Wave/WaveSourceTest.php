<?php

namespace Modules\GamesUtd\Tests\Feature\Wave;

use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Support\Wave\WaveSettings;
use Modules\GamesUtd\Support\Wave\WaveSourceGuard;

/**
 * The checks of the sender: its addresses and a signature of the body, both OFF by default. With neither set every
 * call is refused, and so it is with the address check on and an empty list. Every flow line carries the address of
 * the call.
 */
class WaveSourceTest extends WaveContractTestCase
{
    private function lastFlow(int $userId): ?object
    {
        return DB::table(self::T_FLOWS)->where('user_id', $userId)->orderByDesc('id')->first();
    }

    public function test_the_address_of_every_call_is_written_on_its_line(): void
    {
        WaveSettings::save(['allowed_ips' => "203.0.113.9\n198.51.100.7"]);
        $u = $this->player(1000);
        $t = $this->issueToken($u);

        $this->bet($t, 10)->assertOk();
        $this->assertSame(self::PROVIDER_IP, $this->lastFlow($u->id)->ip);

        $this->fromIp('198.51.100.7');
        $this->win($t, 10)->assertOk();
        $this->assertSame('198.51.100.7', $this->lastFlow($u->id)->ip);
    }

    public function test_with_no_check_set_every_call_is_refused_and_nothing_moves(): void
    {
        WaveSettings::save(['enforce_source' => false]);
        $this->assertFalse(WaveSourceGuard::isSet(), 'a saved list does nothing while its switch is off');
        $u = $this->player(1000);
        $t = $this->issueToken($u);

        $this->assertSame(403, $this->bet($t, 10)->getStatusCode());
        $this->assertSame(403, $this->userInfo($t)->getStatusCode());
        $this->assertSame(1000, $this->coins($u));
        $this->assertSame([self::ST_REJECTED, WaveSourceGuard::NOT_SET], [$this->lastFlow($u->id)->status, $this->lastFlow($u->id)->reason]);
    }

    public function test_either_check_is_enough(): void
    {
        WaveSettings::save(['enforce_source' => false, 'allowed_ips' => '', 'body_secret' => 'a-long-shared-secret-1', 'body_header' => 'X-Provider-Signature']);
        $this->assertTrue(WaveSourceGuard::isSet());
        WaveSettings::save(['body_secret_clear' => true]);
        $this->assertFalse(WaveSourceGuard::isSet());
        WaveSettings::save(['enforce_source' => true, 'allowed_ips' => self::PROVIDER_IP]);
        $this->assertTrue(WaveSourceGuard::isSet());
    }

    public function test_switched_on_with_an_empty_list_every_call_is_refused_and_nothing_moves(): void
    {
        WaveSettings::save(['enforce_source' => true, 'allowed_ips' => '']);
        $u = $this->player(1000);
        $t = $this->issueToken($u);

        $this->assertSame(403, $this->bet($t, 10)->getStatusCode());
        $this->assertSame(403, $this->userInfo($t)->getStatusCode());
        $this->assertSame(1000, $this->coins($u));
        $this->assertSame(WaveSourceGuard::NOT_SET, $this->lastFlow($u->id)->reason);
    }

    public function test_an_address_outside_the_list_is_refused_and_written_down_with_the_address(): void
    {
        WaveSettings::save(['enforce_source' => true, 'allowed_ips' => self::PROVIDER_IP]);
        $u = $this->player(1000);
        $t = $this->issueToken($u);
        $this->fromIp('198.51.100.7');

        $r = $this->bet($t, 10);

        $this->assertSame(403, $r->getStatusCode());
        $this->assertSame(1000, $this->coins($u));
        $line = $this->lastFlow($u->id);
        $this->assertSame([self::ST_REJECTED, WaveSourceGuard::REFUSED_ADDRESS, '198.51.100.7'], [$line->status, $line->reason, $line->ip]);
    }

    public function test_an_address_inside_the_list_passes_and_so_does_one_inside_a_range(): void
    {
        WaveSettings::save(['enforce_source' => true, 'allowed_ips' => "203.0.113.9\n198.51.100.0/24"]);
        $u = $this->player(1000);
        $t = $this->issueToken($u);

        $this->fromIp(self::PROVIDER_IP);
        $this->bet($t, 10)->assertOk();
        $this->fromIp('198.51.100.250');
        $this->bet($t, 10)->assertOk();
        $this->fromIp('198.51.101.1');
        $this->assertSame(403, $this->bet($t, 10)->getStatusCode(), 'the next range is not the listed one');
        $this->fromIp('203.0.113.10');
        $this->assertSame(403, $this->userInfo($t)->getStatusCode(), 'the listed address is one address, not its neighbour');
        $this->assertSame(980, $this->coins($u));
    }

    public function test_a_token_that_is_not_valid_is_answered_as_before_and_leaves_no_line(): void
    {
        WaveSettings::save(['enforce_source' => true, 'allowed_ips' => self::PROVIDER_IP]);
        $this->fromIp('198.51.100.7');

        $this->assertSame(233, $this->userInfo('not-a-token')->getStatusCode());
        $this->assertSame(401, $this->userInfo(null)->getStatusCode());
        $this->assertSame(0, DB::table(self::T_FLOWS)->where('reason', WaveSourceGuard::REFUSED_ADDRESS)->count());
    }

    public function test_a_burst_from_a_wrong_address_is_one_line_a_minute_not_one_per_call(): void
    {
        WaveSettings::save(['enforce_source' => true, 'allowed_ips' => self::PROVIDER_IP]);
        $u = $this->player(1000);
        $t = $this->issueToken($u);
        $this->fromIp('198.51.100.7');

        for ($i = 0; $i < 5; $i++) {
            $this->assertSame(403, $this->bet($t, 10)->getStatusCode());
        }

        $this->assertSame(1, DB::table(self::T_FLOWS)->where('user_id', $u->id)->where('reason', WaveSourceGuard::REFUSED_ADDRESS)->count());
    }

    public function test_the_list_is_cleaned_and_a_bad_address_is_refused(): void
    {
        WaveSettings::save(['allowed_ips' => "203.0.113.9, 203.0.113.9;2001:db8::/32\n  198.51.100.0/24  "]);
        $clean = ['203.0.113.9', '2001:db8::/32', '198.51.100.0/24'];
        $this->assertSame($clean, WaveSettings::source()['allowed_ips']);

        foreach (['not-an-ip', '1.2.3.4/0', '1.2.3.4/33', '1.2.3.4/x', '::1/129', '999.1.1.1', '0.0.0.0/0', '0.0.0.0/1', '128.0.0.0/7', '2001::/15',
            '127.0.0.1', '10.1.2.3', '172.17.0.1', '172.0.0.0/8', '192.168.1.0/24', '::1', 'fd00::1', '::ffff:10.0.0.1'] as $bad) {
            try {
                WaveSettings::save(['allowed_ips' => $bad]);
                $this->fail("{$bad} was accepted");
            } catch (\InvalidArgumentException) {
                $this->assertSame($clean, WaveSettings::source()['allowed_ips'], 'a refused list changed nothing');
            }
        }
        try {
            WaveSettings::save(['allowed_ips' => implode("\n", array_map(fn ($i) => '198.51.100.' . ($i + 1), range(0, 100)))]);
            $this->fail('101 addresses were accepted');
        } catch (\InvalidArgumentException) {
            $this->assertSame($clean, WaveSettings::source()['allowed_ips']);
        }

        WaveSettings::save(['allowed_ips' => '']);
        $this->assertSame([], WaveSettings::source()['allowed_ips']);
    }

    public function test_the_secret_of_the_signature_is_never_shown_and_a_signature_is_asked_only_when_it_is_saved(): void
    {
        $u = $this->player(1000);
        $t = $this->issueToken($u);
        $this->bet($t, 10)->assertOk();                                   // the address is enough: no signature is asked

        WaveSettings::save(['body_secret' => 'a-long-shared-secret-1', 'body_header' => 'X-Provider-Signature']);

        $this->assertTrue(WaveSettings::source()['body_signed']);
        $this->assertStringNotContainsString('a-long-shared-secret-1', json_encode(WaveSettings::status()));
        $this->assertStringNotContainsString('a-long-shared-secret-1', (string) DB::table(self::T_STUDIOS)->where('provider_code', 'wave')->value('settings'));
        $this->assertSame(403, $this->bet($t, 10)->getStatusCode(), 'no signature');
        $this->assertSame(WaveSourceGuard::REFUSED_SIGNATURE, $this->lastFlow($u->id)->reason);
    }

    public function test_a_right_signature_passes_and_a_wrong_or_stale_one_is_refused(): void
    {
        WaveSettings::save(['body_secret' => 'a-long-shared-secret-1', 'body_header' => 'X-Provider-Signature']);
        $u = $this->player(1000);
        $t = $this->issueToken($u);
        $body = json_encode(['betAmount' => 10, 'type' => 1]);
        $sign = fn (string $b, string $secret = 'a-long-shared-secret-1') => hash_hmac('sha256', $b, $secret);
        $post = fn (string $b, string $sig) => $this->call('POST', self::PATH_SUBMIT, [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer ' . $t, 'HTTP_X_PROVIDER_SIGNATURE' => $sig,
        ], $b);

        $this->assertSame(200, $post($body, $sign($body))->getStatusCode());
        $this->assertSame(200, $post($body, 'sha256=' . strtoupper($sign($body)))->getStatusCode(), 'a sha256= prefix and capitals are the same signature');
        $this->assertSame(403, $post($body, $sign($body, 'another-secret-value-2'))->getStatusCode());
        $this->assertSame(403, $post($body, $sign('{"betAmount":11,"type":1}'))->getStatusCode(), 'the signature of another body');
        $this->assertSame(980, $this->coins($u));

        WaveSettings::save(['body_secret_clear' => true]);
        $this->assertFalse(WaveSettings::source()['body_signed']);
        $this->bet($t, 10)->assertOk();
    }

    public function test_a_secret_needs_its_header_and_a_short_one_is_refused(): void
    {
        foreach ([['body_secret' => 'short'], ['body_secret' => 'a secret with spaces in it'], ['body_secret' => 'a-long-shared-secret-1'], ['body_header' => 'Bad Header']] as $bad) {
            try {
                WaveSettings::save($bad);
                $this->fail('accepted ' . json_encode($bad));
            } catch (\InvalidArgumentException) {
                $this->assertFalse(WaveSettings::source()['body_signed']);
            }
        }
    }
}
