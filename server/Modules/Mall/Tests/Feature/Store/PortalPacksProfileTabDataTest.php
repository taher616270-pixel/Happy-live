<?php

namespace Modules\Mall\Tests\Feature\Store;

use App\Admin\Support\ProfileTabData;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Regression\RegressionTestCase;

/** P9: the Packs tab of the country / region / BD portals' profile is the store's own loader ('portal.packs'); its data is what the portal screen computed itself. */
class PortalPacksProfileTabDataTest extends RegressionTestCase
{
    protected function tearDown(): void
    {
        ProfileTabData::flush();
        parent::tearDown();
    }

    private function packFixture(User $user, int $type, int $isUsed = 0): int
    {
        $ware = DB::table('wares')->insertGetId([
            'name' => 'QA-P9-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4,
            'price' => 100, 'expire' => 7, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return (int) DB::table('packs')->insertGetId([
            'user_id' => $user->id, 'type' => $type, 'get_type' => 4, 'target_id' => $ware, 'num' => 1, 'days' => 7,
            'is_used' => $isUsed, 'using' => 0, 'use_num' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** the tab's data exactly as Screens\PortalUsersController computed it before P9 (the body moved out verbatim) */
    private function legacyPackTab(User $user): array
    {
        $id = $user->id;
        $type = \Modules\Wallet\Support\ProfileChargeTab::packType() ?? 4;
        $packs = \Modules\Mall\Models\Pack::where('user_id', $id)->where('type', $type)->with('admin', 'userVip')->whereHas('ware')->with(['ware' => function ($q) {
            $q->select('id', 'show_img');
        }])->orderByDesc('is_used')->paginate(10, ['*'], 'pack_page');
        $typeMap = \Modules\Mall\Support\WareTypes::PACK_USER;
        $types = collect($typeMap);
        $userPackTypes = \Modules\Mall\Models\Pack::where('user_id', $id)->pluck('type')->unique()->toArray();
        $currentType = \Modules\Wallet\Support\ProfileChargeTab::packType() ?? $types->keys()->first();
        if ($userPackTypes) {
            $types = collect($typeMap)->filter(fn ($name, $key) => in_array($key, $userPackTypes));
        }

        return compact('packs', 'types', 'currentType');
    }

    /** @return array<string,array{0:?string}> */
    public static function packTypeQueries(): array
    {
        return ['no type: defaults to 4' => [null], 'type=5' => ['5'], 'a type the user has no pack of' => ['6']];
    }

    /** @dataProvider packTypeQueries */
    public function test_the_store_packs_loader_returns_what_the_portal_screen_computed_itself(?string $queryType): void
    {
        $user = $this->makeUser();
        $mine4a = $this->packFixture($user, 4, 0);
        $mine4b = $this->packFixture($user, 4, 1);
        $mine5 = $this->packFixture($user, 5);
        $this->packFixture($this->makeUser(), 4);
        $orphan = $this->packWithoutWare($user, 4);

        ProfileTabData::flush();
        \Modules\Mall\Providers\MallServiceProvider::registerPortalProfileTabData();
        $request = Request::create('/x', 'GET', $queryType === null ? [] : ['type' => $queryType]);
        app()->instance('request', $request);

        $got = ProfileTabData::load('portal.packs', $user, $request);
        $want = $this->legacyPackTab($user);

        $this->assertSame(['packs', 'types', 'currentType'], array_keys($got));
        $this->assertNotContains($orphan, $got['packs']->pluck('id')->all(), 'a pack whose ware is gone is not listed');
        $this->assertSame($want['packs']->pluck('id')->all(), $got['packs']->pluck('id')->all());
        $this->assertSame($want['packs']->total(), $got['packs']->total());
        $this->assertSame($want['types']->all(), $got['types']->all());
        $this->assertEquals($want['currentType'], $got['currentType']);
        $this->assertSame([4, 5], $got['types']->keys()->map(fn ($k) => (int) $k)->values()->all(), 'only the types the user owns');
        if ($queryType === null) {
            $this->assertSame([$mine4b, $mine4a], $got['packs']->pluck('id')->all(), 'is_used first, only type 4');
        } elseif ($queryType === '5') {
            $this->assertSame([$mine5], $got['packs']->pluck('id')->all());
        } else {
            $this->assertSame([], $got['packs']->pluck('id')->all());
        }
    }

    public function test_a_user_without_packs_keeps_every_type_in_the_loader_output(): void
    {
        $user = $this->makeUser();
        ProfileTabData::flush();
        \Modules\Mall\Providers\MallServiceProvider::registerPortalProfileTabData();
        $request = Request::create('/x', 'GET');
        app()->instance('request', $request);

        $got = ProfileTabData::load('portal.packs', $user, $request);

        $this->assertSame(collect(\Modules\Mall\Support\WareTypes::PACK_USER)->all(), $got['types']->all(), 'the filter applies only when the user owns packs');
        $this->assertSame(0, $got['packs']->total());
    }

    private function packWithoutWare(User $user, int $type): int
    {
        return (int) DB::table('packs')->insertGetId([
            'user_id' => $user->id, 'type' => $type, 'get_type' => 4, 'target_id' => 987654321, 'num' => 1, 'days' => 7,
            'is_used' => 1, 'using' => 0, 'use_num' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_packs_page_is_paged_by_pack_page_ten_at_a_time(): void
    {
        $user = $this->makeUser();
        $ids = [];
        for ($i = 0; $i < 12; $i++) {
            $ids[] = $this->packFixture($user, 4);
        }
        $this->packWithoutWare($user, 4);
        ProfileTabData::flush();
        \Modules\Mall\Providers\MallServiceProvider::registerPortalProfileTabData();

        $load = function (array $query) use ($user) {
            $request = Request::create('/x', 'GET', $query);
            app()->instance('request', $request);

            return ProfileTabData::load('portal.packs', $user, $request)['packs'];
        };

        $first = $load([]);
        $second = $load(['pack_page' => 2]);
        $wrongName = $load(['page' => 2]);

        $this->assertSame(12, $first->total(), 'the ware-less pack is not counted');
        $this->assertSame(10, $first->count());
        $this->assertSame(2, $second->count());
        $this->assertSame(2, $second->currentPage());
        $this->assertSame(1, $wrongName->currentPage(), "only 'pack_page' pages this tab");
        $this->assertSame('pack_page', $second->getPageName());
    }
}
