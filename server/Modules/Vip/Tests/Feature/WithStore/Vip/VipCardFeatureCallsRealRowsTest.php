<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\WithStore\Vip;

use Modules\Vip\Tests\Feature\Vip\PrivilegeSwitchEnforcementTest;

use App\Helpers\UserCommon;
use App\Models\User;
use Modules\Mall\Models\Ware;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Entities\OVip;
use Modules\Mall\Tests\Support\LegacyCalcs;
use Tests\TestCase;

/**
 * U5, the VIP side: the nine VIP questions the base asks (MembershipCard::card, rank*, ware*, colorV2, tiers) are answered by the
 * VIP feature through FeatureCalls 'vip.*'. Real provider (the registry is NOT flushed), real rows (a user who really holds a VIP
 * level, wares of that level), compared field by field with the CalcsTrait bodies as they were (tests/Support/LegacyCalcs, a verbatim
 * copy taken from main before the move). Red when a registration is missing or an answer drifts.
 */
final class VipCardFeatureCallsRealRowsTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use \Modules\Vip\Tests\Support\RequiresTheStore;

    protected array $needsFeatures = ['Vip'];

    use DatabaseTransactions;

    private const NAMES = ['vip.card'];

    private int $level;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        // a level no ware or VIP level of the shared test database uses, so the first ware of the level is ours
        $taken = array_merge(DB::table('wares')->pluck('level')->all(), DB::table('o_vips')->pluck('level')->all());
        $free = array_values(array_diff(range(40, 120), array_map('intval', $taken)));
        $this->assertNotEmpty($free, 'the shared test database has no free level left');
        $this->level = $free[array_rand($free)];
    }

    /** @param list<int> $privilegeTypes the VIP privileges (vip_privileges.type) the level carries: 14 = vip_gifts, 22 = vip_upload_gif */
    private function holder(array $privilegeTypes = [], bool $withWares = true, string $clock = 'active'): User
    {
        $user = User::factory()->create();
        $id = DB::table('o_vips')->insertGetId([
            'level' => $this->level, 'name' => 'u5-vip', 'price' => 11, 'expire' => 30, 'img' => 'ovip/u5.png',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($privilegeTypes as $type) {
            $privilegeId = DB::table('vip_privileges')->insertGetId(['name' => "u5-priv-{$type}", 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('vip_prev')->insert(['o_vip_id' => $id, 'o_vip_privilege_id' => $privilegeId]);
        }
        foreach ($withWares ? [10 => 'icon', 12 => 'rank', 18 => 'name'] : [] as $type => $label) {
            Ware::create([
                'type' => $type, 'get_type' => 1, 'level' => $this->level, 'name' => "u5-$label", 'price' => 1, 'expire' => 5,
                'enable' => 1, 'show_img' => "u5/$label.png", 'color' => $type === 18 ? '#abcdef' : 'NULL',
            ]);
        }
        $this->assertTrue(app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($user, OVip::findOrFail($id), 7, null, 'u5-test', 1));
        // a level starts its clock on the first wear (expire NULL until then): start it, so the holder is "active" for UserVip
        $clocks = [
            'active' => ['expire' => now()->addDays(7)->timestamp, 'is_used' => 1],
            'expired' => ['expire' => now()->subDay()->timestamp, 'is_used' => 1],
            'switched_off' => ['expire' => now()->addDays(7)->timestamp, 'is_used' => 0],
        ];
        DB::table('users_vips')->where('user_id', $user->id)->update($clocks[$clock]);
        $user = $user->fresh();
        if ($clock === 'active') {
            $this->assertNotNull($user->UserVip, 'the fixture is a real, active holder: otherwise every answer is the empty one and the comparison proves nothing');
        } else {
            $this->assertNull($user->UserVip, 'a locked VIP (expired or switched off) is not an active one');
        }

        return $user;
    }

    /** @return array<string, array{0: string, 1: callable, 2: callable}> */
    private function pairs(): array
    {
        return [
            'ovip_center' => ['ovip_center', fn ($u) => \App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'card', $u), fn ($u) => LegacyCalcs::ovip_center($u)],
            'ovip_center_v2' => ['ovip_center_v2', fn ($u) => \App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'cardV2', $u), fn ($u) => LegacyCalcs::ovip_center_v2($u)],
            'ovip_center_rank' => ['ovip_center_rank', fn ($u) => \App\Support\FeatureCalls::call('vip.card', 0, 'rank', $u), fn ($u) => LegacyCalcs::ovip_center_rank($u)],
            'ovip_center_rank_img' => ['ovip_center_rank_img', fn ($u) => \App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'rankImage', $u), fn ($u) => LegacyCalcs::ovip_center_rank_img($u)],
            'ovip_center_rank_img_v2' => ['ovip_center_rank_img_v2', fn ($u) => \App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'rankImageV2', $u), fn ($u) => LegacyCalcs::ovip_center_rank_img_v2($u)],
            'wareUserVip icon' => ['wareUserVip', fn ($u) => \App\Support\FeatureCalls::call('vip.card', '', 'ware', $u, ['type' => 10, 'item' => 'show_img', 'isLatest' => false]), fn ($u) => LegacyCalcs::wareUserVip($u, 10, 'show_img')],
            'wareUserVip NULL color' => ['wareUserVip', fn ($u) => \App\Support\FeatureCalls::call('vip.card', '', 'ware', $u, ['type' => 10, 'item' => 'color', 'isLatest' => false]), fn ($u) => LegacyCalcs::wareUserVip($u, 10, 'color')],
            'wareUserVip rank' => ['wareUserVip', fn ($u) => \App\Support\FeatureCalls::call('vip.card', '', 'ware', $u, ['type' => 12, 'item' => 'show_img', 'isLatest' => false]), fn ($u) => LegacyCalcs::wareUserVip($u, 12, 'show_img')],
            'wareUserVip ware column' => ['wareUserVip', fn ($u) => \App\Support\FeatureCalls::call('vip.card', '', 'ware', $u, ['type' => 18, 'item' => 'show_img', 'isLatest' => false]), fn ($u) => LegacyCalcs::wareUserVip($u, 18, 'show_img')],   // the 18 COLOUR is the privilege's since #1309 (PrivilegeSwitchEnforcementTest)
            'wareUserVipV2 rank' => ['wareUserVipV2', fn ($u) => \App\Support\FeatureCalls::call('vip.card', null, 'wareV2', $u, ['type' => 12, 'item' => 'show_img', 'isLatest' => false]), fn ($u) => LegacyCalcs::wareUserVipV2($u, 12, 'show_img')],
            'wareUserVipColorV2' => ['wareUserVipColorV2', fn ($u) => \App\Support\FeatureCalls::call('vip.card', '', 'colorV2', $u, ['type' => 10]), fn ($u) => LegacyCalcs::wareUserVipColorV2($u, 10)],   // type 18 reads the privilege colour since #1309
        ];
    }

    private function asJson(mixed $v): string
    {
        // vip_gifts left the card in 1.1.104 (the old calculator still writes it): both sides are compared without it
        $strip = function (mixed $x) use (&$strip) {
            if ($x instanceof \JsonSerializable) { $x = $x->jsonSerialize(); }
            if (is_object($x)) { $x = (array) $x; }
            if (! is_array($x)) { return $x; }
            unset($x['vip_gifts']);

            return array_map($strip, $x);
        };
        $v = $strip($v);

        return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    public function test_the_vip_feature_registers_every_name_the_base_asks(): void
    {
        foreach (self::NAMES as $name) {
            $this->assertTrue(FeatureCalls::has($name), "{$name} is registered by the VIP provider at boot");
        }
    }

    public function test_a_real_holder_gets_exactly_the_answers_the_trait_gave(): void
    {
        $user = $this->holder();

        foreach ($this->pairs() as $label => [, $new, $old]) {
            $this->assertSame($this->asJson($old($user)), $this->asJson($new($user)), $label);
            $this->assertSame($this->asJson($old($user->id)), $this->asJson($new($user->id)), "by id: {$label}");
        }
        $center = \App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'card', $user);
        $this->assertSame($this->level, $center['level'], 'the level is the real one');
        $this->assertSame('u5/icon.png', $center['img']);
        $this->assertSame('', \App\Support\FeatureCalls::call('vip.card', '', 'ware', $user, ['type' => 10, 'item' => 'color', 'isLatest' => false]), "the literal 'NULL' of a ware column is read as empty");
    }

    /** @return array<string, array{0: list<int>, 1: bool, 2: bool}> */
    public static function privilegeSets(): array
    {
        return ['both' => [[14, 22], true, true], 'gifts only' => [[14], true, false], 'upload gif only' => [[22], false, true], 'none' => [[], false, false], 'other types only' => [[5, 12], false, false]];
    }

    /** @dataProvider privilegeSets */
    public function test_the_card_carries_the_privileges_of_the_level_exactly_as_before(array $types, bool $gifts, bool $uploadGif): void
    {
        $user = $this->holder($types);

        $new = \App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'card', $user);
        // VIP 1.1.104: the card no longer carries vip_gifts (the app never read it; the gifts feature owns that kind); vip_upload_gif is the registered kind that names it
        $this->assertArrayNotHasKey('vip_gifts', $new);
        $this->assertSame($uploadGif, $new['vip_upload_gif'], 'vip_upload_gif is the animated-avatar kind (22)');
        $legacy = (array) LegacyCalcs::ovip_center($user);
        unset($legacy['vip_gifts']);
        $this->assertSame($this->asJson($legacy), $this->asJson($new));
        $this->assertSame($this->asJson(LegacyCalcs::ovip_center_v2($user)), $this->asJson(\App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'cardV2', $user)));
    }

    public function test_a_vip_whose_level_has_no_wares_keeps_its_answers(): void
    {
        $user = $this->holder([14], withWares: false);

        foreach ($this->pairs() as $label => [, $new, $old]) {
            $this->assertSame($this->asJson($old($user)), $this->asJson($new($user)), "vip without wares: {$label}");
        }
        $center = \App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'card', $user);
        $this->assertSame($this->level, $center['level'], 'the level is still shown');
        $this->assertSame('', $center['img'], 'no icon ware, no icon');
        $this->assertSame(0, $center['ware_id']);
        $this->assertSame('', \App\Support\FeatureCalls::call('vip.card', '', 'ware', $user, ['type' => 10, 'item' => 'show_img', 'isLatest' => false]));
    }

    /** @return array<string, array{0: string}> */
    public static function lockedClocks(): array
    {
        return ['expired' => ['expired'], 'switched off' => ['switched_off']];
    }

    /** @dataProvider lockedClocks */
    public function test_a_locked_vip_answers_as_a_user_without_vip_exactly_as_before(string $clock): void
    {
        $user = $this->holder([14, 22], clock: $clock);

        foreach ($this->pairs() as $label => [, $new, $old]) {
            $this->assertSame($this->asJson($old($user)), $this->asJson($new($user)), "{$clock}: {$label}");
            $this->assertSame($this->asJson($old($user->id)), $this->asJson($new($user->id)), "{$clock} by id: {$label}");
        }
    }

    public function test_a_user_who_holds_no_vip_and_an_id_that_does_not_exist_keep_their_answers(): void
    {
        $plain = User::factory()->create()->fresh();

        foreach ($this->pairs() as $label => [, $new, $old]) {
            $this->assertSame($this->asJson($old($plain)), $this->asJson($new($plain)), "plain user: {$label}");
            $this->assertSame($this->asJson($old(987654321)), $this->asJson($new(987654321)), "missing id: {$label}");
        }
    }
}
