<?php

namespace Modules\Family\Tests\Feature;

use App\Models\User;
use App\Models\UserNotificationPref;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyUser;
use Modules\Family\Services\FamilyNotifications;
use Modules\Family\Tests\Support\BaseFactoryColumns;
use Modules\Family\Tests\Support\PlantsFamilyTemplates;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * Over HTTP, the way the app asks: the user whose join request is refused is told, and every member of a deleted family is told,
 * its owner and the ones who only asked to join left out. Both are membership messages, so the user's switch for that type silences them.
 */
class FamilyRefusedAndDeletedAreToldTest extends TestCase
{
    use BaseFactoryColumns;
    use AppliesPanelBans;
    use DatabaseTransactions;
    use PlantsFamilyTemplates;

    private User $owner;
    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->plantFamilyTemplates();
        Cache::put('firebase_google_access_token', 'test-access-token', 3500);
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'x'], 200)]);
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        $this->owner = $this->appUser(['lan' => 'en']);
        $this->family = Family::query()->create(['name' => 'told-' . uniqid(), 'introduce' => 'x', 'notice' => 'y', 'user_id' => $this->owner->id, 'num' => 20, 'image' => '']);
        $this->join($this->owner, 2, 1);
    }

    private function join(User $user, int $type, int $status): FamilyUser
    {
        $row = FamilyUser::query()->create(['user_id' => $user->id, 'family_id' => $this->family->id, 'user_type' => $type, 'status' => $status]);
        if ($status === 1) {
            DB::table('users')->where('id', $user->id)->update(['family_id' => $this->family->id]);
        }

        return $row;
    }

    /** @return list<string> the texts of the membership messages the user got */
    private function toldTo(User $user): array
    {
        return DB::table('official_messages')->where('user_id', $user->id)->where('notification_type', FamilyNotifications::MEMBERSHIP)
            ->pluck('content')->map(fn ($c) => (string) $c)->all();
    }

    public function test_the_user_whose_join_request_is_refused_is_told(): void
    {
        $asker = $this->appUser(['lan' => 'en']);
        $request = $this->join($asker, 0, 0);
        Sanctum::actingAs($this->owner->fresh());

        $this->postJson('/api/families/take_action', ['req_id' => $request->id, 'status' => 2])->assertOk()->assertJson(['success' => true]);

        $this->assertSame(0, FamilyUser::query()->whereKey($request->id)->count());
        $this->assertSame(['Your request to join family ' . $this->family->name . ' was not accepted'], $this->toldTo($asker));
        $this->assertSame([], $this->toldTo($this->owner));
    }

    public function test_a_refusal_that_is_itself_refused_tells_nobody(): void
    {
        $asker = $this->appUser(['lan' => 'en']);
        $request = $this->join($asker, 0, 0);
        $stranger = $this->appUser(['lan' => 'en']);
        Sanctum::actingAs($stranger->fresh());

        $this->postJson('/api/families/take_action', ['req_id' => $request->id, 'status' => 2])->assertStatus(400);

        $this->assertSame(1, FamilyUser::query()->whereKey($request->id)->count());
        $this->assertSame([], $this->toldTo($asker));
    }

    public function test_every_member_of_a_deleted_family_is_told_and_its_owner_and_the_askers_are_not(): void
    {
        $admin = $this->appUser(['lan' => 'en']);
        $member = $this->appUser(['lan' => 'en']);
        $asker = $this->appUser(['lan' => 'en']);
        $this->join($admin, 1, 1);
        $this->join($member, 0, 1);
        $this->join($asker, 0, 0);
        $name = $this->family->name;
        Sanctum::actingAs($this->owner->fresh());

        $this->getJson('/api/families/delete/' . $this->family->id)->assertOk()->assertJson(['success' => true]);

        $this->assertSame(0, Family::query()->whereKey($this->family->id)->count());
        $told = 'Family ' . $name . ' was deleted by its owner, so you are no longer a member';
        $this->assertSame([$told], $this->toldTo($admin));
        $this->assertSame([$told], $this->toldTo($member));
        $this->assertSame([], $this->toldTo($asker));
        $this->assertSame([], $this->toldTo($this->owner));
    }

    public function test_a_member_who_switched_the_membership_messages_off_is_not_told_of_the_delete(): void
    {
        $member = $this->appUser(['lan' => 'en']);
        $silent = $this->appUser(['lan' => 'en']);
        $this->join($member, 0, 1);
        $this->join($silent, 0, 1);
        UserNotificationPref::query()->create(['user_id' => $silent->id, 'type_key' => FamilyNotifications::MEMBERSHIP, 'enabled' => false]);
        Sanctum::actingAs($this->owner->fresh());

        $this->getJson('/api/families/delete/' . $this->family->id)->assertOk();

        $this->assertCount(1, $this->toldTo($member));
        $this->assertSame([], $this->toldTo($silent));
    }

    public function test_a_family_deleted_with_no_member_tells_nobody(): void
    {
        Sanctum::actingAs($this->owner->fresh());

        $this->getJson('/api/families/delete/' . $this->family->id)->assertOk();

        $this->assertSame([], $this->toldTo($this->owner));
    }
}
