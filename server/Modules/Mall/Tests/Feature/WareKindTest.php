<?php

declare(strict_types=1);

namespace Modules\Mall\Tests\Feature;

use App\Services\Rewards\RewardGrant;
use App\Services\Rewards\RewardSource;
use App\Services\Rewards\SkipReason;
use App\Services\AppFeatureService;
use App\Support\FeatureSwitch;
use App\Support\Rewards\RewardPickers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Contracts\WareCatalog;
use Modules\Mall\Services\WareKind;
use Modules\Mall\Services\WareRewardGrant;
use Modules\Mall\Tests\Support\RequiresFeatures;
use App\Rewards\LegacyKind;
use App\Rewards\RewardKinds;
use App\Rewards\Rewards;
use App\Rewards\NullRewardKind;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The product as a reward kind of the Rewards feature (owner decision 2026-11-04: a product switched off is still a prize, a deleted one is not).
 *
 * The store registers the kind from its provider on the base's reward registry (works without the Rewards feature), and a server without the store
 * has no product kind. The older ports keep serving the same product for the askers that have not moved (Levels, DailyPrize, Tasks, CP, the
 * ranking form, the AdminPositions screens).
 */
class WareKindTest extends TestCase
{
    use DatabaseTransactions;
    use RequiresFeatures;

    protected function tearDown(): void
    {
        // the switch answer is remembered (cache and process) and the rollback below does not forget it
        AppFeatureService::forgetStatus('mall');
        parent::tearDown();
    }

    private function store(bool $open): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => $open ? 1 : 0]);
        FeatureSwitch::flush();
        AppFeatureService::forgetStatus('mall');
    }

    private function rewards(): Rewards
    {
        $this->requireFeatures('Mall');
        $this->store(true);

        return app(Rewards::class);
    }

    private function user(): int
    {
        return (int) DB::table('users')->insertGetId(['name' => 'QA-WK', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function ware(array $extra = []): int
    {
        return (int) DB::table('wares')->insertGetId($extra + [
            'name' => 'QA-WK-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 5, 'get_type' => 4, 'price' => 100, 'expire' => 30, 'num' => 1,
            'img1' => 'a.png', 'img2' => 'b.png', 'show_img' => 'c.png', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function packs(int $userId, int $wareId): \Illuminate\Support\Collection
    {
        return DB::table('packs')->where('user_id', $userId)->where('target_id', $wareId)->get();
    }

    public function test_the_store_registers_the_product_as_a_native_kind_named_as_its_picker_always_was(): void
    {
        $rewards = $this->rewards();
        $kind = app(RewardKinds::class)->for('ware');

        $this->assertInstanceOf(WareKind::class, $kind, 'a kind of the store, not the wrapper of the older ports');
        $this->assertNotInstanceOf(LegacyKind::class, $kind);
        $this->assertSame((string) __('wares'), $kind->label());
        $this->assertSame((string) __(app(RewardPickers::class)->for('ware')['label']), $kind->label(), 'the same name the products picker had');
        $this->assertFalse($kind->isAmount());
        $this->assertSame($kind->label(), $rewards->options('ranking')['ware']);
    }

    public function test_the_product_is_offered_on_every_reward_surface_with_the_picker_the_older_port_registered(): void
    {
        $rewards = $this->rewards();

        foreach (['ranking', 'events', 'host_level', 'admin_package', 'agency_position', 'country_region'] as $surface) {
            $this->assertArrayHasKey('ware', $rewards->options($surface), $surface);
        }
        $picker = $rewards->pickers('ranking')['ware'];
        $old = app(RewardPickers::class)->for('ware');
        $this->assertSame('target1', $picker['field']);
        $this->assertSame($old['field'], $picker['field']);
        $this->assertSame($old['selectable'], $picker['selectable']);
        $this->assertSame(app(WareCatalog::class)->picker(WareCatalog::PICK_ALL), $picker['selectable'], 'every product but the VIP\'s own, stopped ones included');
    }

    public function test_a_closed_store_is_not_offered_and_pays_nothing_and_is_back_when_it_opens(): void
    {
        $rewards = $this->rewards();
        $user = $this->user();
        $ware = $this->ware();
        $this->assertTrue($rewards->payable('ranking', 'ware', $ware));

        $this->store(false);

        $this->assertArrayNotHasKey('ware', $rewards->options('ranking'));
        $this->assertArrayNotHasKey('ware', $rewards->pickers('ranking'));
        $this->assertFalse($rewards->payable('ranking', 'ware', $ware));
        $out = $rewards->grant('ranking', $user, 'ware', $ware, 5, RewardSource::stored('unit'));
        $this->assertFalse($out->isGranted());
        $this->assertSame(SkipReason::FeatureClosed, $out->reason());
        $this->assertCount(0, $this->packs($user, $ware), 'a closed store gave a product');
        $this->assertSame(SkipReason::FeatureClosed, app(RewardKinds::class)->for('ware')->check(new \App\Services\Rewards\RewardSpec('ware', $ware, \App\Services\Rewards\RewardDuration::days(5))));

        $this->store(true);

        $this->assertArrayHasKey('ware', $rewards->options('ranking'));
        $this->assertTrue($rewards->grant('ranking', $user, 'ware', $ware, 5, RewardSource::stored('unit'))->isGranted());
    }

    public function test_a_stopped_product_is_paid_and_a_deleted_one_is_not(): void
    {
        $rewards = $this->rewards();
        $user = $this->user();
        $stopped = $this->ware(['enable' => 0, 'get_type' => 7]);
        $gone = $this->ware();
        DB::table('wares')->where('id', $gone)->delete();

        $this->assertTrue($rewards->payable('ranking', 'ware', $stopped), 'a product switched off is hidden from buyers, not from prizes');
        $out = $rewards->grant('ranking', $user, 'ware', $stopped, 4, RewardSource::stored('unit'));
        $this->assertTrue($out->isGranted());
        $pack = $this->packs($user, $stopped)->sole();
        $this->assertSame(4, (int) $pack->days);
        $this->assertNull($pack->expire, 'the clock starts on first use');

        $this->assertFalse($rewards->payable('ranking', 'ware', $gone), 'a deleted product is not payable');
        $out = $rewards->grant('ranking', $user, 'ware', $gone, 4, RewardSource::stored('unit'));
        $this->assertFalse($out->isGranted());
        $this->assertSame(SkipReason::TargetMissing, $out->reason());
        $this->assertCount(0, $this->packs($user, $gone), 'a deleted product reached a bag');
        $this->assertNull($rewards->label('ware', $gone));
    }

    public function test_the_same_prize_twice_is_one_pack_with_both_durations(): void
    {
        $rewards = $this->rewards();
        $user = $this->user();
        $ware = $this->ware();

        $this->assertTrue($rewards->grant('ranking', $user, 'ware', $ware, 30, RewardSource::stored('unit'))->isGranted());
        $this->assertTrue($rewards->grant('ranking', $user, 'ware', $ware, 30, RewardSource::stored('unit'))->isGranted());

        $pack = $this->packs($user, $ware)->sole();
        $this->assertSame(60, (int) $pack->days);
        $this->assertSame(2, (int) $pack->num);
        $this->assertNull($pack->expire);
    }

    public function test_a_product_held_for_good_is_told_apart_from_a_product_with_no_duration(): void
    {
        $rewards = $this->rewards();
        $user = $this->user();
        $other = $this->user();
        $ware = $this->ware();
        $row = ['type' => 5, 'get_type' => 4, 'target_id' => $ware, 'num' => 1, 'is_used' => 1, 'created_at' => now(), 'updated_at' => now()];

        // the other user's VIP row for the same product is not "held" by this user
        DB::table('packs')->insert(['user_id' => $user, 'vip_user_id' => $other, 'days' => 0, 'expire' => 0] + $row);
        $this->assertTrue($rewards->grant('ranking', $user, 'ware', $ware, 7, RewardSource::stored('unit'))->isGranted(), 'a VIP row is not the user\'s own pack');
        DB::table('packs')->where('user_id', $user)->where('target_id', $ware)->delete();

        $id = DB::table('packs')->insertGetId(['user_id' => $user, 'days' => 0, 'expire' => 0] + $row);
        $out = $rewards->grant('ranking', $user, 'ware', $ware, 7, RewardSource::stored('unit'));
        $this->assertFalse($out->isGranted());
        $this->assertSame(SkipReason::HeldForever, $out->reason(), 'a payout does not count a product held for good as a loss');
        $this->assertSame(1, $this->packs($user, $ware)->count());
        $this->assertSame(0, (int) DB::table('packs')->where('id', $id)->value('expire'), 'the pack held for good was touched');
        $this->assertSame(0, (int) DB::table('packs')->where('id', $id)->value('days'));

        // a product with no duration of its own, given with none: nothing to grant, and it is not "held"
        // (even when a VIP's own row of it is held for good: that row is not the user's pack)
        $bare = $this->ware(['expire' => 0]);
        DB::table('packs')->insert(['user_id' => $user, 'vip_user_id' => $other, 'days' => 0, 'expire' => 0, 'target_id' => $bare] + $row);
        $out = $rewards->grant('ranking', $user, 'ware', $bare, null, RewardSource::stored('unit'));
        $this->assertSame(SkipReason::NoDuration, $out->reason());
        $this->assertSame(1, $this->packs($user, $bare)->count(), 'only the VIP\'s row is there');
    }

    public function test_only_a_whole_positive_number_is_a_product(): void
    {
        $rewards = $this->rewards();
        $user = $this->user();
        $ware = $this->ware();

        foreach ([(string) $ware, '0' . $ware, $ware . '.0', $ware . '.00'] as $same) {
            $this->assertTrue($rewards->payable('ranking', 'ware', $same), var_export($same, true) . ' is the product');
        }
        $this->assertTrue($rewards->payable('ranking', 'ware', $ware), 'an integer id');
        // "12.5", "1e3", " 7", "12abc" are not products 12, 1000, 7 and 12: a number cast out of them would hand out another product
        foreach ([$ware . '.5', $ware . 'e0', ' ' . $ware, $ware . ' ', $ware . 'abc', '+' . $ware, '-' . $ware, '0x' . dechex($ware), '', ' ', '0', 0, -1, '00', '.0', '١٢٣', str_repeat('9', 40)] as $odd) {
            $this->assertFalse($rewards->payable('ranking', 'ware', $odd), var_export($odd, true) . ' is no product');
            $this->assertFalse($rewards->grant('ranking', $user, 'ware', $odd, 5, RewardSource::stored('unit'))->isGranted(), var_export($odd, true));
        }
        $this->assertCount(0, $this->packs($user, $ware), 'a number that is not an id reached a product');
        $this->assertTrue($rewards->grant('ranking', $user, 'ware', '0' . $ware, 5, RewardSource::stored('unit'))->isGranted());
        $this->assertSame(5, (int) $this->packs($user, $ware)->sole()->days);
    }

    public function test_it_pays_the_way_the_older_port_does_for_the_same_prizes(): void
    {
        $rewards = $this->rewards();
        $oldPort = app(RewardGrant::class)->for('ware');
        $this->assertInstanceOf(WareRewardGrant::class, $oldPort);
        $columns = ['type', 'get_type', 'days', 'num', 'expire', 'is_used', 'receive_type', 'vip_user_id'];

        foreach ([['enable' => 1], ['enable' => 0], ['enable' => 1, 'expire' => 255]] as $changes) {
            $ware = $this->ware($changes);
            [$new, $old] = [$this->user(), $this->user()];
            $spec = new \App\Services\Rewards\RewardSpec('ware', $ware, \App\Services\Rewards\RewardDuration::days(9));

            $this->assertNull($oldPort->check($spec));
            $this->assertNull(app(RewardKinds::class)->for('ware')->check($spec));
            $this->assertTrue($rewards->grant('ranking', $new, 'ware', $ware, 9, RewardSource::stored('parity'))->isGranted());
            $this->assertTrue($oldPort->grant($old, $spec, RewardSource::stored('parity'))->isGranted());

            $pick = fn (object $pack): array => array_intersect_key((array) $pack, array_flip($columns));
            $this->assertEquals($pick($this->packs($old, $ware)->sole()), $pick($this->packs($new, $ware)->sole()), 'the same pack as the older port wrote: ' . json_encode($changes));
        }
    }

    public function test_the_names_and_images_are_the_ones_of_the_older_port(): void
    {
        $rewards = $this->rewards();
        $a = $this->ware(['name' => 'Alpha', 'img2' => 'alpha.svga']);
        $b = $this->ware(['name' => 'Beta', 'img2' => null, 'show_img' => 'beta.png']);

        $this->assertSame(['name' => 'Alpha', 'image' => 'c.png', 'badge' => 'c.png', 'media' => 'alpha.svga'], $rewards->label('ware', $a), 'the still is the image, the clip is the media');
        $this->assertSame(['name' => 'Beta', 'image' => 'beta.png'], $rewards->label('ware', $b));
        $kind = app(RewardKinds::class)->for('ware');
        $this->assertSame(app(RewardGrant::class)->for('ware')->labels([$a, $b]), $kind->labels([$a, $b]));
        // a target that is no product number names nothing, even when a number cast out of it is a product that exists
        $this->assertSame([], $kind->labels([$a . 'e0', ' ' . $a, $a . 'abc', $a . '.5', -$a, 'abc', null, 1.5]));
        $this->assertSame([$a], array_keys($kind->labels([$a . 'e0', '0' . $a, $b . '.5'])), 'the one real number among them');
    }

    public function test_a_reward_tile_never_gets_a_clip_as_its_picture(): void
    {
        $this->rewards();
        $clip = $this->ware(['img2' => 'files/walk.svga', 'show_img' => 'files/walk.png']);
        $stillSecond = $this->ware(['img2' => 'files/two.png', 'show_img' => 'files/one.png']);
        $clipOnly = $this->ware(['img2' => 'files/only.mp4', 'show_img' => null]);

        foreach ([app(RewardKinds::class)->for('ware'), new \Modules\Mall\Services\WareRewardKind(), new \Modules\Mall\Services\EventWareKind()] as $kind) {
            $labels = $kind->labels([$clip, $stillSecond, $clipOnly]);
            $name = get_class($kind);
            $this->assertSame('files/walk.png', $labels[$clip]['image'], $name . ': the picture of a tile is the still');
            $this->assertSame('files/walk.svga', $labels[$clip]['media'], $name . ': the clip stays apart');
            $this->assertSame('files/one.png', $labels[$stillSecond]['image'], $name);
            $this->assertSame('', $labels[$clipOnly]['image'], $name . ': a clip is never drawn as a picture');
        }

        $pictures = \Modules\Events\Support\EventPrizes::pictures(app(RewardKinds::class)->for('ware')->labels([$clip])[$clip]);
        $this->assertSame('files/walk.png', $pictures['image'], 'the chip of the charge king page');
        $this->assertSame('files/walk.png', $pictures['still']);
    }

    public function test_the_names_come_in_the_language_of_the_reader(): void
    {
        $this->rewards();
        $default = \App\Models\Language::defaultCode();
        $other = \App\Models\Language::query()->where('is_default', 0)->where('is_enabled', 1)->value('code');
        $this->assertNotNull($other, 'the test needs a second enabled language');
        $ware = \Modules\Mall\Models\Ware::create([
            'name' => 'QA-default-name', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 5, 'get_type' => 4, 'price' => 100, 'expire' => 30, 'num' => 1,
        ]);
        $key = DB::table('translation_keys')->where('kind', 2)->where('key_hash', \App\Support\I18n\ContentKeys::hash('wares', $ware->id, 'name'))->first();
        $this->assertNotNull($key);
        DB::table('translation_values')->insert([
            'key_id' => $key->id, 'language_code' => $other, 'text' => 'QA-other-name', 'origin' => 1, 'reviewed' => 1, 'quarantined' => 0,
            'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $kind = app(RewardKinds::class)->for('ware');
        $id = $ware->id;

        $this->assertSame('QA-other-name', $kind->labels([$id], $other)[$id]['name']);
        $this->assertSame('QA-other-name', app(Rewards::class)->label('ware', $id, $other)['name'], 'the reward label asks in the language of the reader');
        $this->assertSame('QA-default-name', app(Rewards::class)->label('ware', $id)['name']);
        $this->assertSame('QA-other-name', $kind->labels([$id], strtoupper($other))[$id]['name']);
        $this->assertSame('QA-default-name', $kind->labels([$id], $default)[$id]['name']);
        $this->assertSame('QA-default-name', $kind->labels([$id])[$id]['name'], 'no language asked: the default-language column, as before');
    }

    public function test_the_older_ports_still_serve_the_product_for_the_features_that_have_not_moved(): void
    {
        $this->rewards();

        $this->assertInstanceOf(WareRewardGrant::class, app(RewardGrant::class)->for('ware'), 'Levels, DailyPrize and Tasks ask this port');
        $this->assertSame('target1', app(RewardPickers::class)->for('ware')['field'], 'DailyPrize, Tasks, Levels, CP and the ranking form ask this one');
        $this->assertContains('ware', \App\Features\RewardTypes::known(), 'the AdminPositions screens ask this one');
        $this->assertNotInstanceOf(NullRewardKind::class, app(RewardKinds::class)->for('ware'));
    }

    /** @return array{0:int,1:string,2:array} the exit code, the output and the decoded RESULT line */
    private function child(string $scenario, array $modulesOn): array
    {
        $statuses = array_fill_keys(array_keys((array) json_decode((string) file_get_contents(base_path('modules_statuses.json')), true)), false);
        foreach ($modulesOn as $module) {
            $statuses[$module] = true;
        }
        $file = sys_get_temp_dir() . '/ware-kind-statuses-' . bin2hex(random_bytes(4)) . '.json';
        file_put_contents($file, json_encode($statuses));

        try {
            $script = base_path('Modules/Mall/Tests/Support/Scripts/ware_kind_probe.php');
            $process = new Process([PHP_BINARY, '-d', 'memory_limit=2G', 'artisan', 'tinker', '--execute=require ' . var_export($script, true) . ';'], base_path(), [
                ...$this->childCacheEnv(),
                'MODULES_STATUSES_FILE' => $file,
                'WARE_KIND_SCENARIO' => $scenario,
                'APP_ENV' => 'testing',
                'CACHE_DRIVER' => 'array',
                'CACHE_STORE' => 'array',
                'SESSION_DRIVER' => 'array',
                'QUEUE_CONNECTION' => 'sync',
            ], null, 170);
            $process->run();
            $output = (string) preg_replace('/\e\[[0-9;]*m/', '', $process->getOutput() . $process->getErrorOutput());
        } finally {
            @unlink($file);
        }
        $this->assertSame(1, preg_match('/^RESULT:(.*)$/m', $output, $m), 'the probe answered; output: ' . substr($output, -1200));
        $result = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertArrayNotHasKey('error', $result, (string) ($result['error'] ?? ''));

        return [(int) $process->getExitCode(), $output, $result];
    }

    public function test_a_store_without_the_rewards_feature_registers_its_kind_and_pays_through_the_engine_and_the_older_port(): void
    {
        [$code, , $r] = $this->child('store', ['AnimatedMedia', 'Mall']);

        $this->assertSame(0, $code);
        $this->assertTrue($r['registry_bound'], 'the base registry is always there');
        $this->assertSame('WareKind', $r['kind']);
        $this->assertSame('WareRewardGrant', $r['granter']);
        $this->assertNull($r['check']);
        $this->assertTrue($r['granted']);
        $this->assertSame(1, $r['packs']);
        $this->assertSame('target1', $r['picker_field']);
    }

    public function test_rewards_without_the_store_has_no_product_kind(): void
    {

        [$code, , $r] = $this->child('rewards', ['Wallet']);

        $this->assertSame(0, $code);
        $this->assertNotContains('ware', $r['options']);
        $this->assertSame('NullRewardKind', $r['kind']);
        $this->assertFalse($r['payable_ware']);
        $this->assertFalse($r['granted']);
        $this->assertSame(SkipReason::FeatureClosed->value, $r['reason']);
        $this->assertSame(0, $r['packs'], 'a product reached a bag with nobody serving the kind');
    }
}
