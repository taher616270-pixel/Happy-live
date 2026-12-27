<?php

namespace Modules\AgencyApp\Tests\Feature\Ports;

use Modules\AgencyApp\Transformers\Api\V1\UserAgencyResource;
use App\Http\Resources\Api\V2\UserResource;
use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * W6 U3 / #1282, agencies side: the 'agency' block of the V2 user resource is the agencies' `agency_card` UserPayload part
 * (REAL AgencyAppServiceProvider, no flush) over real rows, and equals what the resource always gave:
 * UserAgencyResource::make($user->agency) -- id, name, status, image, member_count, owner card; and the empty resource for a user
 * without an agency.
 */
class AgencyCardUserPayloadRealRowsTest extends TestCase
{
    use DatabaseTransactions;

    private function agency(array $over = []): int
    {
        return DB::table('agencies')->insertGetId(array_merge([
            'type' => 1, 'status' => 1, 'name' => 'W6U3-' . uniqid(), 'img' => 'a.png', 'created_at' => now(), 'updated_at' => now(),
        ], $over));
    }

    private function v2(User $user): array
    {
        return json_decode((new UserResource($user))->response(request())->getContent(), true)['data'];
    }

    public function test_the_agencies_feature_registers_the_agency_card(): void
    {
        $this->assertArrayHasKey('agency', UserPayload::extras(null, 'user_v2', User::factory()->create()));
    }

    public function test_a_member_gets_the_agency_card_with_the_real_counts_and_the_owner(): void
    {
        $owner = User::factory()->create(['name' => 'Owner W6U3']);
        $agencyId = $this->agency(['name' => 'W6U3-Card', 'img' => 'card.png', 'status' => 1, 'app_owner_id' => $owner->id]);
        $member = User::factory()->create(['agency_id' => $agencyId]);
        User::factory()->count(2)->create(['agency_id' => $agencyId]);
        User::factory()->create(['agency_id' => $this->agency()]); // a member of another agency

        $card = $this->v2($member)['agency'];

        $this->assertSame($agencyId, $card['id']);
        $this->assertSame('W6U3-Card', $card['name']);
        $this->assertSame('card.png', $card['image']);
        $this->assertEquals(1, $card['status']);
        $this->assertSame(3, $card['member_count'], 'the members of this agency only');
        $this->assertSame($owner->id, $card['owner']['id']);
        $this->assertSame(['id', 'name', 'status', 'image', 'member_count', 'owner'], array_keys($card));
    }

    public function test_the_card_equals_the_resource_the_v2_user_always_used(): void
    {
        $owner = User::factory()->create();
        $agencyId = $this->agency(['app_owner_id' => $owner->id]);
        $member = User::factory()->create(['agency_id' => $agencyId]);

        $expected = json_decode(json_encode(UserAgencyResource::make($member->agency)->resolve()), true);

        $this->assertSame($expected, $this->v2($member)['agency']);
    }

    public function test_a_user_without_an_agency_gets_null_as_before(): void
    {
        $user = User::factory()->create(['agency_id' => 0]);

        $card = $this->v2($user);

        $this->assertArrayHasKey('agency', $card);
        $this->assertNull($card['agency'], 'a nested resource over nothing is null (what UserAgencyResource::make($this->agency) gave)');
    }

    public function test_the_card_follows_the_user_agency_and_not_the_viewer(): void
    {
        $first = $this->agency(['name' => 'W6U3-First']);
        $second = $this->agency(['name' => 'W6U3-Second']);
        $a = User::factory()->create(['agency_id' => $first]);
        $b = User::factory()->create(['agency_id' => $second]);

        $this->assertSame('W6U3-First', $this->v2($a)['agency']['name']);
        $this->assertSame('W6U3-Second', $this->v2($b)['agency']['name']);
    }
}
