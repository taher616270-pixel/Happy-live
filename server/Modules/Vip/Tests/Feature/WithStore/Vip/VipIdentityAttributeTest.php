<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\WithStore\Vip;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Jobs\PushIdentityAttributesJob;
use App\Models\Setting;
use App\Models\User;
use App\Support\IdentityAttributes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Mall\Models\Ware;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Helpers\VipCommon;
use Modules\Vip\Repositories\UserVipRepository;
use Modules\Vip\Support\Privileges\PrivilegeSwitches;
use Modules\Vip\Support\VipIdentitySource;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The `vip` attribute of the identity that travels in the stream token ("level,productId" of the icon he wears, "0" for none), its picture catalog
 * (GET vip/catalog) and the push when what a user runs changes. The catalog and GET vip/identity shape their pictures in one class; this is what fails
 * when they stop agreeing.
 */
#[\PHPUnit\Framework\Attributes\Group('needs:Mall')]
final class VipIdentityAttributeTest extends RegressionTestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;
    use \Modules\Vip\Tests\Support\RequiresTheStore;
    use \Modules\Vip\Tests\Support\GrantsBehaviourByVip;

    protected array $needsFeatures = ['Vip'];

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        DB::table('app_features')->update(['status' => 1]);
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        Setting::query()->where('key', IdentityAttributes::SWITCH_KEY)->delete();
        Setting::query()->create(['key' => IdentityAttributes::SWITCH_KEY, 'value' => '1']);
        \App\Helpers\Common::forgetSettingCaches(IdentityAttributes::SWITCH_KEY);
        Storage::fake(config('admin.upload.disk'));
        Sanctum::actingAs($this->makeUser());
    }

    private function icon(array $extra = []): int
    {
        $this->seq++;

        return (int) Ware::create($extra + [
            'type' => 10, 'get_type' => 4, 'level' => 0, 'name' => 'vip-attr-' . $this->seq, 'price' => 1, 'expire' => 5, 'enable' => 1,
            'show_img' => "vipattr/{$this->seq}.png", 'img2' => "vipattr/{$this->seq}.svga", 'image_type' => 'svga',
        ])->id;
    }

    private function wears(User $user, int $wareId): void
    {
        DB::table('packs')->insert([
            'user_id' => $user->id, 'type' => 10, 'target_id' => $wareId, 'is_used' => 1, 'using' => 1, 'get_type' => 4,
            'num' => 1, 'expire' => time() + 86400 * 10, 'days' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** a running VIP of the user at a level (raw rows: no model event, so a test that counts pushes starts clean) and its level */
    private function vip(User $user, ?int $expire = null): int
    {
        $this->grantBehaviourByVip($user->id, [10], [], $expire);

        return (int) DB::table('users_vips')->where('user_id', $user->id)->orderByDesc('id')->value('level');
    }

    private function attr(User $u): ?string
    {
        return IdentityAttributes::forToken($u->id)[VipIdentitySource::KEY] ?? null;
    }

    private function pushesOf(int $userId): int
    {
        return Queue::pushed(PushIdentityAttributesJob::class, fn (PushIdentityAttributesJob $j) => $j->userId === $userId)->count();
    }

    public function test_the_attribute_is_level_and_worn_icon_and_zero_when_there_is_no_vip(): void
    {
        $none = User::factory()->create();
        $worn = User::factory()->create();
        $bare = User::factory()->create();
        $ended = User::factory()->create();
        $deleted = User::factory()->create();
        $ware = $this->icon();
        $level = $this->vip($worn);
        $this->wears($worn, $ware);
        $bareLevel = $this->vip($bare);
        $this->vip($ended, time() - 100);
        $deletedRow = $this->vip($deleted);
        DB::table('users_vips')->where('user_id', $deleted->id)->update(['deleted_at' => now()]);

        $this->assertSame('0', $this->attr($none));
        $this->assertSame("{$level},{$ware}", $this->attr($worn), 'level, then the product of the icon he wears');
        $this->assertSame("{$bareLevel},0", $this->attr($bare), 'a running VIP with no icon worn');
        $this->assertSame('0', $this->attr($ended), 'an ended VIP');
        $this->assertSame('0', $this->attr($deleted), 'a deleted VIP');
        $this->assertGreaterThan(0, $deletedRow);
        $this->assertSame([], (new VipIdentitySource())->valuesFor([]), 'nobody asked');
    }

    public function test_the_highest_running_level_is_the_one_in_the_attribute(): void
    {
        $user = User::factory()->create();
        $low = $this->vip($user);
        $high = $this->vip($user);
        $this->assertNotSame($low, $high);

        $this->assertSame(max($low, $high) . ',0', $this->attr($user));
    }

    public function test_the_reads_are_the_same_for_one_user_and_for_ten(): void
    {
        $users = User::factory()->count(11)->create();
        foreach ($users as $u) {
            $this->vip($u);
            $this->wears($u, $this->icon());
        }
        $source = new VipIdentitySource();
        $count = function (array $ids) use ($source): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $source->valuesFor($ids);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $source->valuesFor([$users[10]->id]); // the first read of a process warms what lives in memory (on a user of his own: what the gate keeps per user is not shared with the two counts)

        $one = $count([$users[0]->id]);
        $ten = $count($users->slice(1, 10)->pluck('id')->all());

        $this->assertSame($one, $ten, 'ten users cost what one user costs');
    }

    public function test_the_picture_of_the_product_in_the_attribute_is_the_picture_the_identity_answer_gives(): void
    {
        $png = function (int $w, int $h): string {
            ob_start();
            imagepng(imagecreatetruecolor($w, $h));

            return (string) ob_get_clean();
        };
        $disk = Storage::disk(config('admin.upload.disk'));
        $disk->put('vipattr/wide.png', $png(80, 40));
        $users = [User::factory()->create(), User::factory()->create(), User::factory()->create(), User::factory()->create()];
        $wideWare = $this->icon(['show_img' => 'vipattr/wide.png']);
        $stillWare = $this->icon(['img2' => 'NULL', 'show_img' => 'vipattr/still.png']);
        $unused = $this->icon(['show_img' => 'vipattr/unused.png']);
        foreach ([0, 1, 2] as $i) {
            $this->vip($users[$i]);
        }
        $this->wears($users[0], $wideWare);
        $this->wears($users[1], $stillWare);
        // [2] runs a VIP and wears nothing; [3] has no VIP

        $ids = array_map(fn (User $u) => $u->id, $users);
        $identity = $this->getJson('/api/vip/identity?' . http_build_query(['user_ids' => $ids]))->assertOk()->json('data');
        $catalog = $this->getJson('/api/vip/catalog')->assertOk()->json('data');

        $checked = 0;
        foreach ($users as $u) {
            $row = $identity[(string) $u->id];
            $value = $this->attr($u);
            $product = $value === '0' ? 0 : (int) explode(',', $value)[1];
            $entry = $product > 0 ? ($catalog[(string) $product] ?? null) : null;
            $this->assertSame($row['vip_img'], (string) ($entry['img'] ?? ''), 'picture');
            $this->assertSame($row['vip_anim'], (string) ($entry['anim'] ?? ''), 'animation');
            $this->assertSame($row['vip_anim_type'], (string) ($entry['anim_type'] ?? ''), 'animation type');
            $this->assertSame($row['vip_aspect'], $entry['aspect'] ?? null, 'shape');
            $checked += $product > 0 ? 1 : 0;
        }
        $this->assertSame(2, $checked, 'two users wear an icon: the loop had something to compare');
        $this->assertEquals(2.0, $catalog[(string) $wideWare]['aspect']);
        $this->assertArrayHasKey((string) $unused, $catalog, 'the catalog holds every icon product, worn or not');
    }

    public function test_the_catalog_answers_an_etag_and_a_304_to_the_client_that_sends_it_back(): void
    {
        $this->icon();
        $first = $this->getJson('/api/vip/catalog')->assertOk();
        $etag = $first->headers->get('ETag');
        $this->assertNotEmpty($etag);

        $this->getJson('/api/vip/catalog', ['If-None-Match' => $etag])->assertStatus(304);
        $this->getJson('/api/vip/catalog', ['If-None-Match' => 'W/' . $etag])->assertStatus(304);

        $this->icon();
        $this->getJson('/api/vip/catalog', ['If-None-Match' => $etag])->assertOk();
    }

    public function test_a_write_of_the_vip_row_tells_the_screens_the_user_is_on_once_and_an_unrelated_column_does_not(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $vipId = DB::table('o_vips')->insertGetId(['level' => 777, 'name' => 'attr-vip', 'price' => 1, 'expire' => 30, 'img' => 'x.png', 'created_at' => now(), 'updated_at' => now()]);
        $row = UserVip::create(['user_id' => $user->id, 'vip_id' => $vipId, 'level' => 777, 'type' => 1, 'qty' => 1, 'days' => 30, 'is_used' => 0, 'using' => 0, 'num_used' => 0, 'receive_type' => 'qa']);
        $this->assertSame(1, $this->pushesOf($user->id), 'a VIP given');

        Cache::forget(IdentityAttributes::pendingKey($user->id));
        $row->update(['num_used' => 5]);
        $this->assertSame(1, $this->pushesOf($user->id), 'a counter is not the identity');

        $row->update(['is_used' => 1, 'expire' => time() + 1000]);
        $this->assertSame(2, $this->pushesOf($user->id), 'switched on');

        $row->update(['expire' => time() + 2000]);
        $row->update(['is_used' => 0]);
        $this->assertSame(2, $this->pushesOf($user->id), 'two more writes in one window are one push (the first of them was already scheduled)');

        Cache::forget(IdentityAttributes::pendingKey($user->id));
        $row->delete();
        $this->assertSame(3, $this->pushesOf($user->id), 'a deleted VIP (a soft delete moves only deleted_at)');

        Cache::forget(IdentityAttributes::pendingKey($user->id));
        $row->restore();
        $this->assertSame(4, $this->pushesOf($user->id), 'a restored VIP');
    }

    public function test_each_column_that_moves_what_he_runs_tells_the_screens_when_it_alone_is_saved(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $vipId = DB::table('o_vips')->insertGetId(['level' => 780, 'name' => 'attr-vip4', 'price' => 1, 'expire' => 30, 'img' => 'x.png', 'created_at' => now(), 'updated_at' => now()]);
        $otherId = DB::table('o_vips')->insertGetId(['level' => 781, 'name' => 'attr-vip5', 'price' => 1, 'expire' => 30, 'img' => 'x.png', 'created_at' => now(), 'updated_at' => now()]);
        $row = UserVip::create(['user_id' => $user->id, 'vip_id' => $vipId, 'level' => 780, 'type' => 1, 'qty' => 1, 'days' => 30, 'is_used' => 1, 'using' => 1, 'num_used' => 1, 'expire' => time() + 1000, 'receive_type' => 'qa']);

        $writes = [
            'expire' => ['expire', time() + 5000],
            'is_used' => ['is_used', 0],
            'level' => ['level', 781],
            'vip_id' => ['vip_id', $otherId],
        ];
        $expected = $this->pushesOf($user->id);
        foreach ($writes as $name => [$column, $value]) {
            Cache::forget(IdentityAttributes::pendingKey($user->id));
            $row->{$column} = $value;
            $row->save();
            $this->assertSame(++$expected, $this->pushesOf($user->id), "saving only {$name} tells the screens");
        }
    }

    public function test_a_row_given_to_another_user_tells_both(): void
    {
        Queue::fake();
        [$a, $b] = [User::factory()->create(), User::factory()->create()];
        $vipId = DB::table('o_vips')->insertGetId(['level' => 778, 'name' => 'attr-vip2', 'price' => 1, 'expire' => 30, 'img' => 'x.png', 'created_at' => now(), 'updated_at' => now()]);
        $row = UserVip::create(['user_id' => $a->id, 'vip_id' => $vipId, 'level' => 778, 'type' => 1, 'qty' => 1, 'days' => 30, 'is_used' => 1, 'using' => 1, 'num_used' => 1, 'expire' => time() + 1000, 'receive_type' => 'qa']);
        Cache::forget(IdentityAttributes::pendingKey($a->id));
        $before = $this->pushesOf($a->id);

        $row->update(['user_id' => $b->id]);

        $this->assertSame(1, $this->pushesOf($b->id), 'the one who got it');
        $this->assertSame($before + 1, $this->pushesOf($a->id), 'the one who lost it');
    }

    public function test_the_main_switch_off_and_his_own_switch_of_a_privilege_tell_the_screens_too(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $this->vip($user);
        $row = UserVip::query()->where('user_id', $user->id)->firstOrFail();

        VipCommon::deactivateVip($row);
        $this->assertSame(1, $this->pushesOf($user->id), 'the main button off');

        Cache::forget(IdentityAttributes::pendingKey($user->id));
        app(PrivilegeSwitches::class)->set($user->id, 10, false);
        $this->assertSame(2, $this->pushesOf($user->id), 'his own switch of the icon / the coloured name');
    }

    public function test_the_sweep_of_ended_rows_tells_the_screens_too(): void
    {
        Queue::fake();
        $ended = User::factory()->create();
        $this->vip($ended, time() - 100);
        $live = User::factory()->create();
        $this->vip($live);
        app(UserVipRepository::class)->deleteExpireUserVip();
        $this->assertSame(1, $this->pushesOf($ended->id), 'the sweep that removes an ended VIP');
        $this->assertSame(0, $this->pushesOf($live->id), 'a running VIP is not touched');
    }

    public function test_the_push_never_breaks_the_write_it_follows(): void
    {
        Queue::fake();
        Setting::query()->where('key', IdentityAttributes::SWITCH_KEY)->update(['value' => '0']);
        \App\Helpers\Common::forgetSettingCaches(IdentityAttributes::SWITCH_KEY);
        $user = User::factory()->create();
        $vipId = DB::table('o_vips')->insertGetId(['level' => 779, 'name' => 'attr-vip3', 'price' => 1, 'expire' => 30, 'img' => 'x.png', 'created_at' => now(), 'updated_at' => now()]);

        $row = UserVip::create(['user_id' => $user->id, 'vip_id' => $vipId, 'level' => 779, 'type' => 1, 'qty' => 1, 'days' => 30, 'is_used' => 1, 'using' => 1, 'num_used' => 1, 'expire' => time() + 1000, 'receive_type' => 'qa']);

        $this->assertNotNull($row->id);
        $this->assertSame(0, $this->pushesOf($user->id), 'sending is off: nothing scheduled');
    }
}
