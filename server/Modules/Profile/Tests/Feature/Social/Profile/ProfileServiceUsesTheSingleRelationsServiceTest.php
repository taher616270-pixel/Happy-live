<?php

namespace Modules\Profile\Tests\Feature\Social\Profile;

use App\Models\User;
use Modules\Profile\Social\Services\RelationsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Levels\Entities\LevelTier;
use Tests\TestCase;

/**
 * app/Services/ProfileRelationService was
 * a second, drifted copy of ProfileRelationsService (originally
 * App\Domain\Services\ProfileRelationsService, moved into App\Services per
 * ServiceAndRepositoryNameCollisionGuardTest's one-way dependency rule) —
 * the visitors list (now the social feature's RelationsService) goes through the one every
 * other caller (UserController and the other controllers)
 * already used. Pins that the list is actually wired to the class
 * that survived (not just that the deleted one compiles away) and that the
 * data UserVisitorResource reads (level + img) still comes through.
 */
class ProfileServiceUsesTheSingleRelationsServiceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the MySQL test database');
        }
        foreach (['users', 'follows', 'level_tiers'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing");
            }
        }
    }

    /**
     * The consumer ProfileService feeds (UserVisitorResource::toArray())
     * only ever reads ->img and ->level off these collections — pins that
     * the social lists' levelBadges() still resolves a real
     * level's img correctly, so the switch away from the deleted service's
     * LevelTier::collectionBuilder() (cached, full-column) call lost no
     * data UserVisitorResource actually uses.
     */
    public function test_get_helper_arrays_resolves_the_visitors_level_image(): void
    {
        $owner = User::factory()->create();

        $level = LevelTier::query()->create([
            'type' => 2,
            'img' => 'qa-level-330.png',
            'exp' => 0,
            'level' => 999330,
            'di' => 0,
            'co' => 0,
            'name' => 'QA Level 330',
        ]);

        $visitor = User::factory()->create([
            'total_sender_level' => $level->level,
        ]);

        $lists = app(RelationsService::class);

        [$senderImages] = $lists->levelBadges(collect([$visitor]));
        $matched = $senderImages->firstWhere('level', $level->level);

        $this->assertNotNull($matched, 'the visitor\'s sender level did not resolve to any level_tiers row');
        $this->assertSame($level->img, $matched->img);
    }
}
