<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\OfficialMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Two visits at the same moment are one row. Real processes (the rows are committed, so the test cleans up after itself): both boot the
 * application, wait for the same start file and record the same visit.
 */
final class VisitsRaceTest extends TestCase
{
    /** @var list<int> */
    private array $made = [];

    protected function setUp(): void
    {
        parent::setUp();
        // the workers are other processes: the events of the feature must be rows of the database they read (a plain upsert, a second run changes nothing)
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Profile/feature.json')), true);
        [$defs] = \App\Services\Notifications\NotificationTemplates::parseSlot($manifest['slots']['notification_types'] ?? [], 'profile');
        \App\Services\Notifications\NotificationTemplates::plant($defs, 'profile');
    }

    protected function tearDown(): void
    {
        if ($this->made !== []) {
            DB::table('profile_visitors')->whereIn('user_id', $this->made)->orWhereIn('visitor_id', $this->made)->delete();
            OfficialMessage::query()->whereIn('user_id', $this->made)->delete();
            DB::table('user_counters')->whereIn('user_id', $this->made)->delete();
            User::query()->withTrashed()->whereIn('id', $this->made)->forceDelete();
        }
        parent::tearDown();
    }

    private function user(): User
    {
        $u = User::factory()->create(['lan' => 'en']);
        $this->made[] = (int) $u->id;

        return $u;
    }

    /** @return list<string> what each worker wrote */
    private function race(User $visitor, User $owner, int $workers): array
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'visit-race-' . bin2hex(random_bytes(6));
        mkdir($dir);
        $start = $dir . DIRECTORY_SEPARATOR . 'start';
        $procs = [];
        foreach (range(1, $workers) as $i) {
            $done = $dir . DIRECTORY_SEPARATOR . "done-$i";
            $cmd = [PHP_BINARY, __DIR__ . '/../../Support/visit_race_worker.php', (string) $visitor->id, (string) $owner->id, $start, $done];
            $procs[$i] = [proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', $dir . "/out-$i", 'w'], 2 => ['file', $dir . "/err-$i", 'w']], $pipes, null, null), $done, $pipes];
        }
        // the workers boot (a few seconds), then wait for this file: they all go in the same instant
        usleep(6_000_000);
        touch($start);
        $results = [];
        foreach ($procs as $i => [$proc, $done, $pipes]) {
            $deadline = microtime(true) + 60;
            while (! is_file($done) && microtime(true) < $deadline) {
                usleep(50_000);
            }
            $results[] = is_file($done) ? (string) file_get_contents($done) : 'no answer: ' . (string) @file_get_contents($dir . "/err-$i");
            foreach ($pipes as $p) {
                is_resource($p) && fclose($p);
            }
            proc_close($proc);
        }
        array_map('unlink', glob($dir . DIRECTORY_SEPARATOR . '*') ?: []);
        rmdir($dir);

        return $results;
    }

    public function test_two_visits_of_a_new_pair_at_the_same_moment_are_one_row_and_one_bell_row(): void
    {
        [$visitor, $owner] = [$this->user(), $this->user()];

        $results = $this->race($visitor, $owner, 3);

        $this->assertSame(['ok', 'ok', 'ok'], $results);
        $this->assertSame(1, DB::table('profile_visitors')->where('user_id', $owner->id)->where('visitor_id', $visitor->id)->count());
        $this->assertSame(1, OfficialMessage::query()->where('user_id', $owner->id)->where('kind', 'profile.visit_profile')->count(), 'three visits at the same moment share one bell row: the first adds it, the others replace it under the lock');
    }

    public function test_two_visits_of_a_pair_last_seen_yesterday_count_one_new_day(): void
    {
        [$visitor, $owner] = [$this->user(), $this->user()];
        $yesterday = now()->subDay()->startOfDay()->addHours(9);
        DB::table('profile_visitors')->insert(['user_id' => $owner->id, 'visitor_id' => $visitor->id, 'created_at' => $yesterday, 'updated_at' => $yesterday]);

        $results = $this->race($visitor, $owner, 3);

        $this->assertSame(['ok', 'ok', 'ok'], $results);
        $this->assertSame(1, DB::table('profile_visitors')->where('user_id', $owner->id)->count());
        $row = DB::table('profile_visitors')->where('user_id', $owner->id)->first();
        $this->assertGreaterThanOrEqual(now()->startOfDay()->toDateTimeString(), $row->created_at, 'today is the day the row counts from');
        $this->assertSame(1, OfficialMessage::query()->where('user_id', $owner->id)->where('kind', 'profile.visit_profile')->count(), 'one bell row for the new day');
    }
}
