<?php

namespace Modules\Mall\Tests\Feature\Store;

use App\Support\FeatureCalls;
use App\Support\UserPayload;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The worn VIP icon with its animation and its shape, for the identity row: `mall.vip_icon_media` (one user) and `mall.vip_icons_media` (many,
 * in a fixed number of reads). The VIP gate is replaced here by one that costs a query per UNPRIMED user, like the real one: the many-call must
 * prime it once, so the number of queries is the same for 2 users and for 50.
 */
class VipIconMediaCallsTest extends RegressionTestCase
{
    /** @var array<int,true> */
    private array $primed = [];

    private bool $gateOpen = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->primed = [];
        $this->gateOpen = true;
        foreach (['mall', 'vip'] as $slug) {
            DB::table('app_features')->updateOrInsert(['slug' => $slug], ['status' => 1]);
        }
        \App\Support\FeatureSwitch::flush();
        FeatureCalls::register('vip.privilege_has', 'vip', function ($user, $type): bool {
            $id = (int) ($user->id ?? $user);
            if (! isset($this->primed[$id])) {
                DB::table('users')->where('id', $id)->value('id');   // the real gate reads the user's VIP rows here
            }

            return $this->gateOpen;
        });
        UserPayload::register('privileges_preload', 'vip', function (array $ids): void {
            DB::table('users')->whereIn('id', $ids)->pluck('id');
            foreach ($ids as $id) {
                $this->primed[(int) $id] = true;
            }
        });
    }

    private function icon(array $extra = []): int
    {
        return (int) DB::table('wares')->insertGetId(array_merge([
            'name' => 'QA-icon-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 10, 'get_type' => 1, 'price' => 0,
            'expire' => 30, 'num' => 1, 'show_img' => 'vipicons/still.png', 'img2' => 'vipicons/move.svga', 'image_type' => 'svga',
            'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }

    private function wear(int $userId, int $wareId, int $used = 1): void
    {
        DB::table('packs')->insert([
            'user_id' => $userId, 'type' => 10, 'get_type' => 1, 'target_id' => $wareId, 'num' => 1, 'days' => 30, 'expire' => time() + 86400,
            'is_used' => $used, 'using' => $used, 'use_num' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_one_user_gets_the_still_the_animation_and_its_type(): void
    {
        $user = $this->makeUser();
        $this->wear($user->id, $this->icon());

        $media = FeatureCalls::call('mall.vip_icon_media', [], $user);

        $this->assertSame('svga', $media['anim_type']);
        $this->assertSame('vipicons/move.svga', $media['anim']);
        $this->assertArrayHasKey('aspect', $media);
    }

    public function test_a_product_with_no_animation_says_so_and_a_user_with_no_icon_gets_the_empty_answer(): void
    {
        $user = $this->makeUser();
        $this->wear($user->id, $this->icon(['img2' => 'NULL']));
        $bare = $this->makeUser();

        $this->assertSame(['', ''], [FeatureCalls::call('mall.vip_icon_media', [], $user)['anim'], FeatureCalls::call('mall.vip_icon_media', [], $user)['anim_type']]);
        $this->assertSame(['anim' => '', 'anim_type' => '', 'aspect' => null], FeatureCalls::call('mall.vip_icon_media', [], $bare));
    }

    public function test_the_many_call_answers_each_user_with_the_pack_he_wears_and_leaves_out_those_with_none(): void
    {
        $a = $this->makeUser();
        $b = $this->makeUser();
        $none = $this->makeUser();
        $this->wear($a->id, $this->icon(['show_img' => 'vipicons/a.png']));
        $this->wear($b->id, $this->icon(['show_img' => 'vipicons/b.png', 'img2' => 'NULL']));
        $this->wear($none->id, $this->icon(), 0);

        $out = FeatureCalls::call('mall.vip_icons_media', [], [$a->id, $b->id, $none->id, $a->id]);

        $this->assertSame([$a->id, $b->id], array_keys($out));
        $this->assertSame('vipicons/a.png', $out[$a->id]['img']);
        $this->assertSame('vipicons/move.svga', $out[$a->id]['anim']);
        $this->assertSame('', $out[$b->id]['anim']);
        $this->assertSame([], FeatureCalls::call('mall.vip_icons_media', [], []));
    }

    public function test_a_user_whose_vip_privilege_is_switched_off_has_no_icon_in_the_answer(): void
    {
        $user = $this->makeUser();
        $this->wear($user->id, $this->icon());
        $this->gateOpen = false;

        $this->assertSame([], FeatureCalls::call('mall.vip_icons_media', [], [$user->id]));
    }

    public function test_a_soft_deleted_user_has_no_icon_in_the_answer(): void
    {
        $alive = $this->makeUser();
        $gone = $this->makeUser();
        $this->wear($alive->id, $this->icon());
        $this->wear($gone->id, $this->icon());
        DB::table('users')->where('id', $gone->id)->update(['deleted_at' => now()]);

        $out = FeatureCalls::call('mall.vip_icons_media', [], [$alive->id, $gone->id]);

        $this->assertSame([$alive->id], array_keys($out), 'the VIP icon of a deleted user leaks into the identity row');
    }

    public function test_at_most_50_users_are_answered_and_the_picture_shape_is_kept_per_version_of_the_product(): void
    {
        $ware = $this->icon(['show_img' => 'vipicons/shape.png']);
        $ids = [];
        for ($i = 0; $i < 55; $i++) {
            $u = $this->makeUser();
            $this->wear($u->id, $ware);
            $ids[] = $u->id;
        }

        $this->assertCount(50, FeatureCalls::call('mall.vip_icons_media', [], $ids));

        $stamp = (int) \Illuminate\Support\Carbon::parse(DB::table('wares')->where('id', $ware)->value('updated_at'))->getTimestamp();
        $this->assertTrue(\Illuminate\Support\Facades\Cache::has('vip_icon_aspect:' . md5('vipicons/shape.png') . ':' . $stamp), 'the key carries the product\'s last change');
    }

    public function test_the_number_of_queries_is_the_same_for_2_users_and_for_50(): void
    {
        $few = $this->crowd(2);
        $many = $this->crowd(50);

        $this->assertSame($few['queries'], $many['queries'], 'the many-call asks the database a different number of times for 50 users than for 2');
        $this->assertCount(50, $many['answer']);
    }

    /** @return array{queries:int, answer:array} */
    private function crowd(int $n): array
    {
        $ware = $this->icon();
        $ids = [];
        for ($i = 0; $i < $n; $i++) {
            $u = $this->makeUser();
            $this->wear($u->id, $ware);
            $ids[] = $u->id;
        }
        $this->primed = [];
        FeatureCalls::call('mall.vip_icons_media', [], $ids);   // warm the picture-size cache of the path
        $this->primed = [];
        DB::flushQueryLog();
        DB::enableQueryLog();
        $answer = FeatureCalls::call('mall.vip_icons_media', [], $ids);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return ['queries' => $queries, 'answer' => $answer];
    }
}
