<?php

declare(strict_types=1);

namespace Tests\Feature\Logging;

use App\Http\Middleware\AuthRateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ReadsTheLogOfAClient;
use Tests\TestCase;

/**
 * The auth throttle writes two lines about an attack: a refusal ("Rate limit exceeded on auth endpoint") and, past ten failures from one address, an
 * alert. Both used to carry the email, phone or username the request was about, in full. The alert is above `error`, so it is written in the log of every
 * client, where an operator (and whoever the log is shipped to) reads someone's email next to the address that was guessing it. The lines now carry a short
 * keyed hash of the identifier (HMAC with the application's key): enough to tell that two lines are one target, nothing to read, and nothing to find by trying every phone number of a country.
 *
 * The log here is the one a client has (a file channel). The refusal is a `warning` and a client drops it, so that one is read from a channel lowered to
 * warning: its content is what is under test, not whether a client keeps it.
 */
final class AuthRateLimiterLogsNoIdentifierTest extends TestCase
{
    use ReadsTheLogOfAClient;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function attempt(array $input, int $status, string $limit = '100', string $ip = '10.77.0.1'): int
    {
        $request = Request::create('/api/login', 'POST', $input, [], [], ['REMOTE_ADDR' => $ip]);

        return app(AuthRateLimiter::class)->handle($request, fn () => response()->json([], $status), $limit)->getStatusCode();
    }

    /** what the line must carry: the HMAC of the identifier with the key of this application, cut at 12 */
    private static function hashOf(string $identifier): string
    {
        return substr(hash_hmac('sha256', $identifier, (string) config('app.key')), 0, 12);
    }

    /** @return array<string,array{0:array<string,string>,1:string}> the request fields, and the identifier the throttle reads from them */
    public static function identifiers(): array
    {
        return [
            'an email' => [['email' => 'Victim.Person@Example.com'], 'victim.person@example.com'],
            'a username' => [['username' => 'victim_person_77'], 'victim_person_77'],
            'an identity' => [['identity' => '+15550100777'], '+15550100777'],
        ];
    }

    #[DataProvider('identifiers')]
    public function test_the_alert_a_client_keeps_names_the_target_by_hash_not_by_value(array $input, string $identifier): void
    {
        $this->theLogOfAClient('error');

        foreach (range(1, 11) as $_) {
            $this->attempt($input, 401);
        }

        $alerts = array_values(array_filter($this->theClientLogEntries(), fn (string $e) => str_contains($e, '.ALERT: Multiple failed authentication attempts detected')));
        $this->assertCount(1, $alerts, 'the client log received the alert once, on the eleventh failure');
        $this->assertStringContainsString('"identifier_hash":"' . self::hashOf($identifier) . '"', $alerts[0]);
        $this->assertStringContainsString('"ip":"10.77.0.1"', $alerts[0], 'the address stays: it is who was guessing');
        $this->assertStringNotContainsStringIgnoringCase(reset($input), $alerts[0], 'the identifier itself is not in the line');
    }

    #[DataProvider('identifiers')]
    public function test_the_refusal_names_the_target_by_hash_not_by_value(array $input, string $identifier): void
    {
        $this->theLogOfAClient('warning');

        $this->assertSame(401, $this->attempt($input, 401, '1'));
        $this->assertSame(429, $this->attempt($input, 401, '1'), 'the second request in the minute is refused');

        $refusals = array_values(array_filter($this->theClientLogEntries(), fn (string $e) => str_contains($e, '.WARNING: Rate limit exceeded on auth endpoint')));
        $this->assertCount(1, $refusals);
        $this->assertStringContainsString('"identifier_hash":"' . self::hashOf($identifier) . '"', $refusals[0]);
        $this->assertStringNotContainsStringIgnoringCase(reset($input), $refusals[0], 'the identifier itself is not in the line');
    }

    /**
     * A plain hash of a phone number is found by trying the numbers (a reviewer recovered +201012345678 from its logged 12 hex in 0.06 s): whoever holds
     * the log and a country's range had every number in it. The line must not be that hash, and must change with the key of the application.
     */
    #[DataProvider('identifiers')]
    public function test_the_hash_cannot_be_found_without_the_key_of_the_application(array $input, string $identifier): void
    {
        $this->theLogOfAClient('error');
        $before = $this->aLoggedHash($input);

        $this->assertNotSame(substr(hash('sha256', $identifier), 0, 12), $before, 'a plain sha256 is found by trying every number');
        $this->assertSame($before, $this->aLoggedHash($input, '10.77.0.2'), 'one server, one target, one value: an operator can still tell two lines are one target');

        config(['app.key' => 'base64:' . base64_encode(str_repeat('k', 32))]);
        $this->assertNotSame($before, $this->aLoggedHash($input, '10.77.0.3'), 'another key, another value: the log alone does not give the number back');
    }

    /** the identifier_hash of the alert a client keeps, after eleven failures of this request from this address */
    private function aLoggedHash(array $input, string $ip = '10.77.0.1'): string
    {
        Cache::flush();
        $this->clientLogFile !== null && file_put_contents($this->clientLogFile, '');
        foreach (range(1, 11) as $_) {
            $this->attempt($input, 401, '100', $ip);
        }
        preg_match('/"identifier_hash":"([0-9a-f]{12})"/', implode("\n", $this->theClientLogEntries()), $m);
        $this->assertNotEmpty($m, 'the alert carries a hash');

        return $m[1];
    }

    public function test_a_request_with_no_identifier_is_logged_as_anonymous(): void
    {
        $this->theLogOfAClient('warning');

        $this->attempt([], 401, '1');
        $this->attempt([], 401, '1');

        $refusals = array_values(array_filter($this->theClientLogEntries(), fn (string $e) => str_contains($e, '.WARNING: Rate limit exceeded on auth endpoint')));
        $this->assertCount(1, $refusals);
        $this->assertStringContainsString('"identifier_hash":"anonymous"', $refusals[0]);
    }
}
