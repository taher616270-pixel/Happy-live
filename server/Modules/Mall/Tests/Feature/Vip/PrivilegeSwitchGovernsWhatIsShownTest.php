<?php

namespace Modules\Mall\Tests\Feature\Vip;

use App\Admin\Support\PanelSlots;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Providers\MallServiceProvider;
use Modules\Mall\Support\UserPackHelper;
use Tests\TestCase;

/**
 * The user's own button for a privilege (`vip.privilege_has`, asked through the feature call, answered false when nobody answers) governs
 * what the store shows of it: the frame, profile frame, bubble, entrance, wabble and the icon. A pack that came with a level is shown only
 * while the answer is true; what the user bought himself is his own and no button hides it.
 */
class PrivilegeSwitchGovernsWhatIsShownTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int,bool> kind => the answer of the switch */
    private array $on = [];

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
        FeatureCalls::register('vip.privilege_has', 'mall', fn ($user, $type): bool => $this->on[(int) $type] ?? false);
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

    private function ware(int $type): int
    {
        return DB::table('wares')->insertGetId(['name' => 'PS-w', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4, 'price' => 1, 'expire' => 30, 'num' => 1, 'img1' => "i{$type}.png", 'img2' => "f{$type}.png", 'show_img' => "s{$type}.png", 'image_type' => 'png', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function user(): User
    {
        return User::factory()->create();
    }

    private function wear(User $user, int $type, bool $withLevel): int
    {
        $ware = $this->ware($type);
        DB::table('packs')->insert([
            'user_id' => $user->id, 'type' => $type, 'target_id' => $ware, 'is_used' => 1, 'using' => 1, 'get_type' => $withLevel ? 1 : 4, 'num' => 1,
            'vip_user_id' => $withLevel ? 999000 + $type : null,
            'expire' => time() + 864000, 'days' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $ware;
    }

    /** @return array<string, array{0:int, 1:callable}> kind => how to read what is shown of it */
    public static function kinds(): array
    {
        return [
            'avatar frame (4)' => [4, fn (User $u) => UserPackHelper::getFrameId($u)],
            'profile frame (28)' => [28, fn (User $u) => UserPackHelper::getProfileFrameId($u)],
            'bubble (5)' => [5, fn (User $u) => UserPackHelper::getBubbleId($u)],
            'entrance (6)' => [6, fn (User $u) => UserPackHelper::getIntroId($u)],
            'wabble (12)' => [12, fn (User $u) => UserPackHelper::getWabbleId($u)],
        ];
    }

    /** @dataProvider kinds */
    public function test_a_level_pack_shows_while_the_switch_is_on_and_hides_while_it_is_off(int $kind, callable $shown): void
    {
        $user = $this->user();
        $ware = $this->wear($user, $kind, true);

        $this->on[$kind] = true;
        $this->assertSame($ware, (int) $shown($user), 'switch on: shown');

        $this->on[$kind] = false;
        $this->assertEmpty($shown($user), 'switch off: not shown');
        $this->assertEmpty($shown(User::with('packs')->findOrFail($user->id)), 'the same with the packs preloaded');
    }

    /** @dataProvider kinds */
    public function test_what_the_user_bought_himself_shows_whatever_the_switch_says(int $kind, callable $shown): void
    {
        $user = $this->user();
        $ware = $this->wear($user, $kind, false);

        $this->on[$kind] = false;
        $this->assertSame($ware, (int) $shown($user));
    }

    public function test_the_icon_follows_its_switch(): void
    {
        $user = $this->user();
        $this->wear($user, 10, true);

        $this->on[10] = true;
        $this->assertSame('s10.png', UserPackHelper::getVipIcon($user));
        $this->on[10] = false;
        $this->assertSame('', UserPackHelper::getVipIcon($user));
    }

    public function test_with_nobody_answering_a_level_pack_is_not_shown(): void
    {
        FeatureCalls::flush();
        $user = $this->user();
        $this->wear($user, 4, true);
        $this->wear($user, 10, true);

        $this->assertEmpty(UserPackHelper::getFrameId($user));
        $this->assertSame('', UserPackHelper::getVipIcon($user));
    }

    public function test_every_kind_is_registered_with_the_users_own_switch(): void
    {
        foreach ([4, 28, 5, 6, 12, 18] as $kind) {
            $this->assertTrue((bool) (PanelSlots::get('vip.privileges', (string) $kind)['user_switch'] ?? false), "kind {$kind} has no user switch");
        }
    }
}
