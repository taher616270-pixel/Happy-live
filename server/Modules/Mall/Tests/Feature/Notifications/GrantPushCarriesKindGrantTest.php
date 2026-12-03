<?php

namespace Modules\Mall\Tests\Feature\Notifications;

use App\Helpers\Common;
use App\Helpers\UserCommon;
use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Models\Ware;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * #678: a grant push (addWareToUser / addEvintsWareToUser) carries kind=grant (+ pack_id, ware_type) inside the
 * existing `data` JSON string, so the app refetches its bag; any other push does not carry it.
 */
class GrantPushCarriesKindGrantTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.projectName' => 'qa-678']);
        Cache::put('firebase_google_access_token', 'test-access-token', 3500);
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'x'], 200)]);
    }

    private function user(string $token): User
    {
        return User::factory()->create(['is_logout' => 0, 'notification_id' => $token]);
    }

    private function ware(): Ware
    {
        $id = DB::table('wares')->insertGetId([
            'name' => 'Frame', 'enable' => 1, 'level' => 0, 'exp' => 0,
            'type' => 5, 'get_type' => 4, 'price' => 100, 'expire' => 30, 'num' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Ware::findOrFail($id);
    }

    /** @return array the decoded inner `data` of the one push sent to $token */
    private function sentData(string $token): array
    {
        $found = null;
        Http::assertSent(function ($r) use ($token, &$found) {
            $m = $r->data()['message'] ?? [];
            if (($m['token'] ?? null) !== $token) {
                return false;
            }
            $found = json_decode($m['data']['data'] ?? '', true) ?: [];

            return true;
        });

        return $found;
    }

    public function test_add_ware_to_user_push_is_marked_grant(): void
    {
        $user = $this->user('TOKEN-678-A');
        $ware = $this->ware();

        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 7, null, 'event'));

        $d = $this->sentData('TOKEN-678-A');
        $this->assertSame('grant', $d['kind']);
        $this->assertSame('5', $d['ware_type']);
        $this->assertSame((string) Pack::where('user_id', $user->id)->value('id'), $d['pack_id']);
    }

    public function test_add_evints_ware_to_user_push_is_marked_grant(): void
    {
        $user = $this->user('TOKEN-678-B');
        $ware = $this->ware();

        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addEvintsWareToUser($user, $ware, 7, null, 'event'));

        $d = $this->sentData('TOKEN-678-B');
        $this->assertSame('grant', $d['kind']);
        $this->assertSame((string) Pack::where('user_id', $user->id)->value('id'), $d['pack_id']);
    }

    public function test_other_push_is_not_marked_grant(): void
    {
        Common::send_firebase_notification(['TOKEN-678-C'], 't', 'b', '', ['x' => 1]);
        Common::send_firebase_notification(['TOKEN-678-D'], 't', 'b');

        $this->assertArrayNotHasKey('kind', $this->sentData('TOKEN-678-C'));
        Http::assertSent(fn ($r) => ($r->data()['message']['token'] ?? '') === 'TOKEN-678-D'
            && ! str_contains($r->data()['message']['data']['data'], 'grant'));
    }
}
