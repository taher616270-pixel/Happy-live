<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Chat\Entities\ChatRoom;
use Tests\TestCase;

/**
 * The migration that makes a pair of people one room: a big merge (rooms of many pairs, thousands of messages, one pair with four rooms
 * and one empty twin), the order the messages land in, the counters of the survivor, and `down` giving every room and message back
 * exactly where it was - and `up` again afterwards (a rollback followed by a migrate must not choke on its own backup).
 *
 * Mutation: in `down`, drop the loop over BACKUP_MESSAGES and the room/message restore assertions fail; in `up`, change `$next = last_seq`
 * to `$next = 0` and the order/counters assertions fail.
 */
final class ChatPairMergeMigrationTest extends TestCase
{
    private const UNIQUE = 'uq_chat_rooms_pair';

    /** @var list<int> */
    private array $users = [];

    /** @var list<int> */
    private array $rooms = [];

    private int $reactId = 0;

    /** @var list<int> */
    private array $who = [];

    private function migration(): object
    {
        return require base_path('Modules/Chat/Database/Migrations/2026_11_10_000400_make_one_chat_room_per_pair.php');
    }

    protected function setUp(): void
    {
        parent::setUp();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        if (Schema::hasTable('chat_pair_merge_aux_backup')) {
            DB::table('chat_pair_merge_aux_backup')->delete();
        }
        if ($this->hasUnique()) {
            Schema::table('chat_rooms', fn (Blueprint $t) => $t->dropUnique(self::UNIQUE));
        }
    }

    protected function tearDown(): void
    {
        if (Schema::hasTable('chat_pair_merge_aux_backup')) {
            DB::table('chat_pair_merge_aux_backup')->delete();
        }
        if ($this->reactId) {
            DB::table('reacts')->where('id', $this->reactId)->delete();
        }
        DB::table('chat_messages')->whereIn('chat_room_id', $this->rooms)->delete();
        DB::table('chat_rooms')->whereIn('id', $this->rooms)->delete();
        if (Schema::hasTable('chat_rooms_pair_merge_backup')) {
            DB::table('chat_rooms_pair_merge_backup')->whereIn('id', $this->rooms)->delete();
        }
        if (Schema::hasTable('chat_messages_pair_merge_backup')) {
            DB::table('chat_messages_pair_merge_backup')->whereIn('old_room_id', $this->rooms)->delete();
        }
        User::whereIn('id', $this->users)->delete();
        $this->migration()->up();
        parent::tearDown();
    }

    private function hasUnique(): bool
    {
        return collect(Schema::getIndexes('chat_rooms'))->contains(fn ($i) => $i['name'] === self::UNIQUE);
    }

    /** @return array{0:int,1:int} */
    private function pair(): array
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $this->users[] = (int) $a->id;
        $this->users[] = (int) $b->id;

        return [(int) $a->id, (int) $b->id];
    }

    private function room(int $a, int $b, bool $flip = false): int
    {
        $id = (int) DB::table('chat_rooms')->insertGetId([
            'user_id' => $flip ? $b : $a, 'user_id2' => $flip ? $a : $b, 'type' => 'friends', 'last_seq' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->rooms[] = $id;

        return $id;
    }

    /**
     * @param  list<int|null>  $seqs  the server_seq of each message, in the order the rows are inserted (ids go up in that order)
     * @return array<string,int> label => message id
     */
    private function messages(int $room, int $sender, string $label, array $seqs, bool $newestFirstInTime = false): array
    {
        $ids = [];
        $rows = [];
        $base = strtotime('2026-01-01 00:00:00');
        foreach ($seqs as $i => $seq) {
            $at = $seq === null ? -100 + $i : ($newestFirstInTime ? 1000 - $seq : $seq);
            $rows[] = [
                'chat_room_id' => $room, 'user_id' => $sender, 'message' => "{$label}-" . ($seq ?? "n{$i}"), 'type' => 'message',
                'status' => 'sended', 'server_seq' => $seq, 'client_key' => "{$label}-{$room}-{$i}",
                'created_at' => date('Y-m-d H:i:s', $base + $at), 'updated_at' => date('Y-m-d H:i:s', $base + $at),
            ];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('chat_messages')->insert($chunk);
        }
        foreach (DB::table('chat_messages')->where('chat_room_id', $room)->orderBy('id')->get(['id', 'message']) as $m) {
            $ids[$m->message] = (int) $m->id;
        }

        return $ids;
    }

    private function member(int $room, int $user, int $read): void
    {
        DB::table('chat_room_members')->insert(['chat_room_id' => $room, 'user_id' => $user, 'status' => 'active', 'last_read_seq' => $read, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function read(int $room, int $user): ?int
    {
        $v = DB::table('chat_room_members')->where('chat_room_id', $room)->where('user_id', $user)->value('last_read_seq');

        return $v === null ? null : (int) $v;
    }

    /** @return array<int,array{room:int,seq:?int}> message id => where it is */
    private function whereAre(array $roomIds): array
    {
        $out = [];
        foreach (DB::table('chat_messages')->whereIn('chat_room_id', $roomIds)->get(['id', 'chat_room_id', 'server_seq']) as $m) {
            $out[(int) $m->id] = ['room' => (int) $m->chat_room_id, 'seq' => $m->server_seq === null ? null : (int) $m->server_seq];
        }
        ksort($out);

        return $out;
    }

    /** @return array{big:array<string,mixed>,two:array<string,mixed>,alone:array<string,mixed>} */
    private function build(): array
    {
        [$a, $b] = $this->pair();
        $survivor = $this->room($a, $b);
        $second = $this->room($b, $a, true);
        $third = $this->room($a, $b);
        $fourth = $this->room($b, $a, true);
        $empty = $this->room($a, $b);
        $own = $this->messages($survivor, $a, 's', range(1, 120));
        DB::table('chat_rooms')->where('id', $survivor)->update(['last_message_id' => $own['s-120']]);
        // the second room's rows were written newest first: ids go up while their seq goes down
        $this->messages($second, $b, 'x', range(80, 1));
        // the third has rows with no number at all (written before the numbering), then numbered ones
        $this->messages($third, $a, 'y', array_merge([null, null], range(1, 58)));
        // the fourth room's numbers run against its clock: the clock is what the merge follows
        $this->messages($fourth, $b, 'z', range(1, 40), true);
        $this->member($survivor, $a, 120);
        $this->member($survivor, $b, 100);
        $this->member($second, $a, 80);
        $this->member($second, $b, 80);
        $this->member($fourth, $a, 0);
        DB::table('users')->where('id', $a)->update(['current_room_chat' => $second]);
        $firstOfSecond = (int) DB::table('chat_messages')->where('chat_room_id', $second)->value('id');
        $this->reactId = (int) DB::table('reacts')->insertGetId(['chat_room_id' => $second, 'chat_message_id' => $firstOfSecond, 'user_id' => $b, 'react' => 'like', 'created_at' => now(), 'updated_at' => now()]);
        $this->who = [$a, $b];
        DB::table('chat_rooms')->where('id', $survivor)->update(['last_seq' => 120]);
        DB::table('chat_rooms')->where('id', $second)->update(['last_seq' => 80]);
        DB::table('chat_rooms')->where('id', $third)->update(['last_seq' => 58]);
        DB::table('chat_rooms')->where('id', $fourth)->update(['last_seq' => 40]);

        [$c, $d] = $this->pair();
        $r1 = $this->room($c, $d);
        $r2 = $this->room($d, $c, true);
        $this->messages($r1, $c, 'p', range(1, 30));
        $this->messages($r2, $d, 'q', range(1, 30));
        DB::table('chat_rooms')->whereIn('id', [$r1, $r2])->update(['last_seq' => 30]);

        [$e, $f] = $this->pair();
        $solo = $this->room($e, $f);
        $this->messages($solo, $e, 'o', range(1, 10));
        DB::table('chat_rooms')->where('id', $solo)->update(['last_seq' => 10]);

        DB::table('chat_rooms')->whereIn('id', $this->rooms)->update(['pair_key' => null]);

        return [
            'big' => ['survivor' => $survivor, 'extras' => [$second, $third, $fourth, $empty]],
            'two' => ['survivor' => $r1, 'extras' => [$r2]],
            'alone' => ['survivor' => $solo, 'extras' => []],
        ];
    }

    public function test_a_big_merge_numbers_the_messages_after_the_survivors_own_in_the_order_they_had_and_sets_the_counters(): void
    {
        $set = $this->build();
        $before = $this->whereAre($this->rooms);
        $this->assertCount(120 + 80 + 60 + 40 + 60 + 10, $before);
        $soloBefore = $before;

        $this->migration()->up();

        $big = $set['big']['survivor'];
        $this->assertSame([$big, $set['two']['survivor'], $set['alone']['survivor']], DB::table('chat_rooms')->whereIn('id', $this->rooms)->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all());

        $rows = DB::table('chat_messages')->where('chat_room_id', $big)->orderBy('server_seq')->get();
        $this->assertSame(range(1, 300), $rows->pluck('server_seq')->map(fn ($s) => (int) $s)->all(), 'one gap-free numbering');
        $labels = $rows->pluck('message')->all();
        $this->assertSame(array_map(fn ($i) => "s-{$i}", range(1, 120)), array_slice($labels, 0, 120), 'the survivor keeps its own numbers');
        $this->assertSame(array_map(fn ($i) => "x-{$i}", range(1, 80)), array_slice($labels, 120, 80), 'the second room lands by its number, not by the id order it was written in');
        $this->assertSame(['y-n0', 'y-n1', ...array_map(fn ($i) => "y-{$i}", range(1, 58))], array_slice($labels, 200, 60), 'unnumbered rows come first, then the numbered ones');
        $this->assertSame(array_map(fn ($i) => "z-{$i}", range(40, 1)), array_slice($labels, 260, 40), 'the fourth lands by its clock (created_at), not by its numbers');

        [$a, $b] = $this->who;
        $this->assertSame(200, $this->read($big, $a), 'a fully read room moves the reader to the end of what it brought: 200 of 300, not 80');
        $this->assertSame(200, $this->read($big, $b));
        $this->assertNull(DB::table('chat_room_members')->whereIn('chat_room_id', $set['big']['extras'])->first(), 'no member row is left on a removed room');
        $this->assertSame($big, (int) DB::table('users')->where('id', $a)->value('current_room_chat'));
        $this->assertSame($big, (int) DB::table('reacts')->where('id', $this->reactId)->value('chat_room_id'));

        $room = DB::table('chat_rooms')->where('id', $big)->first();
        $this->assertSame(300, (int) $room->last_seq);
        $last = $rows->last();
        $this->assertSame((int) $last->id, (int) $room->last_message_id);
        $this->assertSame($last->created_at, $room->last_message_at);

        $two = DB::table('chat_rooms')->where('id', $set['two']['survivor'])->first();
        $this->assertSame(60, (int) $two->last_seq);
        $this->assertSame(60, DB::table('chat_messages')->where('chat_room_id', $two->id)->count());

        $solo = $set['alone']['survivor'];
        $this->assertSame(10, (int) DB::table('chat_rooms')->where('id', $solo)->value('last_seq'), 'a pair with one room is not touched');
        $this->assertSame(
            array_filter($soloBefore, fn ($w) => $w['room'] === $solo),
            array_filter($this->whereAre([$solo]), fn ($w) => true),
        );

        $this->assertSame(0, DB::table('chat_rooms')->whereNull('pair_key')->whereIn('id', $this->rooms)->count());
        $this->assertTrue($this->hasUnique());
        $this->assertSame(5, DB::table('chat_rooms_pair_merge_backup')->whereIn('id', [...$set['big']['extras'], ...$set['two']['extras']])->count());
        $this->assertSame(80 + 60 + 40 + 30, DB::table('chat_messages_pair_merge_backup')->whereIn('old_room_id', [...$set['big']['extras'], ...$set['two']['extras']])->count());
    }

    public function test_down_puts_every_room_and_message_back_where_it_was_and_up_can_run_again_after_it(): void
    {
        $set = $this->build();
        $before = $this->whereAre($this->rooms);
        $roomIdsBefore = DB::table('chat_rooms')->whereIn('id', $this->rooms)->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();

        $this->migration()->up();
        $this->assertNotSame($before, $this->whereAre($this->rooms), 'precondition: the merge moved things');

        $this->migration()->down();

        $this->assertFalse(Schema::hasColumn('chat_rooms', 'pair_key'));
        $this->assertFalse($this->hasUnique());
        $this->assertSame($before, $this->whereAre($this->rooms), 'every message is in its old room under its old number');
        $this->assertSame(
            $roomIdsBefore,
            DB::table('chat_rooms')->whereIn('id', $this->rooms)->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all(),
            'the merged rooms are back with their own ids',
        );
        [$a, $b] = $this->who;
        $second = $set['big']['extras'][0];
        $this->assertSame(120, $this->read($set['big']['survivor'], $a), 'the survivor reads what it read before');
        $this->assertSame(100, $this->read($set['big']['survivor'], $b));
        $this->assertSame(80, $this->read($second, $a), 'the removed room comes back with its members and what they had read');
        $this->assertSame(80, $this->read($second, $b));
        $this->assertSame(0, $this->read($set['big']['extras'][2], $a));
        $this->assertSame($second, (int) DB::table('users')->where('id', $a)->value('current_room_chat'));
        $this->assertSame($second, (int) DB::table('reacts')->where('id', $this->reactId)->value('chat_room_id'));
        $big = DB::table('chat_rooms')->where('id', $set['big']['survivor'])->first();
        $this->assertSame(120, (int) $big->last_seq, 'the survivor counts only its own messages again');
        $lastOwn = DB::table('chat_messages')->where('chat_room_id', $big->id)->orderByDesc('server_seq')->first();
        $this->assertSame((int) $lastOwn->id, (int) $big->last_message_id);

        $this->migration()->up();

        $this->assertSame(300, (int) DB::table('chat_rooms')->where('id', $set['big']['survivor'])->value('last_seq'), 'a migrate after a rollback merges again');
        $this->assertTrue($this->hasUnique());
    }

    public function test_two_thousand_seven_hundred_messages_merge_in_seconds_not_a_minute(): void
    {
        [$a, $b] = $this->pair();
        $survivor = $this->room($a, $b);
        $one = $this->room($b, $a, true);
        $two = $this->room($a, $b);
        $this->messages($survivor, $a, 's', range(1, 900));
        $this->messages($one, $b, 'x', range(1, 900));
        $this->messages($two, $a, 'y', range(1, 900));
        DB::table('chat_rooms')->whereIn('id', [$survivor, $one, $two])->update(['last_seq' => 900, 'pair_key' => null]);

        $started = microtime(true);
        $this->migration()->up();
        $took = microtime(true) - $started;

        $this->assertSame(2700, DB::table('chat_messages')->where('chat_room_id', $survivor)->count());
        $this->assertSame(2700, (int) DB::table('chat_messages')->where('chat_room_id', $survivor)->max('server_seq'));
        $this->assertSame(2700, DB::table('chat_messages')->where('chat_room_id', $survivor)->distinct()->count('server_seq'));
        $this->assertLessThan(10.0, $took, 'one UPDATE per merged room, not one per message');
    }

    public function test_up_twice_changes_nothing(): void
    {
        $this->build();
        $this->migration()->up();
        $once = $this->whereAre($this->rooms);

        $this->migration()->up();

        $this->assertSame($once, $this->whereAre($this->rooms));
    }
}
