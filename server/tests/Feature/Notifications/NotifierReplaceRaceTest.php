<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\LeavesTheDatabaseAsItFoundIt;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * Two visits of the same person at the same moment must leave ONE row, not two (Notifier::send with opts.replace). Two REAL PHP processes against
 * committed rows (no wrapping transaction: it would put both sends on one connection and hide the race), released together by a barrier
 * file. Each worker stays 400 ms after it has looked for the row (tests/Support/Scripts/notifier_replace_worker.php), so a send that does not
 * make the other one wait is caught every round, not by luck: both would find no row, and both would add one.
 *
 * Three ways the send can be reached, each one proving a different part of the guard: on its own; under READ COMMITTED (no gap locks, so only
 * the code's own lock holds the second send back); and inside a caller's transaction whose snapshot is older than the other process's commit.
 */
class NotifierReplaceRaceTest extends TestCase
{
    use LeavesTheDatabaseAsItFoundIt;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('this guard needs MySQL row locks; point DB_DATABASE at a migrated MySQL/MariaDB database.');
        }
        $this->rememberTheDatabase();
    }

    /** @return array<string, array{string}> */
    public static function ways(): array
    {
        return [
            'on its own' => ['plain'],
            'under read committed' => ['read-committed'],
            'inside the caller\'s transaction, whose snapshot is older' => ['in-transaction'],
        ];
    }

    /** @return array{a: array, b: array} */
    private function twoAtOnce(User $owner, User $visitor, int $since, string $way): array
    {
        $worker = base_path('tests/Support/Scripts/notifier_replace_worker.php');

        return TwoProcessRace::run(
            $worker,
            [$owner->id, $visitor->id, 5, $since, $way],
            [$owner->id, $visitor->id, 7, $since, $way],
            options: ['ready' => true, 'timeout' => 120],
        )[0];
    }

    private function assertBothSent(array $race, string $why): void
    {
        foreach (['a', 'b'] as $side) {
            $this->assertFalse($race[$side]['timed_out'], "worker {$side} timed out: " . $why);
            $this->assertSame(0, $race[$side]['exit'], "worker {$side} did not exit cleanly: " . $why . $race[$side]['stderr']);
            $this->assertSame('ok', $race[$side]['out'], "worker {$side} failed (a deadlock fails one of the two): " . $why);
        }
    }

    /**
     * @dataProvider ways
     */
    public function test_two_first_sends_of_the_same_moment_make_one_row(string $way): void
    {
        $owner = User::factory()->create(['lan' => 'en', 'notification_id' => null]);
        $visitor = User::factory()->create(['lan' => 'en', 'notification_id' => null]);
        $since = now()->subDay()->getTimestamp();

        foreach (range(1, 3) as $round) {
            DB::table('official_messages')->where('user_id', $owner->id)->delete();

            $race = $this->twoAtOnce($owner, $visitor, $since, $way);

            $why = "{$way}, round {$round}: " . json_encode([$race['a']['out'], $race['b']['out']]);
            $this->assertBothSent($race, $why);
            $rows = DB::table('official_messages')->where('user_id', $owner->id)->where('kind', 'account_banned')->where('from_user_id', $visitor->id)->get();
            $this->assertCount(1, $rows, 'one visitor, one person, one moment: one row. ' . $why);
            $this->assertTrue(str_contains($rows[0]->content, '5 hours') || str_contains($rows[0]->content, '7 hours'), 'the row holds the text of one of the two sends. ' . $why);
        }
    }

    public function test_two_sends_of_the_same_moment_on_an_existing_row_update_that_one_row(): void
    {
        $owner = User::factory()->create(['lan' => 'en', 'notification_id' => null]);
        $visitor = User::factory()->create(['lan' => 'en', 'notification_id' => null]);
        $since = now()->subDay()->getTimestamp();

        foreach (range(1, 2) as $round) {
            DB::table('official_messages')->where('user_id', $owner->id)->delete();
            $existing = DB::table('official_messages')->insertGetId([
                'user_id' => $owner->id, 'type' => 1, 'kind' => 'account_banned', 'from_user_id' => $visitor->id, 'title' => 'x', 'title_ar' => 'x',
                'content' => 'from this morning', 'created_at' => now()->subHours(5), 'updated_at' => now()->subHours(5),
            ]);
            DB::table('official_message_reads')->insert(['official_message_id' => $existing, 'user_id' => $owner->id, 'read_at' => now()->subHours(4), 'opened_at' => null]);

            $race = $this->twoAtOnce($owner, $visitor, $since, 'plain');

            $why = "round {$round}: " . json_encode([$race['a']['out'], $race['b']['out']]);
            $this->assertBothSent($race, $why);
            $rows = DB::table('official_messages')->where('user_id', $owner->id)->get();
            $this->assertCount(1, $rows, 'still the one row: ' . $why);
            $this->assertSame((int) $existing, (int) $rows[0]->id, 'the same row: ' . $why);
            $this->assertStringNotContainsString('from this morning', $rows[0]->content, 'it was updated: ' . $why);
            $this->assertSame(0, DB::table('official_message_reads')->where('official_message_id', $existing)->count(), 'unread again: ' . $why);
        }
    }
}
