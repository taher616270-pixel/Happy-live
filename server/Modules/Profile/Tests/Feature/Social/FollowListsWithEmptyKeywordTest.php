<?php

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Regression: scopeFitterByUid('') matches nothing (IdSearch::startsWith returns '' under
 * MIN_LIKE_LENGTH), so the following / followers / friends / visitors lists came back empty
 * whenever the app sent no search word. The filter must apply only to a non-empty word.
 */
class FollowListsWithEmptyKeywordTest extends TestCase
{
    use DatabaseTransactions;

    private User $me;
    private User $friendA;
    private User $friendB;
    private User $followed;
    private User $follower;
    private User $visitor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->create();
        [$this->friendA, $this->friendB, $this->followed, $this->follower, $this->visitor] =
            User::factory()->count(5)->create()->all();

        $this->follow($this->me, $this->friendA);
        $this->follow($this->friendA, $this->me);
        $this->follow($this->me, $this->friendB);
        $this->follow($this->friendB, $this->me);
        $this->follow($this->me, $this->followed);
        $this->follow($this->follower, $this->me);
        foreach ([$this->friendA, $this->friendB] as $f) {
            DB::table('f_profile__friendships')->insert(['user_a_id' => min($this->me->id, $f->id), 'user_b_id' => max($this->me->id, $f->id), 'created_at' => now(), 'updated_at' => now()]);
        }

        DB::table('profile_visitors')->insert([
            'user_id' => $this->me->id, 'visitor_id' => $this->visitor->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Sanctum::actingAs($this->me);
    }

    private function follow(User $from, User $to): void
    {
        DB::table('follows')->insert([
            'user_id' => $from->id, 'followed_user_id' => $to->id,
            'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ids(string $url): array
    {
        $json = $this->getJson($url)->assertOk()->json('data');
        $rows = $json['data'] ?? $json;

        return collect($rows)->pluck('id')->sort()->values()->all();
    }

    private function sorted(User ...$users): array
    {
        return collect($users)->pluck('id')->sort()->values()->all();
    }

    public static function emptyKeywordForms(): array
    {
        return ['no keywords param' => [''], 'empty keywords' => ['&keywords='], 'blank keywords' => ['&keywords=%20%20']];
    }

    #[DataProvider('emptyKeywordForms')]
    public function test_relations_lists_return_everyone_with_an_empty_keyword(string $suffix): void
    {
        $this->assertSame($this->sorted($this->friendA, $this->friendB, $this->followed), $this->ids('api/relations?type=1' . $suffix));
        $this->assertSame($this->sorted($this->friendA, $this->friendB, $this->follower), $this->ids('api/relations?type=2' . $suffix));
        $this->assertSame($this->sorted($this->friendA, $this->friendB), $this->ids('api/relations?type=3' . $suffix));
    }

    #[DataProvider('emptyKeywordForms')]
    public function test_visitors_list_returns_the_visitor_with_an_empty_keyword(string $suffix): void
    {
        $this->assertSame($this->sorted($this->visitor), $this->ids('api/profile/visitors?' . ltrim($suffix, '&')));
    }

    /** A word that does NOT match every member, so a dropped filter shows: 4 digits of one member's uid (UID add-on), or his whole id (exact match, no UID add-on). */
    private function narrowingWord(User ...$members): array
    {
        if (! \App\Support\Identity\UserNumber::hasUid()) {
            return [(string) $members[0]->id, [$members[0]->id]];
        }

        foreach ($members as $m) {
            $word = substr((string) $m->uid, 0, 4);
            $hits = collect($members)->filter(fn (User $o) => str_starts_with((string) $o->uid, $word))->pluck('id')->sort()->values()->all();
            if (count($hits) < count($members)) {
                return [$word, $hits];
            }
        }
        $this->markTestSkipped('all members share one 4-digit uid prefix');
    }

    public static function narrowedLists(): array
    {
        return [
            'following (type=1)' => ['api/relations?type=1&keywords=', ['friendA', 'friendB', 'followed']],
            'followers (type=2)' => ['api/relations?type=2&keywords=', ['friendA', 'friendB', 'follower']],
            'friends (type=3)' => ['api/relations?type=3&keywords=', ['friendA', 'friendB']],
            'visitors' => ['api/profile/visitors?keywords=', ['visitor', 'visitor']],
        ];
    }

    #[DataProvider('narrowedLists')]
    public function test_a_keyword_still_narrows_each_list_to_the_matching_user(string $url, array $names): void
    {
        $members = array_map(fn (string $n) => $this->$n, array_values(array_unique($names)));
        if (count($members) === 1) {
            // visitors: add a second visitor so the keyword has someone to exclude
            $other = User::factory()->create();
            DB::table('profile_visitors')->insert([
                'user_id' => $this->me->id, 'visitor_id' => $other->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $members[] = $other;
        }

        [$word, $expected] = $this->narrowingWord(...$members);

        $this->assertSame($expected, $this->ids($url . $word));
    }
}
