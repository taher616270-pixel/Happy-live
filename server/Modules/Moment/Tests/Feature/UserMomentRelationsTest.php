<?php

declare(strict_types=1);

namespace Modules\Moment\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Moment\Entities\Moment;
use Modules\Moment\Entities\MomentCommint;
use Modules\Moment\Entities\MomentLikes;
use Tests\TestCase;

/**
 * wave5 W5-3a: User.php no longer names the moments feature; the feature adds its four relations to the user from its
 * provider (moments, moment_likes, moment_comments, momentUserGift), under the same names and keys.
 */
final class UserMomentRelationsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_user_php_and_its_traits_do_not_name_the_moments_feature(): void
    {
        $src = file_get_contents(base_path('app/Models/User.php'));
        $this->assertStringNotContainsString('Modules\Moment', $src);
        $this->assertStringNotContainsString('MomentRelationshipTrait', $src);
        foreach (['moments', 'moment_likes', 'moment_comments', 'momentUserGift'] as $name) {
            $this->assertStringNotContainsString("function {$name}(", $src, $name);
        }
    }

    public function test_the_provider_gives_the_user_its_four_relations_with_the_same_keys(): void
    {
        $u = new User(['id' => 5]);
        $this->assertSame('moment.user_id', $u->moments()->getQualifiedForeignKeyName());
        $this->assertSame('moment_user_likes.user_id', $u->moment_likes()->getQualifiedForeignKeyName());
        $this->assertSame('moment_user_comments.user_id', $u->moment_comments()->getQualifiedForeignKeyName());
        $this->assertSame('moment_user_gifts.user_id', $u->momentUserGift()->getQualifiedForeignKeyName());
    }

    public function test_with_and_withcount_work_after_boot(): void
    {
        $author = User::factory()->create();
        $other = User::factory()->create();
        $m = Moment::query()->create(['user_id' => $author->id, 'description' => 'p']);
        Moment::query()->create(['user_id' => $other->id, 'description' => 'q']);
        MomentCommint::query()->create(['user_id' => $author->id, 'moment_id' => $m->id, 'comment' => 'c']);
        MomentLikes::query()->create(['user_id' => $author->id, 'moment_id' => $m->id]);

        $u = User::query()->withCount(['moments', 'moment_likes', 'moment_comments'])->with(['moments' => fn ($q) => $q->where('moment.created_at', '>', '2000-01-01')])->find($author->id);

        $this->assertSame(1, $u->moments_count);
        $this->assertSame(1, $u->moment_likes_count);
        $this->assertSame(1, $u->moment_comments_count);
        $this->assertSame([$m->id], $u->moments->pluck('id')->all());
    }
}
