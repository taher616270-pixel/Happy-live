<?php

namespace Modules\Moment\Tests\Feature;

use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The feed loads the author's worn packs once for the page (the user payload key profile_active_packs), and the card is drawn from that load. An author
 * who wears a VIP icon (pack type 10) and an avatar frame (type 4) must show both on the card, as he did before the packs came with the page.
 *
 * Needs the Mall's profile_active_packs to ask for the VIP icon kind (10) too: until it does, the page's load has no type 10 pack and the card says
 * vip=0 with no image. This test is the proof of that one line.
 */
class MomentFeedAuthorVipIconTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        DB::table('app_features')->updateOrInsert(['slug' => 'moments'], ['name' => 'Moment Feature', 'status' => 1]);
        foreach (['mall', 'vip'] as $slug) {
            DB::table('app_features')->updateOrInsert(['slug' => $slug], ['name' => $slug, 'status' => 1]);
            Cache::forget('app_feature_status_' . $slug);
        }
        Cache::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\AppFeatureEnable::class,
            \Modules\Moment\Http\Middleware\CheckAllowedMoment::class,
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function wear(int $userId, int $type, string $img): void
    {
        $ware = DB::table('wares')->insertGetId(['type' => $type, 'name' => 'QA-MOMENT-WARE', 'show_img' => $img, 'img1' => $img, 'expire' => 0, 'enable' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('packs')->insert([
            'user_id' => $userId, 'type' => $type, 'target_id' => $ware, 'num' => 1, 'expire' => 0, 'is_used' => 1, 'price' => 0, 'price_item' => 0, 'using' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_an_author_wearing_a_vip_icon_and_a_frame_shows_both_on_the_card(): void
    {
        if (! \App\Support\UserPayload::has('profile_active_packs') || ! FeatureCalls::has('vip_bag.vip_icon')) {
            $this->markTestSkipped('needs the store (the packs and the VIP icon)');
        }
        // the icon is shown while the level's privilege for it is held: the VIP feature's answer, stood in for
        FeatureCalls::register('vip.privilege_has', 'vip', fn () => true);
        $viewer = $this->appUser();
        $author = $this->appUser();
        $this->wear($author->id, 10, 'vip-icon.png');
        $this->wear($author->id, 4, 'frame-icon.png');
        $momentId = (int) DB::table('moment')->insertGetId(['user_id' => $author->id, 'description' => 'm', 'created_at' => now(), 'updated_at' => now()]);
        app(\Modules\Moment\Services\MomentScores::class)->recount($momentId);
        Sanctum::actingAs($viewer);

        $res = $this->getJson('/api/moments/feed')->assertOk();
        $card = collect($res->json('data.items') ?? $res->json('data'))->keyBy('id')->get($momentId)['user'];

        $this->assertSame(1, $card['vip'], 'the VIP flag');
        $this->assertSame('vip-icon.png', $card['new_vip']['vip_img'], 'the VIP icon');
        $this->assertSame('frame-icon.png', $card['frame'], 'the frame (a type the page load already had)');
    }
}
