<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\WithStore\Vip;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Mall\Models\Ware;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * `GET api/vip/identity?user_ids[]=...`: the VIP badge of the people of a list in one read (the comments under a post draw it from here).
 */
#[\PHPUnit\Framework\Attributes\Group('needs:Mall')]
final class VipIdentityEndpointTest extends RegressionTestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;
    use \Modules\Vip\Tests\Support\RequiresTheStore;
    use \Modules\Vip\Tests\Support\GrantsBehaviourByVip;

    protected array $needsFeatures = ['Vip'];

    private int $ware;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        DB::table('app_features')->update(['status' => 1]);
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        Sanctum::actingAs($this->makeUser());
    }

    private function png(int $w, int $h): string
    {
        ob_start();
        imagepng(imagecreatetruecolor($w, $h));

        return (string) ob_get_clean();
    }

    private function iconWare(array $extra = []): int
    {
        return (int) Ware::create($extra + [
            'type' => 10, 'get_type' => 4, 'level' => 0, 'name' => 'vip-identity', 'price' => 1, 'expire' => 5, 'enable' => 1,
            'show_img' => 'vipid/badge.png', 'img2' => 'vipid/badge.svga', 'image_type' => 'svga',
        ])->id;
    }

    private function wears(User $user, int $wareId): void
    {
        $this->grantBehaviourByVip($user->id, [10]);
        DB::table('packs')->insert([
            'user_id' => $user->id, 'type' => 10, 'target_id' => $wareId, 'is_used' => 1, 'using' => 1, 'get_type' => 4,
            'num' => 1, 'expire' => time() + 86400 * 10, 'days' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ask(array $ids)
    {
        return $this->getJson('/api/vip/identity?' . http_build_query(['user_ids' => $ids]));
    }

    private function needsStoreCall(): void
    {
        if (! FeatureCalls::has('mall.vip_icons_media')) {
            $this->markTestSkipped('needs the Mall that answers mall.vip_icons_media');
        }
    }

    public function test_each_person_gets_his_badge_and_who_wears_none_gets_empty_values(): void
    {
        $this->needsStoreCall();
        Storage::fake(config('admin.upload.disk'));
        Storage::disk(config('admin.upload.disk'))->put('vipid/badge.png', $this->png(80, 40));
        [$animated, $still, $none] = [User::factory()->create(), User::factory()->create(), User::factory()->create()];
        $this->wears($animated, $this->iconWare());
        $this->wears($still, $this->iconWare(['img2' => 'NULL', 'show_img' => 'vipid/still.png']));

        $rows = $this->ask([$animated->id, $still->id, $none->id])->assertOk()->json('data');

        $this->assertEquals(['vip_img' => 'vipid/badge.png', 'vip_anim' => 'vipid/badge.svga', 'vip_anim_type' => 'svga', 'vip_aspect' => 2.0], $rows[(string) $animated->id]);
        $this->assertSame('vipid/still.png', $rows[(string) $still->id]['vip_img']);
        $this->assertSame('', $rows[(string) $still->id]['vip_anim']);
        $this->assertNull($rows[(string) $still->id]['vip_aspect'], 'its picture is not on the disk');
        $this->assertSame(['vip_img' => '', 'vip_anim' => '', 'vip_anim_type' => '', 'vip_aspect' => null], $rows[(string) $none->id]);
    }

    public function test_the_number_of_reads_is_the_same_for_two_people_and_for_fifty_with_a_cold_cache(): void
    {
        $this->needsStoreCall();
        Storage::fake(config('admin.upload.disk'));
        $users = User::factory()->count(50)->create();
        foreach ($users as $i => $u) {
            Storage::disk(config('admin.upload.disk'))->put("vipid/s{$i}.png", $this->png(60, 20));
            $this->wears($u, $this->iconWare(['show_img' => "vipid/s{$i}.png"]));
        }
        $ids = $users->pluck('id')->all();
        $this->ask($ids)->assertOk(); // the first request boots what lives in memory (the cache is flushed before each count below)

        $count = function (array $ask): int {
            Cache::flush(); // nothing kept between requests: the shape of every picture is read again
            $n = 0;
            // the reads of THIS endpoint: the ip tracking of IpMiddleware (a select, and an insert when the caller has no row yet) is another feature's
            // write that the flushed cache lets through again, and whether it inserts depends on the table's state, not on how many people are asked
            DB::listen(function ($query) use (&$n) {
                if (! preg_match('/\bips`/', $query->sql)) {
                    $n++;
                }
            });
            $this->ask($ask)->assertOk();

            return $n;
        };

        DB::table('ips')->delete(); // the caller has no ip row: the first request after the flush inserts one (the shape that made this count 7 against 6)
        $two = $count(array_slice($ids, 0, 2));
        $fifty = $count($ids);

        $this->assertSame($two, $fifty, "2 people $two reads, 50 people $fifty reads");
    }

    public function test_more_than_fifty_or_none_is_refused(): void
    {
        $this->ask(range(1, 51))->assertStatus(422);
        $this->getJson('/api/vip/identity')->assertStatus(422);
    }

    public function test_a_server_without_the_store_call_answers_empty_values_not_an_error(): void
    {
        $calls = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $all = $calls->getValue();
        $saved = $all['mall.vip_icons_media'] ?? null;
        unset($all['mall.vip_icons_media']);
        $calls->setValue(null, $all);
        try {
            $user = User::factory()->create();
            $rows = $this->ask([$user->id])->assertOk()->json('data');
            $this->assertSame(['vip_img' => '', 'vip_anim' => '', 'vip_anim_type' => '', 'vip_aspect' => null], $rows[(string) $user->id]);
        } finally {
            if ($saved !== null) {
                $all['mall.vip_icons_media'] = $saved;
                $calls->setValue(null, $all);
            }
        }
    }
}
