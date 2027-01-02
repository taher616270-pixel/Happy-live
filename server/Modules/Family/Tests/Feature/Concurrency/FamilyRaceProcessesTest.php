<?php

namespace Modules\Family\Tests\Feature\Concurrency;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyUser;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * Real PHP processes against the real database (no transaction trait: a wrapped test hides its rows from the other connections).
 *
 * The test holds ONE row lock on its own connection, starts two workers, and lets them go. Each worker boots, passes every early read,
 * and stops at the lock the service has to take; the test waits (30 seconds at most) until every worker stands on it, then commits. That is the window of
 * two requests landing together, held open on purpose, so the outcome does not depend on timing. The service answers one worker and
 * must refuse the other; take the lock out of the service and both get through.
 */
class FamilyRaceProcessesTest extends TestCase
{
    use AppliesPanelBans;

    private const WORKER = __DIR__ . '/../../Support/family_race_worker.php';

    /** @var list<int> */
    private array $users = [];
    /** @var list<int> */
    private array $families = [];
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->dir = sys_get_temp_dir() . '/family-race-' . uniqid();
        mkdir($this->dir, 0777, true);
        config(['database.connections.race' => config('database.connections.mysql')]);
    }

    protected function tearDown(): void
    {
        DB::purge('race');
        if ($this->families) {
            DB::table('family_user')->whereIn('family_id', $this->families)->delete();
        }
        if ($this->users) {
            DB::table('family_user')->whereIn('user_id', $this->users)->delete();
            DB::table('families')->whereIn('user_id', $this->users)->delete();
            DB::table('user_coin_logs')->whereIn('user_id', $this->users)->delete();
            DB::table('users')->whereIn('id', $this->users)->delete();
        }

        parent::tearDown();
    }

    private function person(int $coins = 0): User
    {
        $user = $this->appUser(['coin_balance' => $coins, 'family_id' => null]);
        $this->users[] = $user->id;

        return User::find($user->id);
    }

    private function family(User $owner): Family
    {
        $family = Family::query()->create(['name' => 'race-' . uniqid(), 'introduce' => 'x', 'notice' => 'y', 'user_id' => $owner->id, 'num' => 20, 'image' => 'x']);
        $this->families[] = $family->id;
        FamilyUser::query()->create(['user_id' => $owner->id, 'family_id' => $family->id, 'user_type' => 2, 'status' => 1]);
        DB::table('users')->where('id', $owner->id)->update(['family_id' => $family->id]);

        return $family;
    }

    private function pending(User $applicant, Family $family): FamilyUser
    {
        return FamilyUser::query()->create(['user_id' => $applicant->id, 'family_id' => $family->id, 'user_type' => 0, 'status' => 0]);
    }

    /**
     * Start one worker per payload, hold $lockSql's row lock until every one of them is blocked behind it, then release.
     *
     * @param  list<array<string, mixed>>  $payloads
     * @param  ?callable(\Illuminate\Database\Connection): void  $whileHeld  what the lock holder does, on its own connection, once every worker stands on the lock
     * @return list<array{ok: bool, error: string}>
     */
    private function race(string $scenario, array $payloads, string $lockSql, array $lockBindings, ?callable $whileHeld = null): array
    {
        $db = config('database.connections.mysql');
        $env = array_merge(getenv(), [
            'APP_ENV' => 'testing',
            'APP_KEY' => (string) config('app.key'),
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => (string) $db['host'],
            'DB_PORT' => (string) $db['port'],
            'DB_DATABASE' => (string) $db['database'],
            'DB_USERNAME' => (string) $db['username'],
            'DB_PASSWORD' => (string) $db['password'],
            'CACHE_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'null',
            'SESSION_DRIVER' => 'array',
            'BROADCAST_DRIVER' => 'null',
            'MAIL_MAILER' => 'array',
        ]);

        $go = $this->dir . '/go';
        $procs = [];
        foreach ($payloads as $i => $payload) {
            $cmd = escapeshellarg(PHP_BINARY) . ' -d memory_limit=512M ' . escapeshellarg(self::WORKER) . ' ' . $scenario . ' '
                . escapeshellarg($go) . ' ' . escapeshellarg(json_encode($payload));
            $procs[$i] = proc_open($cmd, [1 => ['file', "{$this->dir}/out{$i}", 'w'], 2 => ['file', "{$this->dir}/err{$i}", 'w']], $pipes, null, $env);
        }

        $race = DB::connection('race');
        $race->beginTransaction();
        $race->select($lockSql . ' for update', $lockBindings);

        try {
            $deadline = microtime(true) + 150;
            while (count(glob($go . '.ready.*') ?: []) < count($payloads) && microtime(true) < $deadline) {
                usleep(50000);
            }
            $this->assertCount(count($payloads), glob($go . '.ready.*') ?: [], 'the workers did not all boot: ' . $this->stderr(count($payloads)));
            touch($go);

            // Wait until every worker stands on the lock. The test account has no PROCESS privilege (information_schema.INNODB_TRX answers
            // 1227, performance_schema 1142), so each worker keeps an `inflight` file while a locking read or an UPDATE is out and removes it
            // when the statement returns. A worker counts as standing when its file has stayed for half a second, every worker at once. A
            // worker with no such statement in its path never keeps one and the wait runs out.
            $deadline = microtime(true) + 30;
            $standing = 0;
            $since = null;
            do {
                if (count(glob($go . '.inflight.*') ?: []) >= count($payloads)) {
                    $since ??= microtime(true);
                    if (microtime(true) - $since >= 0.5) {
                        $standing = count($payloads);
                        break;
                    }
                } else {
                    $since = null;
                }
                usleep(50000);
            } while (microtime(true) < $deadline);
            if ($standing === count($payloads) && $whileHeld !== null) {
                $whileHeld($race);
            }
        } finally {
            $race->commit();
        }
        $this->assertGreaterThanOrEqual(count($payloads), $standing, 'الـworkers ماوقفوش على القفل');

        $results = [];
        foreach ($procs as $i => $proc) {
            proc_close($proc);
            $out = (string) file_get_contents("{$this->dir}/out{$i}");
            $this->assertMatchesRegularExpression('/RESULT (\{.*\})/', $out, "worker {$i} printed no result: " . $this->stderr(count($payloads)) . ' stdout: ' . substr($out, 0, 300));
            preg_match('/RESULT (\{.*\})/', $out, $m);
            $results[] = json_decode($m[1], true);
        }

        return $results;
    }

    /**
     * One worker for a caller who may not decide, started while the test holds the applicant's and the family's rows. The refusal has to
     * come back while the locks are still held: a worker that went for them would wait here and never finish.
     *
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, error: string}
     */
    private function refusedWhileTheRowsAreHeld(array $payload, int $applicantId, int $familyId): array
    {
        $db = config('database.connections.mysql');
        $env = array_merge(getenv(), [
            'APP_ENV' => 'testing', 'APP_KEY' => (string) config('app.key'), 'DB_CONNECTION' => 'mysql', 'DB_HOST' => (string) $db['host'],
            'DB_PORT' => (string) $db['port'], 'DB_DATABASE' => (string) $db['database'], 'DB_USERNAME' => (string) $db['username'],
            'DB_PASSWORD' => (string) $db['password'], 'CACHE_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'null', 'SESSION_DRIVER' => 'array',
            'BROADCAST_DRIVER' => 'null', 'MAIL_MAILER' => 'array',
        ]);
        $go = $this->dir . '/go';
        $cmd = escapeshellarg(PHP_BINARY) . ' -d memory_limit=512M ' . escapeshellarg(self::WORKER) . ' accept ' . escapeshellarg($go) . ' ' . escapeshellarg(json_encode($payload));
        $proc = proc_open($cmd, [1 => ['file', "{$this->dir}/out0", 'w'], 2 => ['file', "{$this->dir}/err0", 'w']], $pipes, null, $env);

        $race = DB::connection('race');
        $race->beginTransaction();
        $race->select('select id from users where id = ? for update', [$applicantId]);
        $race->select('select id from families where id = ? for update', [$familyId]);

        $finished = false;
        try {
            $deadline = microtime(true) + 150;
            while (count(glob($go . '.ready.*') ?: []) < 1 && microtime(true) < $deadline) {
                usleep(50000);
            }
            touch($go);
            $deadline = microtime(true) + 20;
            while (microtime(true) < $deadline) {
                if (! proc_get_status($proc)['running']) {
                    $finished = true;
                    break;
                }
                usleep(100000);
            }
        } finally {
            $race->commit();
        }
        proc_close($proc);
        $this->assertTrue($finished, 'the refused caller waited for a row lock: ' . $this->stderr(1));
        $out = (string) file_get_contents("{$this->dir}/out0");
        $this->assertMatchesRegularExpression('/RESULT (\{.*\})/', $out, $this->stderr(1));
        preg_match('/RESULT (\{.*\})/', $out, $m);

        return json_decode($m[1], true);
    }

    private function stderr(int $n): string
    {
        $all = '';
        for ($i = 0; $i < $n; $i++) {
            $all .= substr((string) @file_get_contents("{$this->dir}/err{$i}"), 0, 400) . ' | ';
        }

        return $all;
    }

    private function succeeded(array $results): int
    {
        return count(array_filter($results, fn ($r) => $r['ok']));
    }

    /** the words the refused worker was answered with: a refusal for any other reason (a deadlock, a timeout) proves nothing */
    private function refusal(array $results): string
    {
        $refused = array_values(array_filter($results, fn ($r) => ! $r['ok']));

        return $refused[0]['error'] ?? '';
    }

    public function test_two_creates_of_one_buyer_make_one_family_and_one_charge(): void
    {
        $buyer = $this->person(1000);

        $results = $this->race('create', [
            ['user_id' => $buyer->id, 'price' => 500],
            ['user_id' => $buyer->id, 'price' => 500],
        ], 'select id from users where id = ?', [$buyer->id]);

        $this->assertSame(1, $this->succeeded($results), json_encode($results));
        $this->assertSame('already have family', $this->refusal($results));
        $this->assertSame(1, (int) DB::table('families')->where('user_id', $buyer->id)->count());
        $this->assertSame(500, (int) DB::table('users')->where('id', $buyer->id)->value('coin_balance'));
        $this->assertSame(1, (int) DB::table('user_coin_logs')->where('user_id', $buyer->id)->count());
    }

    public function test_two_accepts_for_the_last_seat_fill_it_once(): void
    {
        $owner = $this->person();
        $family = $this->family($owner);
        $capacity = (int) Family::find($family->id)->num;
        for ($i = 0; $i < $capacity - 2; $i++) {
            FamilyUser::query()->create(['user_id' => 2000000000 + $i, 'family_id' => $family->id, 'user_type' => 0, 'status' => 1]);
        }
        $first = $this->person();
        $second = $this->person();
        $one = $this->pending($first, $family);
        $two = $this->pending($second, $family);

        $results = $this->race('accept', [
            ['auth_id' => $owner->id, 'req_id' => $one->id],
            ['auth_id' => $owner->id, 'req_id' => $two->id],
        ], 'select id from families where id = ?', [$family->id]);

        $this->assertSame(1, $this->succeeded($results), json_encode($results));
        $this->assertSame(__('family is full members'), $this->refusal($results));
        $this->assertSame($capacity, (int) FamilyUser::query()->where('family_id', $family->id)->where('status', 1)->count());
    }

    public function test_a_caller_who_is_neither_owner_nor_admin_is_refused_without_touching_a_lock(): void
    {
        $owner = $this->person();
        $family = $this->family($owner);
        $applicant = $this->person();
        $request = $this->pending($applicant, $family);
        $stranger = $this->person();

        $result = $this->refusedWhileTheRowsAreHeld(['auth_id' => $stranger->id, 'req_id' => $request->id], $applicant->id, $family->id);

        $this->assertFalse($result['ok'], json_encode($result));
        $this->assertSame(__('You do not have permission to take action'), $result['error']);
        $this->assertSame(0, (int) FamilyUser::query()->where('user_id', $applicant->id)->where('status', 1)->count());
        $this->assertSame(1, (int) FamilyUser::query()->where('id', $request->id)->where('status', 0)->count());
    }

    public function test_an_admin_removed_while_his_accept_waits_for_the_family_is_refused(): void
    {
        $owner = $this->person();
        $family = $this->family($owner);
        $admin = $this->person();
        FamilyUser::query()->create(['user_id' => $admin->id, 'family_id' => $family->id, 'user_type' => 1, 'status' => 1]);
        $applicant = $this->person();
        $request = $this->pending($applicant, $family);

        // the worker's own transaction already read the admin row (a plain read, an old snapshot) when the owner takes the role away
        $results = $this->race('accept', [['auth_id' => $admin->id, 'req_id' => $request->id]], 'select id from families where id = ?', [$family->id],
            fn ($race) => $race->table('family_user')->where('family_id', $family->id)->where('user_id', $admin->id)->update(['user_type' => 0]));

        $this->assertSame(0, $this->succeeded($results), json_encode($results));
        $this->assertSame(__('You do not have permission to take action'), $this->refusal($results));
        $this->assertSame(0, (int) FamilyUser::query()->where('user_id', $applicant->id)->where('status', 1)->count());
    }

    public function test_one_applicant_asking_two_families_is_accepted_into_one(): void
    {
        $applicant = $this->person();
        $ownerA = $this->person();
        $ownerB = $this->person();
        $a = $this->family($ownerA);
        $b = $this->family($ownerB);
        $toA = $this->pending($applicant, $a);
        $toB = $this->pending($applicant, $b);

        $results = $this->race('accept', [
            ['auth_id' => $ownerA->id, 'req_id' => $toA->id],
            ['auth_id' => $ownerB->id, 'req_id' => $toB->id],
        ], 'select id from users where id = ?', [$applicant->id]);

        $this->assertSame(1, $this->succeeded($results), json_encode($results));
        $this->assertContains($this->refusal($results), ['not found', __('already have one')]);
        $this->assertSame(1, (int) FamilyUser::query()->where('user_id', $applicant->id)->where('status', 1)->count());
    }
}
