<?php

namespace Modules\Profile\Tests\Feature\Social\Regression;

use App\Models\User;
use App\Support\UserInfoSections;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * GET relations?type=1 and type=2 answered 500 on a server without the features that own `ware`, `UserVip` and the chat relations:
 * the profile's lists eager-loaded those names (RelationNotFoundException: undefined relationship [ware] on [App\Models\User]) the moment a
 * list held a person (an empty list loaded nothing, so it passed). The profile loads its own relations only; a feature that wants one more in
 * the people lists registers it with UserInfoSections::relations('relations_list', '<feature>', [...]).
 */
class PeopleListsLoadOnlyTheirOwnRelationsTest extends TestCase
{
    use DatabaseTransactions;

    private const FOREIGN = ['ware', 'UserVip', 'chatRoomsAsUser', 'chatRoomsAsUser2'];

    private array $held = [];

    private array $heldSections = [];

    protected function setUp(): void
    {
        parent::setUp();

        // a server that carries none of the features the names belong to
        $resolvers = new \ReflectionProperty(\Illuminate\Database\Eloquent\Model::class, 'relationResolvers');
        $this->held = $resolvers->getValue();
        $all = $this->held;
        foreach (self::FOREIGN as $name) {
            unset($all[User::class][$name]);
        }
        $resolvers->setValue(null, $all);

        // ...and none of those features has asked the lists for a relation (Vip registers its own when it is installed): a test of the profile
        // alone starts from the lists with nothing registered, and the stand-in below is the only one
        $registry = new \ReflectionProperty(UserInfoSections::class, 'relations');
        $this->heldSections = $registry->getValue();
        $sections = $this->heldSections;
        $sections['relations_list'] = [];
        $sections['visitors_list'] = [];
        $registry->setValue(null, $sections);
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(\Illuminate\Database\Eloquent\Model::class, 'relationResolvers'))->setValue(null, $this->held);
        (new \ReflectionProperty(UserInfoSections::class, 'relations'))->setValue(null, $this->heldSections);

        parent::tearDown();
    }

    /** @return array{0:User,1:User,2:User} me, a person I follow, a person who follows me */
    private function people(): array
    {
        $me = User::factory()->create();
        [$followed, $follower] = User::factory()->count(2)->create()->all();
        foreach ([[$me, $followed], [$follower, $me]] as [$from, $to]) {
            DB::table('follows')->insert(['user_id' => $from->id, 'followed_user_id' => $to->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('profile_visitors')->insert(['user_id' => $me->id, 'visitor_id' => $follower->id, 'created_at' => now(), 'updated_at' => now()]);
        Sanctum::actingAs($me);

        return [$me, $followed, $follower];
    }

    private function ids(string $url): array
    {
        return collect($this->getJson($url)->assertOk()->json('data'))->pluck('id')->all();
    }

    public function test_the_profile_alone_answers_every_list_that_holds_a_person(): void
    {
        [, $followed, $follower] = $this->people();

        $this->assertSame([$followed->id], $this->ids('api/relations?type=1'));
        $this->assertSame([$follower->id], $this->ids('api/relations?type=2'));
        $this->assertSame([$follower->id], $this->ids('api/profile/visitors'));
    }

    public function test_a_relation_a_feature_registers_for_the_lists_is_loaded(): void
    {
        [, $followed] = $this->people();
        User::resolveRelationUsing('aStandInRelation', fn (User $u) => $u->hasMany(\Modules\Profile\Social\Entities\Follow::class, 'user_id'));
        UserInfoSections::relations('relations_list', 'a_stand_in', ['aStandInRelation']);

        $service = app(\Modules\Profile\Social\Services\RelationsService::class);
        $page = $service->list(User::findOrFail(auth()->id()), 1)->resource;

        $this->assertTrue($page->first()->relationLoaded('aStandInRelation'));
        $this->assertSame($followed->id, $page->first()->id);
    }
}
