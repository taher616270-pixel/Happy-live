<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The migration that numbers the messages of the rooms that were written before the numbering, and gives their two people a member row.
 * It stands on the database alone (no Console command), so this runs it on rows shaped like the old ones and checks the result
 * against hand-written numbers.
 *
 * Mutation: in the migration, remove `->whereNull('server_seq')` from the update (or reorder by `created_at` instead of `id`) and the
 * numbering assertions fail; swap `chunkById` for `chunk` and the 205-room case leaves rooms unnumbered.
 */
final class ChatOldRoomsBackfillMigrationTest extends TestCase
{
    /** @var list<int> */
    private array $users = [];

    /** @var list<int> */
    private array $rooms = [];

    protected function tearDown(): void
    {
        DB::table('chat_messages')->whereIn('chat_room_id', $this->rooms)->delete();
        DB::table('chat_room_members')->whereIn('chat_room_id', $this->rooms)->delete();
        DB::table('chat_rooms')->whereIn('id', $this->rooms)->delete();
        User::whereIn('id', $this->users)->delete();
        parent::tearDown();
    }

    private function migration(): object
    {
        return require base_path('Modules/Chat/Database/Migrations/2026_11_02_100000_give_the_old_rooms_members_and_a_sequence.php');
    }

    private function user(): int
    {
        $id = (int) User::factory()->create()->id;
        $this->users[] = $id;

        return $id;
    }

    private function room(?int $a, ?int $b, int $lastSeq = 0): int
    {
        $id = (int) DB::table('chat_rooms')->insertGetId([
            'user_id' => $a, 'user_id2' => $b, 'type' => 'friends', 'last_seq' => $lastSeq,
            'created_at' => '2026-01-05 10:00:00', 'updated_at' => '2026-01-05 10:00:00',
        ]);
        $this->rooms[] = $id;

        return $id;
    }

    /** @param list<int|null> $seqs */
    private function messages(int $room, int $sender, string $label, array $seqs): void
    {
        foreach ($seqs as $i => $seq) {
            DB::table('chat_messages')->insert([
                'chat_room_id' => $room, 'user_id' => $sender, 'message' => "{$label}-{$i}", 'type' => 'message', 'status' => 'sended',
                'server_seq' => $seq, 'client_key' => "{$label}-{$room}-{$i}",
                'created_at' => '2026-01-05 10:00:00', 'updated_at' => '2026-01-05 10:00:00',
            ]);
        }
    }

    /** @return list<int|null> */
    private function seqs(int $room): array
    {
        return DB::table('chat_messages')->where('chat_room_id', $room)->orderBy('id')->pluck('server_seq')
            ->map(fn ($s) => $s === null ? null : (int) $s)->all();
    }

    public function test_old_rooms_get_their_numbers_and_their_two_people_get_member_rows(): void
    {
        $a = $this->user();
        $b = $this->user();
        $c = $this->user();

        // numbered up to 2, three written before the numbering: they continue 3,4,5 in id order
        $half = $this->room($a, $b, 2);
        $this->messages($half, $a, 'h', [1, 2, null, null, null]);
        // nothing numbered at all
        $none = $this->room($a, $c);
        $this->messages($none, $c, 'n', [null, null, null]);
        // already complete: left exactly as it is
        $done = $this->room($b, $c, 3);
        $this->messages($done, $b, 'd', [1, 2, 3]);
        // one person only, and a room with no message
        $solo = $this->room($c, null);

        // b already read up to 7 in the first room: the migration must not touch that row
        DB::table('chat_room_members')->insert([
            'chat_room_id' => $half, 'user_id' => $b, 'status' => 'active', 'last_read_seq' => 7, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->migration()->up();

        $this->assertSame([1, 2, 3, 4, 5], $this->seqs($half));
        $this->assertSame([1, 2, 3], $this->seqs($none));
        $this->assertSame([1, 2, 3], $this->seqs($done));
        $this->assertSame(5, (int) DB::table('chat_rooms')->where('id', $half)->value('last_seq'));
        $this->assertSame(3, (int) DB::table('chat_rooms')->where('id', $none)->value('last_seq'));
        $this->assertSame(3, (int) DB::table('chat_rooms')->where('id', $done)->value('last_seq'));
        $this->assertSame(0, (int) DB::table('chat_rooms')->where('id', $solo)->value('last_seq'));

        $members = fn (int $room): array => DB::table('chat_room_members')->where('chat_room_id', $room)->orderBy('user_id')->pluck('last_read_seq', 'user_id')
            ->map(fn ($v) => (int) $v)->all();
        $this->assertSame([$a => 0, $b => 7], $members($half));
        $this->assertSame([$a => 0, $c => 0], $members($none));
        $this->assertSame([$b => 0, $c => 0], $members($done));
        $this->assertSame([$c => 0], $members($solo));

        $row = DB::table('chat_room_members')->where('chat_room_id', $none)->where('user_id', $a)->first();
        $this->assertSame('member', $row->role);
        $this->assertSame('active', $row->status);
        $this->assertSame('2026-01-05 10:00:00', (string) $row->joined_at);

        // a second run changes nothing
        $this->migration()->up();
        $this->assertSame([1, 2, 3, 4, 5], $this->seqs($half));
        $this->assertSame(2, DB::table('chat_room_members')->where('chat_room_id', $half)->count());
        $this->assertSame([$a => 0, $b => 7], $members($half));
    }

    public function test_more_rooms_than_one_batch_are_all_numbered(): void
    {
        $a = $this->user();
        $ids = [];
        for ($i = 0; $i < 205; $i++) {
            $ids[] = $room = $this->room($a, null);
            $this->messages($room, $a, 'm', [null]);
        }

        $this->migration()->up();

        $this->assertSame(0, DB::table('chat_messages')->whereIn('chat_room_id', $ids)->whereNull('server_seq')->count());
        $this->assertSame(205, DB::table('chat_messages')->whereIn('chat_room_id', $ids)->where('server_seq', 1)->count());
        $this->assertSame(205, DB::table('chat_room_members')->whereIn('chat_room_id', $ids)->where('user_id', $a)->count());
    }
}
