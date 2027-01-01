<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\WithStore\Vip;

use App\Helpers\UserCommon;
use App\Models\User;
use Modules\Mall\Models\Ware;
use Modules\Gifts\Providers\GiftsServiceProvider;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Providers\AgencyAppServiceProvider;
use Modules\Family\Providers\FamilyServiceProvider;
use Modules\Mall\Providers\MallServiceProvider;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Providers\VipServiceProvider;
use Modules\Mall\Tests\Support\LegacyCalcs;
use Tests\TestCase;

/**
 * W6 U5, council condition: the SHAPE of every VIP answer stays what CalcsTrait gave, to the letter (stdClass, '', 0, null...), in
 * the four states a caller can be in - a user given by id, a user given as a model, a user without VIP, a VIP whose level has no
 * ware - and when the VIP feature is closed (the FeatureCalls default). The old bodies are tests/Support/LegacyCalcs.
 */
final class VipCardReturnShapeContractTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    protected array $needsFeatures = ['Vip'];

    use DatabaseTransactions;

    private int $level;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $taken = array_merge(DB::table('wares')->pluck('level')->all(), DB::table('o_vips')->pluck('level')->all());
        $free = array_values(array_diff(range(40, 120), array_map('intval', $taken)));
        $this->assertNotEmpty($free);
        $this->level = $free[array_rand($free)];
    }

    protected function tearDown(): void
    {
        FeatureCalls::flush();
        // only the features that are on answer again: a closed one that registers here leaves its calls behind for every later test (a closed VIP answered vip.valid_ids and read a table that is not there)
        foreach ([
            'AgencyApp' => AgencyAppServiceProvider::class, 'Family' => FamilyServiceProvider::class, 'Gifts' => GiftsServiceProvider::class,
            'Mall' => MallServiceProvider::class,
            'Vip' => VipServiceProvider::class,
        ] as $module => $provider) {
            if (\Nwidart\Modules\Facades\Module::has($module) && \Nwidart\Modules\Facades\Module::isEnabled($module)) {
                $provider::registerFeatureCalls();
                if ($module === 'Mall') {
                    \Modules\Mall\Providers\MallServiceProvider::registerBagFeatureCalls();
                }
            }
        }
        parent::tearDown();
    }

    private function holder(bool $withWares): User
    {
        $user = User::factory()->create();
        $id = DB::table('o_vips')->insertGetId([
            'level' => $this->level, 'name' => 'u5-shape', 'price' => 11, 'expire' => 30, 'img' => 'ovip/u5s.png',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($withWares) {
            foreach ([10 => 'icon', 12 => 'rank', 18 => 'name'] as $type => $label) {
                Ware::create([
                    'type' => $type, 'get_type' => 1, 'level' => $this->level, 'name' => "u5s-$label", 'price' => 1, 'expire' => 5,
                    'enable' => 1, 'show_img' => "u5s/$label.png", 'color' => $type === 18 ? '#123456' : 'NULL',
                ]);
            }
        }
        $this->assertTrue(app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($user, OVip::findOrFail($id), 7, null, 'u5-shape', 1));
        DB::table('users_vips')->where('user_id', $user->id)->update(['expire' => now()->addDays(7)->timestamp]);
        $user = $user->fresh();
        $this->assertNotNull($user->UserVip, 'a real, active holder');

        return $user;
    }

    /** @return array<string, array{0: callable, 1: callable}> every VIP question: [the base's answer, the old body's answer] */
    private function questions(): array
    {
        return [
            'ovip_center' => [fn ($u) => \App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'card', $u), fn ($u) => LegacyCalcs::ovip_center($u)],
            'ovip_center_v2' => [fn ($u) => \App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'cardV2', $u), fn ($u) => LegacyCalcs::ovip_center_v2($u)],
            'ovip_center_rank' => [fn ($u) => \App\Support\FeatureCalls::call('vip.card', 0, 'rank', $u), fn ($u) => LegacyCalcs::ovip_center_rank($u)],
            'ovip_center_rank_img' => [fn ($u) => \App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'rankImage', $u), fn ($u) => LegacyCalcs::ovip_center_rank_img($u)],
            'ovip_center_rank_img_v2' => [fn ($u) => \App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'rankImageV2', $u), fn ($u) => LegacyCalcs::ovip_center_rank_img_v2($u)],
            'wareUserVip' => [fn ($u) => \App\Support\FeatureCalls::call('vip.card', '', 'ware', $u, ['type' => 18, 'item' => 'show_img', 'isLatest' => false]), fn ($u) => LegacyCalcs::wareUserVip($u, 18, 'show_img')],   // the 18 COLOUR is the privilege's since #1309
            'wareUserVipV2' => [fn ($u) => \App\Support\FeatureCalls::call('vip.card', null, 'wareV2', $u, ['type' => 12, 'item' => 'show_img', 'isLatest' => false]), fn ($u) => LegacyCalcs::wareUserVipV2($u, 12, 'show_img')],
            'wareUserVipColorV2' => [fn ($u) => \App\Support\FeatureCalls::call('vip.card', '', 'colorV2', $u, ['type' => 10]), fn ($u) => LegacyCalcs::wareUserVipColorV2($u, 10)],
        ];
    }

    private function shape(mixed $v): string
    {
        // vip_gifts left the card in 1.1.104 (the old calculator still writes it): both sides are compared without it
        if (is_array($v)) {
            unset($v['vip_gifts']);
        }
        return (is_object($v) ? get_class($v) : gettype($v)) . '|' . json_encode($v, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    private function assertSameAsTheOldBodies(mixed $subject, string $state): void
    {
        foreach ($this->questions() as $name => [$new, $old]) {
            $this->assertSame($this->shape($old($subject)), $this->shape($new($subject)), "{$state}: {$name}");
        }
    }

    public function test_a_holder_given_by_id_and_given_as_a_model_gets_the_old_shapes(): void
    {
        $user = $this->holder(true);

        $this->assertSameAsTheOldBodies($user, 'holder as a model');
        $this->assertSameAsTheOldBodies((int) $user->id, 'holder by id');
        $this->assertIsArray(\App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'card', (int) $user->id), 'a real holder gets the card array');
    }

    public function test_a_user_without_vip_gets_the_old_shapes_by_id_and_as_a_model(): void
    {
        $plain = User::factory()->create()->fresh();

        $this->assertSameAsTheOldBodies($plain, 'plain model');
        $this->assertSameAsTheOldBodies((int) $plain->id, 'plain id');
        $this->assertInstanceOf(\stdClass::class, \App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'card', $plain), 'no VIP: an empty object, not null');
    }

    public function test_a_vip_whose_level_has_no_ware_gets_the_old_shapes(): void
    {
        $user = $this->holder(false);

        $this->assertSameAsTheOldBodies($user, 'vip without wares, model');
        $this->assertSameAsTheOldBodies((int) $user->id, 'vip without wares, id');
        $this->assertSame('', \App\Support\FeatureCalls::call('vip.card', '', 'colorV2', $user, ['type' => 18]), 'no ware: the empty string');
    }
}
