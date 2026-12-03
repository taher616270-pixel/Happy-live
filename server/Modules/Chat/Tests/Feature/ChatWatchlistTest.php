<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use App\Support\RealtimeWatchlist;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Chat\Support\ChatPeers;
use Tests\TestCase;

/**
 * The chat tells the sign-in whose online / offline to watch: the people the user has a private conversation with, never a group,
 * never himself, newest conversation first.
 */
final class ChatWatchlistTest extends TestCase
{
    use \Modules\Chat\Tests\Support\OpensChatSwitches;
    use DatabaseTransactions;

    public function test_the_peers_are_the_other_side_of_the_private_rooms_newest_first_and_never_a_group(): void
    {
        [$me, $old, $new, $stranger, $groupMate] = User::factory()->count(5)->create()->all();
        $room = fn (int $a, ?int $b, string $at) => DB::table('chat_rooms')->insert([
            'user_id' => $a, 'user_id2' => $b, 'type' => $b === null ? 'group' : 'friends', 'created_at' => $at, 'updated_at' => $at,
        ]);
        $room($me->id, $old->id, '2026-01-01 10:00:00');
        $room($new->id, $me->id, '2026-02-01 10:00:00');
        $room($stranger->id, $groupMate->id, '2026-03-01 10:00:00');
        $room($groupMate->id, null, '2026-04-01 10:00:00');

        $this->assertSame([$new->id, $old->id], ChatPeers::of($me->id));
    }

    public function test_the_sign_in_gets_them_through_the_base_watchlist(): void
    {
        [$me, $peer] = User::factory()->count(2)->create()->all();
        DB::table('chat_rooms')->insert(['user_id' => $me->id, 'user_id2' => $peer->id, 'type' => 'friends', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertContains((string) $peer->id, RealtimeWatchlist::idsFor($me));
    }
}
