<?php

namespace Modules\Mall\Tests\Feature\Packs;

use App\Models\User;
use Modules\Mall\Services\Packs\ActivePrivilegeReader;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#607: the one reader of the privilege a user is wearing per type. Worn (is_used = 1)
 * and still held (expire = 0 or in the future), the one worn last wins (updated_at desc, id desc), packs only -
 * users.dress_N is never read - and the cost is two queries for the whole crowd.
 */
class ActivePrivilegeReaderTest extends TestCase
{
    use DatabaseTransactions;

    private int $seq = 0;

    private function user(array $attrs = []): User
    {
        $id = DB::table('users')->insertGetId($attrs + [
            'name' => 'i607-r' . ++$this->seq, 'uid' => random_int(10000000, 99999999) . $this->seq, 'coin_balance' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::withoutProfileAppends()->findOrFail($id);
    }

    private function ware(int $type, string $name = null): int
    {
        return DB::table('wares')->insertGetId([
            'name' => $name ?? "i607-w{$type}-" . ++$this->seq, 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type,
            'get_type' => 4, 'price' => 1, 'expire' => 30, 'num' => 1, 'show_img' => 's.png',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function pack(User $user, int $type, int $wareId, array $attrs = []): int
    {
        return DB::table('packs')->insertGetId($attrs + [
            'user_id' => $user->id, 'type' => $type, 'get_type' => 4, 'target_id' => $wareId, 'num' => 1, 'days' => 30,
            'expire' => 0, 'is_used' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function queries(callable $run): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $run();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    public function test_the_pack_worn_last_wins(): void
    {
        $user = $this->user();
        $old = $this->ware(5);
        $new = $this->ware(5);
        $this->pack($user, 5, $old, ['updated_at' => now()->subDay()]);
        $this->pack($user, 5, $new, ['updated_at' => now()]);

        $this->assertSame($new, ActivePrivilegeReader::for([$user])->ware($user->id, 5)->id);
    }

    public function test_an_older_pack_worn_again_beats_a_newer_id_worn_earlier(): void
    {
        $user = $this->user();
        $oldId = $this->ware(5);
        $newId = $this->ware(5);
        // the pack with the LOWER id was worn most recently, by updated_at alone (no worn_at yet)
        $this->pack($user, 5, $oldId, ['updated_at' => now()]);
        $this->pack($user, 5, $newId, ['updated_at' => now()->subDay()]);

        $this->assertSame($oldId, ActivePrivilegeReader::for([$user])->ware($user->id, 5)->id, 'the id, not the wear date, decided');
    }

    public function test_worn_at_decides_when_it_is_set_whatever_updated_at_and_the_id_say(): void
    {
        $user = $this->user();
        $wornLast = $this->ware(5);
        $other = $this->ware(5);
        // lower id, OLDER updated_at, but worn_at is the newest wear
        $this->pack($user, 5, $wornLast, ['updated_at' => now()->subDays(5), 'worn_at' => now()]);
        $this->pack($user, 5, $other, ['updated_at' => now()->subHour(), 'worn_at' => now()->subDay()]);

        $this->assertSame($wornLast, ActivePrivilegeReader::for([$user])->ware($user->id, 5)->id);
    }

    public function test_a_row_without_worn_at_competes_on_updated_at_against_one_that_has_it(): void
    {
        $user = $this->user();
        $legacyNewer = $this->ware(5);
        $wornEarlier = $this->ware(5);
        $this->pack($user, 5, $wornEarlier, ['updated_at' => now()->subDays(3), 'worn_at' => now()->subDays(2)]);
        $this->pack($user, 5, $legacyNewer, ['updated_at' => now()->subHour(), 'worn_at' => null]);

        $this->assertSame($legacyNewer, ActivePrivilegeReader::for([$user])->ware($user->id, 5)->id, 'a legacy row (worn_at NULL) did not fall back to updated_at');
    }

    public function test_a_tie_on_updated_at_goes_to_the_newest_id(): void
    {
        $user = $this->user();
        $first = $this->ware(5);
        $second = $this->ware(5);
        $at = now()->subHour();
        $this->pack($user, 5, $first, ['updated_at' => $at]);
        $this->pack($user, 5, $second, ['updated_at' => $at]);

        $this->assertSame($second, ActivePrivilegeReader::for([$user])->ware($user->id, 5)->id);
    }

    public function test_a_pack_that_is_not_worn_is_ignored_even_if_it_is_the_newest(): void
    {
        $user = $this->user();
        $worn = $this->ware(4);
        $off = $this->ware(4);
        $this->pack($user, 4, $worn, ['updated_at' => now()->subDay()]);
        $this->pack($user, 4, $off, ['updated_at' => now(), 'is_used' => 0]);

        $this->assertSame($worn, ActivePrivilegeReader::for([$user])->ware($user->id, 4)->id);
    }

    public function test_expired_and_unstarted_packs_are_not_held_and_permanent_and_future_ones_are(): void
    {
        $user = $this->user();
        $expired = $this->ware(5);
        $unstarted = $this->ware(6);
        $future = $this->ware(4);
        $permanent = $this->ware(28);
        $this->pack($user, 5, $expired, ['expire' => time() - 60]);
        $this->pack($user, 6, $unstarted, ['expire' => null]);
        $this->pack($user, 4, $future, ['expire' => time() + 3600]);
        $this->pack($user, 28, $permanent, ['expire' => 0]);

        $found = ActivePrivilegeReader::for([$user]);

        $this->assertNull($found->pack($user->id, 5), 'an expired pack counted');
        $this->assertNull($found->pack($user->id, 6), 'an unstarted pack (expire NULL) counted: User::packs() does not hold it either');
        $this->assertSame($future, $found->ware($user->id, 4)->id);
        $this->assertSame($permanent, $found->ware($user->id, 28)->id);
    }

    public function test_users_dress_columns_are_never_read(): void
    {
        $worn = $this->ware(5);
        $stale = $this->ware(5);
        $user = $this->user(['dress_2' => $stale]);
        $this->pack($user, 5, $worn);
        $this->pack($user, 5, $stale, ['is_used' => 0]);

        $this->assertSame($worn, ActivePrivilegeReader::for([$user])->ware($user->id, 5)->id, 'dress_2 decided the answer');

        $none = $this->user(['dress_2' => $stale]);
        $this->assertNull(ActivePrivilegeReader::for([$none])->pack($none->id, 5), 'dress_2 alone produced a privilege');
    }

    public function test_only_the_asked_for_types_are_returned_and_the_store_kinds_are_the_defaults(): void
    {
        $user = $this->user();
        foreach ([4, 5, 6, 7, 12, 17, 18, 28, 13] as $type) {
            $this->pack($user, $type, $this->ware($type));
        }

        $defaults = ActivePrivilegeReader::for([$user]);
        foreach ([4, 5, 6, 7, 12, 17, 18, 28] as $type) {
            $this->assertNotNull($defaults->pack($user->id, $type), "type {$type} is missing from the defaults");
        }
        $this->assertNull($defaults->pack($user->id, 13), 'a type nobody asked for came back');

        $only = ActivePrivilegeReader::for([$user], [5]);
        $this->assertNotNull($only->pack($user->id, 5));
        $this->assertNull($only->pack($user->id, 4));
        $this->assertSame([5], $only->types());
    }

    public function test_the_cost_is_two_queries_for_one_user_or_for_a_crowd(): void
    {
        $crowd = [];
        for ($i = 0; $i < 5; $i++) {
            $u = $this->user();
            foreach ([4, 5, 6, 28] as $type) {
                $this->pack($u, $type, $this->ware($type));
            }
            $crowd[] = $u;
        }

        $one = $this->queries(fn () => ActivePrivilegeReader::for([$crowd[0]]));
        $many = $this->queries(fn () => ActivePrivilegeReader::for($crowd));

        $this->assertSame(2, $one);
        $this->assertSame(2, $many, 'the cost grew with the crowd');
    }

    public function test_the_relation_is_set_on_every_model_and_reading_it_never_queries(): void
    {
        $with = $this->user();
        $without = $this->user();
        $this->pack($with, 5, $this->ware(5));
        $this->pack($with, 28, $this->ware(28));

        ActivePrivilegeReader::for([$with, $without]);

        $reads = $this->queries(function () use ($with, $without) {
            $this->assertCount(2, $with->activePrivileges);
            $this->assertCount(0, $without->activePrivileges);
            $this->assertSame(5, (int) $with->activePrivileges->firstWhere('type', 5)->ware->type);
        });

        $this->assertTrue($with->relationLoaded('activePrivileges'));
        $this->assertTrue($without->relationLoaded('activePrivileges'), 'a user who wears nothing would lazy-load');
        $this->assertSame(0, $reads);
    }

    public function test_a_deleted_pack_is_ignored(): void
    {
        $user = $this->user();
        $id = $this->pack($user, 5, $this->ware(5));
        DB::table('packs')->where('id', $id)->update(['deleted_at' => now()]);

        $this->assertNull(ActivePrivilegeReader::for([$user])->pack($user->id, 5));
    }

    public function test_ids_work_like_models_and_nothing_to_read_costs_nothing(): void
    {
        $user = $this->user();
        $ware = $this->ware(6);
        $this->pack($user, 6, $ware);

        $this->assertSame($ware, ActivePrivilegeReader::for([$user->id])->ware($user->id, 6)->id);
        $this->assertSame(0, $this->queries(fn () => ActivePrivilegeReader::for([])));
        $this->assertSame(0, $this->queries(fn () => ActivePrivilegeReader::for([$user], [])));
        $this->assertSame(0, $this->queries(fn () => ActivePrivilegeReader::for([0, -3])));
    }

    public function test_each_user_gets_their_own_winner(): void
    {
        $a = $this->user();
        $b = $this->user();
        $wa = $this->ware(5);
        $wb = $this->ware(5);
        $this->pack($a, 5, $wa);
        $this->pack($b, 5, $wb);

        $found = ActivePrivilegeReader::for([$a, $b]);

        $this->assertSame($wa, $found->ware($a->id, 5)->id);
        $this->assertSame($wb, $found->ware($b->id, 5)->id);
        $this->assertSame(1, $found->forUser($a->id)->count());
    }
}
