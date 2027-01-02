<?php

namespace Modules\Family\Tests\Feature;

use Modules\Family\Tests\Support\BaseFactoryColumns;
use App\Models\User;
use App\Support\FeatureCalls;
use App\Support\KnownRelations;
use App\Support\UserExtensions;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyUser;
use Modules\Family\Providers\FamilyServiceProvider;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * Each way the base reaches the families (user payload keys, feature calls, the relations the provider registers)
 * gives the full answer with real family rows; and with the registrations gone (a base without the families) the keys
 * are left out and the calls answer their defaults.
 */
class FamilyPortsKeepTheOldAnswersTest extends TestCase
{
    use BaseFactoryColumns;
    use AppliesPanelBans;
    use DatabaseTransactions;

    private User $owner;

    private User $member;

    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();
        User::$withoutAppends = false;

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }

        $this->owner = $this->appUser();
        $this->member = $this->appUser();
        $this->family = Family::query()->create([
            'name' => 'ports-' . uniqid(), 'introduce' => 'x', 'notice' => 'y', 'user_id' => $this->owner->id,
            'num' => 20, 'image' => 'families/x.png', 'status' => 1,
        ]);
        foreach ([[$this->owner, 2], [$this->member, 0]] as [$user, $type]) {
            FamilyUser::query()->create(['user_id' => $user->id, 'family_id' => $this->family->id, 'user_type' => $type, 'status' => 1]);
            DB::table('users')->where('id', $user->id)->update(['family_id' => $this->family->id]);
        }
        $this->member = User::query()->findOrFail($this->member->id);
    }

    protected function tearDown(): void
    {
        // the registrations the tests below take away are put back for the tests that follow
        FamilyServiceProvider::registerFeatureCalls();
        FamilyServiceProvider::registerUserPayloads();
        parent::tearDown();
    }

    public function test_the_relations_the_user_model_used_to_define_are_registered_by_the_provider(): void
    {
        $this->assertSame($this->family->id, $this->member->family->id);
        $this->assertSame($this->family->id, $this->member->hasFamily->id);
        $this->assertSame($this->family->id, $this->owner->user_family->id);
        $this->assertSame(0, (int) $this->member->familyType->user_type);
        $this->assertSame([], KnownRelations::of(User::class, ['nobodyKnowsThis']));
        $this->assertSame(['family'], KnownRelations::of(User::class, ['family']));
        $this->assertSame('families', UserExtensions::registered()['attributes']['is_family_admin']);
    }

    public function test_the_family_flags_of_a_member_are_the_ones_the_accessors_gave(): void
    {
        $this->assertFalse($this->member->is_family_admin);
        $this->assertFalse($this->member->is_family_owner);
        $this->assertTrue($this->owner->is_family_owner);
        FamilyUser::query()->where('user_id', $this->member->id)->update(['user_type' => 1]);
        $this->assertTrue(User::query()->findOrFail($this->member->id)->is_family_admin);
    }

    public function test_the_user_resources_get_their_family_part_by_key_with_the_old_shapes(): void
    {
        $resource = new \stdClass();

        $mine = UserPayload::extras($resource, 'my_data', $this->member);
        $this->assertSame($this->family->id, (int) $mine['family_id']);
        $this->assertSame(['owner_id', 'family_name', 'max_num', 'img', 'num_of_members', 'level', 'top_stars'], array_keys($mine['family_data']));
        $this->assertSame(2, $mine['family_data']['num_of_members'], 'the active members plus the owner, as FamilyResource counts them');
        $this->assertArrayHasKey('family_price', $mine);

        $profile = UserPayload::extras($resource, 'data_user', $this->member);
        $this->assertSame(['id', 'owner_id', 'family_name', 'max_num', 'img', 'num_of_members', 'level'], array_keys($profile['family_data']));

        $v1 = UserPayload::extras($resource, 'user_v1', $this->member);
        $this->assertSame($this->family->id, (int) $v1['family_id']);
        $this->assertSame(['owner_id', 'family_name', 'img', 'num_of_members'], array_keys($v1['family_data']));

        $v2 = UserPayload::extras($resource, 'user_v2', $this->member);
        $this->assertSame($this->family->id, (int) $v2['family_id']);
        $this->assertSame(['owner_id', 'family_name', 'img', 'num_of_members'], array_keys($v2['family_data']));

        $none = User::query()->findOrFail($this->appUser()->id);
        $this->assertNull(UserPayload::extras($resource, 'my_data', $none)['family_data']);
        $this->assertNull(UserPayload::extras($resource, 'user_v1', $none)['family_data']);
    }


    public function test_the_one_public_read_gives_the_family_of_a_user_or_null(): void
    {
        $card = FeatureCalls::call('family.card', 'default', $this->member->id);
        $this->assertSame(['id', 'name', 'image', 'owner_id', 'members', 'level'], array_keys($card));
        $this->assertSame($this->family->id, $card['id']);
        $this->assertSame($this->owner->id, $card['owner_id']);
        $this->assertSame(2, $card['members'], 'one member plus the owner');
        $this->assertNull(FeatureCalls::call('family.card', 'default', $this->appUser()->id));
    }

    public function test_the_milestones_job_asks_for_the_owners_through_the_feature(): void
    {
        $query = FeatureCalls::call('family.owners', User::query()->whereRaw('1=0'));
        $this->assertContains($this->member->id, $query->pluck('id')->all());
    }

    public function test_without_the_feature_the_keys_are_left_out_and_the_calls_answer_their_defaults(): void
    {
        UserPayload::flush();
        FeatureCalls::flush();

        $this->assertSame([], UserPayload::extras(new \stdClass(), 'my_data', $this->member));
        $this->assertSame([], UserPayload::extras(new \stdClass(), 'user_v2', $this->member));
        $this->assertNull(FeatureCalls::call('family.gifts_received', null, collect(), 100));
    }
}
