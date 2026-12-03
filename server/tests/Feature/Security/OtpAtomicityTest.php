<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The wrong-guess counter and the "spend the code" step were read-then-write, so 24 parallel guesses got 18 to 24
 * through and the code was sometimes never burnt, and two parallel correct submissions could both pass. Real processes against
 * committed rows (tests/Support/Scripts/otp_race.php).
 */
class OtpAtomicityTest extends TestCase
{
    private function race(string $mode): array
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('A real race needs MySQL row locks.');
        }

        // the guess limiter (RateLimiter::hit per code + address) lives in the cache: the workers are separate processes, so they
        // need a cache they share (the test env's `array` store would let every worker count only itself)
        if (!Schema::hasTable('cache')) {
            Schema::create('cache', function ($table) {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->integer('expiration');
            });
        }

        $process = proc_open(
            [PHP_BINARY, base_path('tests/Support/Scripts/otp_race.php'), 'drive', $mode],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            base_path(),
            array_merge(getenv(), ['APP_ENV' => 'testing', 'CACHE_STORE' => 'database', 'CACHE_DRIVER' => 'database'])
        );
        $this->assertIsResource($process);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        proc_close($process);

        $lines = array_values(array_filter(array_map('trim', explode("\n", $stdout))));
        $decoded = json_decode((string) end($lines), true);
        $this->assertIsArray($decoded, "the race driver printed no result:\n" . substr($stdout . $stderr, 0, 600));

        return $decoded;
    }

    public function test_parallel_wrong_guesses_from_one_address_are_capped_at_five_and_do_not_burn_the_code(): void
    {
        foreach (range(1, 3) as $run) {
            $r = $this->race('burn');

            $this->assertLessThanOrEqual(5, $r['attempts'], "run {$run}: one address got more than 5 guesses counted through (24 parallel guesses): " . json_encode($r));
            $this->assertFalse($r['used'], "run {$run}: one address burnt the code, so a stranger could lock the owner out: " . json_encode($r));
            $this->assertSame(0, $r['passed']);
        }
    }

    public function test_wrong_guesses_from_many_addresses_burn_the_code_at_exactly_thirty(): void
    {
        foreach (range(1, 3) as $run) {
            $r = $this->race('burn-account');

            $this->assertSame(30, $r['attempts'], "run {$run}: 36 guesses from 36 addresses, the counter must stop at the ceiling: " . json_encode($r));
            $this->assertTrue($r['used'], "run {$run}: the code was not burnt at the overall ceiling: " . json_encode($r));
            $this->assertSame(0, $r['passed']);
        }
    }

    public function test_two_parallel_correct_submissions_do_not_both_pass(): void
    {
        foreach (range(1, 5) as $run) {
            $r = $this->race('spend');

            $this->assertSame(1, $r['passed'], "run {$run}: the code was spent by {$r['passed']} requests: " . json_encode($r));
            $this->assertTrue($r['used']);
        }
    }
}
