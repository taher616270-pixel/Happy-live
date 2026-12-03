<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\User;
use App\Support\SearchFilters;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The block guards of the two features that keep a block (chat, social): nobody blocks himself or a user that does not exist; and the
 * base search leaves out the people a feature's search.filter hides (the social block, both directions), asking no feature by name.
 */
final class BlockGuardsAndSearchFilterTest extends TestCase
{
    use \Modules\Profile\Tests\Support\RequiresFeatures;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_self_block_and_missing_user_are_refused_in_the_chat_and_in_the_social(): void
    {
        $this->requireFeatures('Chat');
        $me = User::factory()->create();
        Sanctum::actingAs($me);
        $missing = (int) User::query()->max('id') + 1000;

        foreach (['/api/black_list/add', '/api/relations/block'] as $url) {
            $this->postJson($url, ['user_id' => $me->id])->assertStatus(400);
            $this->postJson($url, ['user_id' => $missing])->assertStatus(400);
        }

        $this->assertSame(0, DB::table('chat_blocks')->where('user_id', $me->id)->count());
        $this->assertSame(0, DB::table('social_blocks')->where('user_id', $me->id)->count());
    }

    public function test_a_social_block_hides_both_people_from_each_others_search_ids(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->create()->all();
        Sanctum::actingAs($a);
        $this->postJson('/api/relations/block', ['user_id' => $b->id])->assertOk();

        $this->assertSame([$b->id], SearchFilters::excludedUserIds($a->id), 'the blocker does not find the blocked');
        $this->assertSame([$a->id], SearchFilters::excludedUserIds($b->id), 'nor the blocked the blocker');
        $this->assertSame([], SearchFilters::excludedUserIds($c->id));
    }

    public function test_the_filter_slot_merges_every_owner_and_a_throwing_filter_fails_the_search_closed(): void
    {
        SearchFilters::flush();
        SearchFilters::register('one', fn (int $u): array => [5, 7]);
        SearchFilters::register('two', fn (int $u): array => [7, 9]);
        $this->assertEqualsCanonicalizing([5, 7, 9], SearchFilters::excludedUserIds(1));

        SearchFilters::register('broken', function (int $u): array {
            throw new \RuntimeException('x');
        });
        try {
            SearchFilters::excludedUserIds(1);
            $this->fail('a filter that cannot answer must not let the search through');
        } catch (\RuntimeException $e) {
            $this->assertSame('x', $e->getMessage());
        }

        SearchFilters::flush();
        $this->assertSame([], SearchFilters::excludedUserIds(1), 'no feature, nobody hidden');
    }

    public function test_a_row_with_status_off_hides_nobody_and_a_hard_delete_takes_the_rows_with_it(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        DB::table('social_blocks')->insert(['user_id' => $a->id, 'from_uid' => $b->id, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame([], SearchFilters::excludedUserIds($a->id), 'a copied row that is off hides nobody from the search');
        $this->assertFalse(app(\Modules\Profile\Social\Services\SocialBlockService::class)->exists($a->id, $b->id), 'nor the profile');

        DB::table('social_blocks')->where('user_id', $a->id)->update(['status' => 1]);
        Cache::flush();
        $this->assertTrue(app(\Modules\Profile\Social\Services\SocialBlockService::class)->exists($b->id, $a->id));

        $b->forceDelete();
        $this->assertSame(0, DB::table('social_blocks')->where('user_id', $a->id)->orWhere('from_uid', $a->id)->count());
    }
}
