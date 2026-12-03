<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\SpecialId\Entities\SpecialIdNumber;
use Tests\TestCase;

/**
 * Owner 2026-11-29 (tracker 142): the friend search (the CP send sheet) finds a friend by name, by uid, by the special id he wears and by the one he changed
 * away from, among friends only, and never by the internal users.id.
 */
final class FriendSearchSpecialIdTest extends TestCase
{
    use DatabaseTransactions;

    private function befriend(User $a, User $b): void
    {
        DB::table('f_profile__friendships')->insert(['user_a_id' => min($a->id, $b->id), 'user_b_id' => max($a->id, $b->id), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function number(string $value, int $holder, int $startedAt, int $endsAt): SpecialIdNumber
    {
        return SpecialIdNumber::create([
            'value' => $value, 'price' => 1, 'days' => 30, 'enable' => 1, 'for_sale' => 1,
            'holder_user_id' => $holder, 'source' => 'buy', 'received_at' => now(), 'started_at' => $startedAt, 'ends_at' => $endsAt,
        ]);
    }

    private function history(int $userId, int $wareId, int $status): void
    {
        DB::table('special_id_histories')->insert(['user_id' => $userId, 'ware_id' => $wareId, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** a user who wore $old, changed to $new and still holds both (the new one is worn) */
    private function wearer(string $old, string $new): User
    {
        $user = User::factory()->create();
        $a = $this->number($old, $user->id, time() - 5 * 86400, time() + 86400);
        $b = $this->number($new, $user->id, time() - 86400, time() + 86400);
        $this->history($user->id, $a->id, 0);
        $this->history($user->id, $b->id, 1);
        DB::table('user_special_ids')->insert(['user_id' => $user->id, 'ware_id' => $b->id, 'value' => $new, 'created_at' => now(), 'updated_at' => now()]);

        return $user;
    }

    /** @return list<int> */
    private function found(User $me, string $typed): array
    {
        \Laravel\Sanctum\Sanctum::actingAs($me);

        $r = $this->getJson('/api/search/user-friends?keywords=' . urlencode($typed)); $this->assertSame(200, $r->status(), $r->getContent());

        return collect($r->json('data.user'))->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    public function test_a_friend_is_found_by_the_special_id_he_wears_and_by_the_one_he_changed_from_and_a_stranger_is_not(): void
    {
        $me = User::factory()->create();
        $tag = random_int(10000, 99999);
        $friend = $this->wearer('FSO' . $tag, 'FSN' . $tag);
        $stranger = $this->wearer('FXO' . $tag, 'FXN' . $tag);
        $this->befriend($me, $friend);

        $this->assertSame([$friend->id], $this->found($me, 'FSN' . $tag), 'worn');
        $this->assertSame([$friend->id], $this->found($me, 'fso' . $tag), 'changed from, any case');
        $this->assertSame([], $this->found($me, 'FXN' . $tag), 'a non-friend wearing it');
        $this->assertSame([], $this->found($me, 'FXO' . $tag), 'a non-friend, changed from');
    }

    public function test_a_number_that_is_only_a_users_internal_id_finds_nobody(): void
    {
        $me = User::factory()->create();
        $friend = User::factory()->create(['uid' => 'ZQ' . random_int(100000, 999999)]);
        $this->befriend($me, $friend);

        $this->assertSame([], $this->found($me, (string) $friend->id));
        $this->assertSame([$friend->id], $this->found($me, (string) $friend->uid), 'the uid still finds him');
        $this->assertSame([$friend->id], $this->found($me, (string) $friend->name), 'and the name');
    }
}
