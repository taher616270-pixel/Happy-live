<?php

namespace Modules\Mall\Tests\Feature\Wear;

use App\Models\User;
use App\Support\FeatureCalls;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Providers\MallServiceProvider;
use Modules\Mall\Support\UserPackHelper;
use Tests\TestCase;

/**
 * `profile_active_packs` loads the `packs` relation, and UserPackHelper reads every worn item from that loaded relation (it does not
 * query again when the relation is there). So the kinds the key loads are the kinds the screens that preload it can show: a kind missing
 * from the list reads as "not worn" (the VIP icon, kind 10, came out empty).
 */
class ProfileActivePacksKeepsTheVipIconTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        User::$withoutAppends = false;
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        \Illuminate\Support\Facades\Cache::flush();
        \App\Support\FeatureSwitch::flush();
        FeatureCalls::flush();
        FeatureCalls::register('vip.privilege_has', 'mall', fn ($user, $type): bool => true);
    }

    protected function tearDown(): void
    {
        FeatureCalls::flush();
        if (\Nwidart\Modules\Facades\Module::has('Mall') && \Nwidart\Modules\Facades\Module::isEnabled('Mall')) {
            MallServiceProvider::registerFeatureCalls();
        }
        MallServiceProvider::registerBagFeatureCalls();
        parent::tearDown();
    }

    private function wear(User $user, int $type): int
    {
        $ware = DB::table('wares')->insertGetId(['name' => 'PAP-w', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4, 'price' => 1, 'expire' => 30, 'num' => 1, 'img1' => "i{$type}.png", 'img2' => "f{$type}.png", 'show_img' => "s{$type}.png", 'image_type' => 'png', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('packs')->insert([
            'user_id' => $user->id, 'type' => $type, 'target_id' => $ware, 'is_used' => 1, 'using' => 1, 'get_type' => 4, 'num' => 1,
            'expire' => time() + 864000, 'days' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $ware;
    }

    /** @return list<int> every kind UserPackHelper reads from the packs, found in its source */
    private function kindsTheHelperReads(): array
    {
        $source = file_get_contents(base_path('Modules/Mall/Support/UserPackHelper.php'));
        preg_match_all("/(?:wornPack\\(\\\$user,\\s*|getWare\\(\\\$user,\\s*|->where\\('type',\\s*)(\\d+)/", $source, $found);
        $kinds = array_values(array_unique(array_map('intval', $found[1])));
        sort($kinds);

        return $kinds;
    }

    public function test_the_key_loads_every_kind_the_helper_reads(): void
    {
        $kinds = $this->kindsTheHelperReads();
        foreach ([4, 5, 6, 10, 12, 22, 28] as $known) {
            $this->assertContains($known, $kinds, "the scan finds kind {$known}");
        }

        $user = User::factory()->create();
        $wares = [];
        foreach ($kinds as $kind) {
            $wares[$kind] = $this->wear($user, $kind);
        }

        $loaded = User::query()->tap(fn ($q) => UserPayload::preload($q, 'profile_active_packs'))->findOrFail($user->id);
        $plain = User::findOrFail($user->id);
        $this->assertTrue($loaded->relationLoaded('packs'), 'the key loads the packs relation');

        foreach ($kinds as $kind) {
            $this->assertSame($wares[$kind], UserPackHelper::getWare($plain, $kind)?->id, "kind {$kind} is found without the preload");
            $this->assertSame($wares[$kind], UserPackHelper::getWare($loaded, $kind)?->id, "kind {$kind} is found after the preload: the key must load it");
        }
        $this->assertSame('s10.png', UserPackHelper::getVipIcon($loaded));
        $this->assertSame($wares[4], (int) UserPackHelper::getFrameId($loaded));
        $this->assertSame(UserPackHelper::getGif($plain)?->target_id, UserPackHelper::getGif($loaded)?->target_id);
    }

    public function test_a_pack_that_is_not_worn_is_not_shown_with_or_without_the_preload(): void
    {
        $user = User::factory()->create();
        foreach ([10, 22] as $kind) {
            $this->wear($user, $kind);
        }
        DB::table('packs')->where('user_id', $user->id)->update(['is_used' => 0]);

        $loaded = User::query()->tap(fn ($q) => UserPayload::preload($q, 'profile_active_packs'))->findOrFail($user->id);
        $plain = User::findOrFail($user->id);

        foreach ([$plain, $loaded] as $who) {
            $this->assertNull(UserPackHelper::getGif($who), 'a GIF that is not worn is not shown');
            $this->assertNull(UserPackHelper::getVipData($who), 'a VIP pack that is not worn is not shown');
            $this->assertSame('', UserPackHelper::getVipIcon($who));
        }
    }
}
