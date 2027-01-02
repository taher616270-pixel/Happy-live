<?php

namespace Modules\Family\Tests\Feature;

use Modules\Family\Entities\Family;
use App\Models\User;
use App\Models\UserNotificationPref;
use App\Services\Notifications\NotificationTypes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Family\Services\FamilyNotifications;
use Modules\Family\Tests\Support\PlantsFamilyTemplates;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The families' pushes go out through Notify::feature('families', <type>) with the types the real FamilyServiceProvider
 * registered at boot (no flush, no re-register here): a user who switched the type off gets no push, a user who did not, does.
 */
class FamilyTypedPushTest extends RegressionTestCase
{
    use PlantsFamilyTemplates;

    protected function setUp(): void
    {
        parent::setUp();
        $this->plantFamilyTemplates();
        config(['app.projectName' => 'qa-nt1']);
        Cache::put('firebase_google_access_token', 'test-access-token', 3500);
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'x'], 200)]);
    }

    private function user(string $token, string $lan = 'en'): User
    {
        return $this->makeUser(['is_logout' => 0, 'notification_id' => $token, 'lan' => $lan]);
    }

    private function family(User $owner): Family
    {
        $id = DB::table('families')->insertGetId(['name' => 'QA-W6-FAM', 'user_id' => $owner->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return Family::query()->findOrFail($id);
    }

    private function member(Family $family, User $user): void
    {
        DB::table('family_user')->insert(['user_id' => $user->id, 'family_id' => $family->id, 'user_type' => 0, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function lock(User $u, string $type): void
    {
        UserNotificationPref::query()->create(['user_id' => $u->id, 'type_key' => $type, 'enabled' => false]);
    }

    private function sentTo(string $token): bool
    {
        return Http::recorded(fn ($req) => str_contains(json_encode($req->data()), $token))->isNotEmpty();
    }

    public function test_the_families_feature_registers_its_three_types_at_boot_under_its_own_group(): void
    {
        foreach ([FamilyNotifications::MEMBERSHIP, FamilyNotifications::JOIN_REQUEST, FamilyNotifications::LEVEL_UP] as $key) {
            $this->assertSame('families', NotificationTypes::get($key)['group'] ?? null, $key);
        }
    }

    public function test_every_membership_message_reaches_a_member_who_kept_the_type_on_and_skips_the_one_who_switched_it_off(): void
    {
        $owner = $this->user('tok-owner-m');
        $family = $this->family($owner);
        $silent = $this->user('tok-silent-m');
        $this->lock($silent, FamilyNotifications::MEMBERSHIP);
        $sends = [
            'tok-accept-m' => fn ($u) => FamilyNotifications::acceptUserFamily($family, $u),
            'tok-remove-m' => fn ($u) => FamilyNotifications::removeFamilyUser($family, $u),
            'tok-admin-m' => fn ($u) => FamilyNotifications::adminFamily($family, $u),
            'tok-family-m' => fn ($u) => FamilyNotifications::family($family, $u),
        ];

        foreach ($sends as $token => $send) {
            $kept = $this->user($token);
            $send($kept);
            $send($silent);

            $this->assertTrue($this->sentTo($token), $token);
            $this->assertSame(FamilyNotifications::MEMBERSHIP, DB::table('official_messages')->where('user_id', $kept->id)->value('notification_type'), $token);
        }

        $this->assertFalse($this->sentTo('tok-silent-m'));
        $this->assertSame(0, DB::table('official_messages')->where('user_id', $silent->id)->where('notification_type', FamilyNotifications::MEMBERSHIP)->count(), 'a type the user switched off writes no inbox row either');
    }

    public function test_a_join_request_reaches_the_owner_and_stops_when_the_owner_switches_the_type_off(): void
    {
        $owner = $this->user('tok-owner-j');
        $family = $this->family($owner);
        $asker = $this->user('tok-asker-j');

        FamilyNotifications::requestJoinFamily($family, $asker);
        $this->assertTrue($this->sentTo('tok-owner-j'));
        $this->assertSame(FamilyNotifications::JOIN_REQUEST, DB::table('official_messages')->where('user_id', $owner->id)->value('notification_type'));

        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'x'], 200)]);
        $this->lock($owner, FamilyNotifications::JOIN_REQUEST);
        FamilyNotifications::requestJoinFamily($family, $asker);
        $this->assertFalse($this->sentTo('tok-owner-j'));
    }

    public function test_a_level_up_reaches_each_member_in_their_language_and_skips_the_ones_who_switched_it_off(): void
    {
        $owner = $this->user('tok-owner-l');
        $family = $this->family($owner);
        $en = $this->user('tok-en-l', 'en');
        $ar = $this->user('tok-ar-l', 'ar');
        $silent = $this->user('tok-silent-l', 'en');
        $silentAr = $this->user('tok-silent-ar-l', 'ar');
        foreach ([$en, $ar, $silent, $silentAr] as $u) {
            $this->member($family, $u);
        }
        $this->lock($silent, FamilyNotifications::LEVEL_UP);
        $this->lock($silentAr, FamilyNotifications::LEVEL_UP);

        FamilyNotifications::familyLevelUpgrade($family->id);

        $this->assertTrue($this->sentTo('tok-en-l'));
        $this->assertTrue($this->sentTo('tok-ar-l'));
        $this->assertFalse($this->sentTo('tok-silent-l'));
        $this->assertFalse($this->sentTo('tok-silent-ar-l'));
        $rows = DB::table('official_messages')->where('notification_type', FamilyNotifications::LEVEL_UP)->pluck('user_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $this->assertSame(collect([$en->id, $ar->id])->sort()->values()->all(), $rows);
    }
}
