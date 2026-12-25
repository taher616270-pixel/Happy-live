<?php

namespace Modules\VoiceRooms\Tests\Feature\Perf;

use Modules\VoiceRooms\Http\Controllers\Api\V1\Room\EnteranceController;
use Modules\VoiceRooms\Http\Resources\Api\V1\RoomVisitorsResource;
use App\Models\Language;
use Modules\Levels\Services\ListLevelBadges;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * How many queries it costs to render the frame / bubble / intro / special id
 * of the people in a room today. Each user holds one worn pack of every type 4, 5, 6 and 25, and users.dress_1..3
 * point at them, so every user has something to show.
 *
 * It is a measurement with a ceiling: PER_USER_CEILING is what the code costs now, and only goes DOWN. The single
 * reader (ActivePrivilegeReader::for(users, types), one query per table for the whole room) is meant to bring it to
 * zero; lowering the number is how that is proved.
 */
#[Group('needs:Badge')]
#[Group('needs:Levels')]
class ActivePrivilegeQueryCountTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Badge', 'Levels');
    }

    use DatabaseTransactions;

    /** queries added by every extra user, measured */
    private const PER_USER_CEILING = ['usersRoom' => 0.5, 'roomUsersList' => 2];

    /** @return list<int> ids of $n users, each wearing a pack of types 4/5/6/25 */
    private function room(int $n): array
    {
        $wares = [];
        foreach ([4, 5, 6, 25] as $type) {
            $wares[$type] = DB::table('wares')->insertGetId([
                'name' => "i607-{$type}", 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4,
                'price' => 1, 'expire' => 30, 'num' => 1, 'img1' => "a{$type}.png", 'img2' => "b{$type}.png",
                'show_img' => "s{$type}.png", 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $ids = [];
        for ($i = 0; $i < $n; $i++) {
            $id = DB::table('users')->insertGetId([
                'name' => "i607-u{$i}", 'uid' => random_int(10000000, 99999999) . $i, 'coin_balance' => 0,
                'dress_1' => $wares[4], 'dress_2' => $wares[5], 'dress_3' => $wares[6],
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($wares as $type => $wareId) {
                DB::table('packs')->insert([
                    'user_id' => $id, 'type' => $type, 'get_type' => 4, 'target_id' => $wareId, 'num' => 1, 'days' => 30,
                    'expire' => 0, 'is_used' => 1, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $ids[] = $id;
        }

        return $ids;
    }

    private function queries(callable $render): int
    {
        $count = 0;
        DB::listen(function () use (&$count) {
            $count++;
        });
        $render();

        return $count;
    }

    private function usersRoomEndpoint(array $ids): int
    {
        return $this->queries(function () use ($ids) {
            $response = app(EnteranceController::class)->usersRoom(new Request(['users_ids' => $ids]));
            json_encode($response->getData());
        });
    }

    private function roomUsersList(array $ids): int
    {
        return $this->queries(function () use ($ids) {
            $users = app(\Modules\VoiceRooms\Domain\Repositories\RoomUsersRepository::class)->usersRoom($ids)->get();
            [$sender, $received] = app(ListLevelBadges::class)->getLevelsSenderAndReceiver($users);
            RoomVisitorsResource::initializeData($sender, $received, [], 0);
            json_encode(RoomVisitorsResource::collection($users)->resolve());
            RoomVisitorsResource::clear();
        });
    }

    public function test_the_room_user_list_query_count_does_not_grow_with_the_crowd_beyond_the_ceiling(): void
    {
        $small = $this->room(5);
        $large = $this->room(20);

        foreach (['usersRoom' => 'usersRoomEndpoint', 'roomUsersList' => 'roomUsersList'] as $label => $method) {
            $this->{$method}($small); // warm: caches, languages, level tables
            $atFive = $this->{$method}($small);
            $atTwenty = $this->{$method}($large);
            $perUser = ($atTwenty - $atFive) / 15;

            fwrite(STDERR, sprintf("\n[#607 %s] 5 users = %d queries, 20 users = %d queries, +%.2f per user\n", $label, $atFive, $atTwenty, $perUser));

            $this->assertLessThanOrEqual(
                self::PER_USER_CEILING[$label],
                $perUser,
                "{$label}: {$atTwenty} queries for 20 users ({$atFive} for 5) is a per-user cost above the ceiling"
            );
        }
    }

    public function test_the_ids_are_only_wearing_one_pack_per_type_so_the_count_is_about_the_reader_not_the_data(): void
    {
        $ids = $this->room(3);

        $this->assertSame(12, (int) DB::table('packs')->whereIn('user_id', $ids)->count());
        $this->assertSame(3, (int) DB::table('packs')->whereIn('user_id', $ids)->where('type', 25)->where('is_used', 1)->count());
    }
}
