<?php

namespace Modules\Vip\Tests\Feature\Vip;

use App\Admin\Support\ProfileTabData;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Providers\VipServiceProvider;
use Tests\TestCase;

/** P9: the VIPs tab data of the portals' user profile is the VIP feature's own ('portal.vips'), the same rows PortalUsersController queried itself. */
class PortalVipsProfileTabDataTest extends TestCase
{
    use DatabaseTransactions;

    /** the registry is static: what this test registers by hand must not stay behind to make another test (or this one) pass without VIP registering */
    protected function tearDown(): void
    {
        ProfileTabData::flush();
        parent::tearDown();
    }

    private function give(User $u, int $n): void
    {
        for ($i = 1; $i <= $n; $i++) {
            UserVip::query()->create(['user_id' => $u->id, 'vip_id' => 1, 'level' => $i, 'expire' => 0, 'qty' => 1, 'total' => 0, 'is_used' => 0]);
        }
    }

    public function test_the_vip_feature_registers_the_portal_vips_loader_under_its_own_name(): void
    {
        ProfileTabData::flush();
        VipServiceProvider::registerPortalProfileTabData();

        $this->assertTrue(ProfileTabData::has('portal.vips'));
        $this->assertSame('vip', ProfileTabData::registered()['portal.vips'] ?? null);
    }

    public function test_the_loader_answers_this_users_rows_paginated_by_10_on_vip_page(): void
    {
        ProfileTabData::flush();
        VipServiceProvider::registerPortalProfileTabData();
        $mine = User::factory()->create();
        $other = User::factory()->create();
        $this->give($mine, 12);
        $this->give($other, 3);

        $data = ProfileTabData::load('portal.vips', $mine, Request::create('/'));

        $this->assertSame(['userVips'], array_keys($data));
        $page = $data['userVips'];
        $this->assertInstanceOf(LengthAwarePaginator::class, $page);
        $this->assertSame(12, $page->total());
        $this->assertCount(10, $page->items());
        $this->assertSame('vip_page', $page->getPageName());
        $this->assertSame([$mine->id], collect($page->items())->pluck('user_id')->unique()->values()->all());
    }
}
