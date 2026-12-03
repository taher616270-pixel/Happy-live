<?php

namespace Modules\Profile\Tests\Feature\Social\Notifications;

use App\Helpers\UserCommon;
use Modules\Profile\Social\Jobs\SendNotificationToAllFollowers;
use App\Models\User;
use Modules\Mall\Models\Ware;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * #663 (part 2): the remaining senders pushed to a signed-out account's token. A signed-out user (is_logout=1)
 * keeps a stale token on old rows; each sender must skip it and still push to the signed-in one (positive control).
 */
class MassSendersSkipLoggedOutUsersTest extends TestCase
{
    use \Modules\Profile\Tests\Support\RequiresFeatures;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.projectName' => 'qa-663b']);
        Cache::put('firebase_google_access_token', 'test-access-token', 3500);
        // the events of this feature as the manifest declares them (a database installed with an older Profile has not planted the newer ones)
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Profile/feature.json')), true);
        \App\Services\Notifications\NotificationTemplates::plant(\App\Services\Notifications\NotificationTemplates::parseSlot($manifest['slots']['notification_types'] ?? [], 'profile')[0], 'profile');
        \App\Services\Notifications\NotificationTypes::flush();
        User::query()->update(['notification_id' => null]);
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'x'], 200)]);
    }

    private function pair(): array
    {
        $in = User::factory()->create(['is_logout' => 0, 'notification_id' => 'TOKEN-IN-663B']);
        $out = User::factory()->create(['is_logout' => 1, 'notification_id' => 'TOKEN-OUT-663B']);

        return [$in, $out];
    }

    private function assertOnlyInReached(): void
    {
        Http::assertSent(fn ($r) => str_contains(json_encode($r->data()), 'TOKEN-IN-663B'));
        Http::assertNotSent(fn ($r) => str_contains(json_encode($r->data()), 'TOKEN-OUT-663B'));
    }

    public function test_send_notification_to_all_followers(): void
    {
        [$in, $out] = $this->pair();
        $owner = User::factory()->create();
        foreach ([$in, $out] as $f) {
            DB::table('follows')->insert(['user_id' => $f->id, 'followed_user_id' => $owner->id, 'status' => 1,
                'created_at' => now(), 'updated_at' => now()]);
        }

        // the news leaves through the Notifier, so the push goes to the selected provider (a recording one here)
        $push = new class implements \App\Contracts\PushProvider {
            public array $tokens = [];

            public function key(): string { return 'recording-663b'; }

            public function label(): string { return 'Recording'; }

            public function configured(): bool { return true; }

            public function settingsView(): ?string { return null; }

            public function send(array $tokens, string $title, string $body, array $data = [], array $options = []): mixed
            {
                $this->tokens = array_merge($this->tokens, $tokens);

                return null;
            }
        };
        app(\App\Services\Notifications\PushProviders::class)->register($push);
        (new \App\Services\SettingsService())->set(\App\Services\Notifications\PushProviders::SETTING, 'recording-663b');

        (new SendNotificationToAllFollowers($owner->id, 'test-news', ['en' => ':name has news', 'ar' => ':name عنده خبر']))->handle();

        $this->assertSame(['TOKEN-IN-663B'], $push->tokens, 'the signed-out follower is skipped, the signed-in one is reached');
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

    public function test_ware_grant_announcements(): void
    {
        $this->requireFeatures('Mall');
        [$in, $out] = $this->pair();
        $ware = $this->ware();

        app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($out, $ware, 7, null, 'event');
        app(\Modules\Mall\Support\Packs\PackGrant::class)->addEvintsWareToUser($out, $ware, 7, null, 'event');
        Http::assertNothingSent();

        app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($in, $ware, 7, null, 'event');
        app(\Modules\Mall\Support\Packs\PackGrant::class)->addEvintsWareToUser($in, $ware, 7, null, 'event');
        $this->assertOnlyInReached();
    }
}
