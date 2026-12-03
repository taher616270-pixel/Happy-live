<?php
// Real PHP processes against COMMITTED rows: the atomicity of the recovery code's counters.
//
//   php otp_race.php drive burn            24 workers, all wrong guesses, at the same instant, on a phone-only code (the app's)
//   php otp_race.php drive burn-account    36 workers, wrong guesses from 36 addresses, on an account's code
//   php otp_race.php drive spend           2 workers submit the CORRECT code of an account at the same instant
//   php otp_race.php worker <mode> <phone> <accountId|-> <code> <address> <startMicro>
//
// Run by OtpAtomicityTest in its own process (the rows have to be committed for other processes to see them).

putenv('APP_ENV=testing');
$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'testing';
$root = dirname(__DIR__, 3);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Code;
use Illuminate\Support\Facades\DB;

\Illuminate\Support\Facades\Queue::fake();

// The limiter's counter has to be as atomic here as it is on the real store (Redis: one INCR). Laravel's `database` cache is not:
// RateLimiter::hit() adds the key, increments it, and when it was not the one that added it and got 1 it PUTs 1 back, which
// overwrites a concurrent worker's increment (24 parallel guesses sometimes counted 7 through a limit of 5). That is the test's
// store, not the OTP code, so the workers use a store whose add never reports "mine" to the limiter's reset branch.
// AtomicCounterStore imitates Redis's INCR (what production uses); it does not represent the `file` store.
class AtomicCounterStore extends \Illuminate\Cache\DatabaseStore
{
    public function add($key, $value, $seconds)
    {
        $this->table()->insertOrIgnore(['key' => $this->prefix . $key, 'value' => $this->serialize($value), 'expiration' => $this->getTime() + $seconds]);

        return true;
    }
}

\Illuminate\Support\Facades\Cache::extend('atomic_counter', fn ($app) => \Illuminate\Support\Facades\Cache::repository(
    new AtomicCounterStore(DB::connection(), 'cache', (string) config('cache.prefix') . ':')
));
config(['cache.stores.atomic_counter' => ['driver' => 'atomic_counter'], 'cache.default' => 'atomic_counter', 'cache.limiter' => 'atomic_counter']);
// the limiter was already built at boot (route limiters) on the stock store: rebuild it on this one
app()->forgetInstance(\Illuminate\Cache\RateLimiter::class);
\Illuminate\Support\Facades\RateLimiter::clearResolvedInstance(\Illuminate\Cache\RateLimiter::class);

if (($argv[1] ?? '') === 'worker') {
    [$mode, $phone, $account, $code, $address, $start] = [$argv[2], $argv[3], $argv[4], $argv[5], $argv[6], (float) $argv[7]];
    $otp = new \App\Services\Otp\OtpCodes();
    while (microtime(true) < $start) {
        usleep(100);
    }
    $ok = $account === '-' ? $otp->isValidate($phone, $code) : $otp->redeem($phone, $code, $account, $address);
    echo json_encode(['ok' => $ok]), "\n";
    exit(0);
}

$mode = $argv[2] ?? 'burn';
$workers = $mode === 'spend' ? 2 : ($mode === 'burn-account' ? 36 : 24);
$phone = '+2099' . random_int(1000000, 9999999);
$accountId = $mode === 'burn' ? null : (string) random_int(900000000, 999999999);
$row = Code::create(['phone' => $phone, 'code' => '123456', 'aid' => $accountId]);

$start = microtime(true) + 1.5;
$procs = [];
$pipes = [];
for ($n = 0; $n < $workers; $n++) {
    $guess = $mode === 'spend' ? '123456' : '000000';
    $address = $mode === 'burn-account' ? '10.9.' . intdiv($n, 250) . '.' . ($n + 1) : '10.9.0.1';
    $procs[$n] = proc_open([PHP_BINARY, __FILE__, 'worker', $mode, $phone, $accountId ?? '-', $guess, $address, sprintf('%.6f', $start)], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$n]);
}
$answers = [];
foreach ($procs as $n => $p) {
    $answers[] = json_decode(trim(stream_get_contents($pipes[$n][1])), true)['ok'] ?? null;
    stream_get_contents($pipes[$n][2]);
    proc_close($p);
}

$fresh = Code::find($row->id);
echo json_encode([
    'attempts' => (int) $fresh->attempts,
    'used' => (bool) $fresh->used,
    'passed' => count(array_filter($answers, fn ($a) => $a === true)),
    'answers' => count($answers),
]), "\n";

Code::where('id', $row->id)->delete();
