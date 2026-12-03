<?php

namespace Modules\Profile\Tests\Feature\Social\Providers;

use App\Models\User;
use App\Support\UserInfoSections;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Profile\Social\Repositories\FollowRepository;
use Tests\Support\CapturesScreenRelations;
use Tests\Support\UserInfoSectionsRegistry;
use Tests\TestCase;

/**
 * What the relations list (the followers / following screen) asks the database to load: with every feature installed it is exactly what it
 * was before the features started registering their own names. The follow repository is replaced by one that only records the relations it was
 * asked for (constructor skipped).
 */
class RelationsListScreenLoadTest extends TestCase
{
    use \Modules\Profile\Tests\Support\RequiresFeatures;
    use DatabaseTransactions;
    use CapturesScreenRelations;

    protected function tearDown(): void
    {
        UserInfoSections::flush();
        UserInfoSectionsRegistry::restore();
        parent::tearDown();
    }

    private function relationsListWith(User $user): array
    {
        $follow = new class extends FollowRepository {
            public array $seen = [];

            public function __construct() {}

            public function getFollowing(User $user, array $with = [], $keyword = null)
            {
                $this->seen = $with;

                return collect([]);
            }
        };

        $service = app()->make(\Modules\Profile\Social\Services\RelationsService::class, ['followRepository' => $follow]);
        $service->list($user, 1, '');

        return $follow->seen;
    }

    public function test_the_relations_list_loads_what_it_always_loaded(): void
    {
        $this->requireFeatures('Vip', 'Mall');
        $with = $this->relationsListWith(User::factory()->create());

        $this->assertSame(
            ['UserVip', 'chatRoomsAsUser', 'chatRoomsAsUser2', 'followPacks', 'followedByAuthUser', 'followerByAuthUser', 'packs', 'profile:id,user_id,avatar', 'ware'],
            $this->names($with)
        );
        $this->assertInstanceOf(\Closure::class, $with['chatRoomsAsUser']);
        $this->assertInstanceOf(\Closure::class, $with['chatRoomsAsUser2']);
    }

    public function test_a_feature_registered_name_reaches_the_relations_list_query(): void
    {
        UserInfoSections::relations('relations_list', 'qa', fn (array $ctx) => ['qa_' . $ctx['user_id'] => fn () => 1]);
        $user = User::factory()->create();

        $this->assertArrayHasKey('qa_' . $user->id, $this->relationsListWith($user), 'the closure got the screen context (user_id)');
    }
}
