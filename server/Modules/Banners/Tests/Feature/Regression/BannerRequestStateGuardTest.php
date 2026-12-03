<?php

namespace Modules\Banners\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Banners\Entities\BannerRequest;
use Modules\Banners\Admin\Controllers\BannerRequestController;

/**
 * BG - Banner request state guard (adversarial review finding, 2026-08-18).
 *
 * Target:
 *   Modules/Banners/Admin/Controllers/BannerRequestController.php
 *     ::reject  (refund = REAL entity-wallet credit)
 *     ::approve (activates the display)
 *
 * Contract: both transitions are valid ONLY from status='pending', decided
 * under lockForUpdate in the same transaction as the status flip. What we
 * prove:
 *  (1) reject refunds the country wallet exactly once; a replayed reject is
 *      refused (409) with NO second credit — no coin minting.
 *  (2) approve then reject: the reject is refused, no refund is paid out —
 *      a live display can never be combined with a full refund.
 *  (3) reject then approve: refused, the banner is not activated after a
 *      refund was already paid.
 *
 * Permission::check is bypassed by running as a '*' holder (the guard under
 * test is the state machine, not the ACL).
 */
class BannerRequestStateGuardTest extends RegressionTestCase
{
    use \Modules\Banners\Tests\OpensTheHomeTabs;

    protected function tearDown(): void
    {
        $this->restoreTheHomeTabs();
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheHomeTabs();
        foreach (['superadmin_banner_requests', 'home_carousels'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in meow_qa_test.");
            }
        }
        if (!Schema::hasColumn('countries', 'coins')) {
            $this->markTestSkipped('countries.coins not provisioned in meow_qa_test.');
        }
        $this->actingAsStarAdmin();
    }

    private function actingAsStarAdmin(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-bg-owner-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-BG',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('qa-bg-star-' . uniqid(), ['name' => 'qa-bg-star-' . uniqid()]);
        // Vanilla encore can() has no wildcard support, so grant the exact
        // slug Permission::check() asks for (edit-country-banners).
        $permId = DB::table('admin_permissions')->where('slug', 'edit-country-banners')->value('id')
            ?: DB::table('admin_permissions')->insertGetId([
                'name' => 'qa-bg-banners-' . uniqid(), 'slug' => 'edit-country-banners',
                'http_method' => '', 'http_path' => '*',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permId]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId]);

        auth('admin')->login(\App\Models\AdminUser::find($adminId));
        \Illuminate\Support\Facades\Auth::login(\App\Models\Admin::find($adminId));
    }

    /**
     * @return array{0:int,1:int,2:int} [requestId, countryId, managerId]
     */
    private function makePendingRequest(int $coinsDeducted = 500, int $countryCoins = 0): array
    {
        $row = ['name' => 'QA-BG-C-' . uniqid(), 'e_name' => 'QA-BG-C', 'coins' => $countryCoins];
        // iso/iso3 are UNIQUE since 2026_08_19_170000 (and 'QA'/'QAT' are the
        // real Qatar) — generate per-row values instead of static codes.
        foreach (['phone_code' => '000', 'language' => 'en', 'iso' => 'Q-' . uniqid(), 'iso3' => 'Q3-' . uniqid(), 'flag' => '', 'continent_name' => 'QA', 'e_continent_name' => 'QA', 'status' => '0'] as $col => $val) {
            if (Schema::hasColumn('countries', $col)) {
                $row[$col] = $val;
            }
        }
        $countryId = DB::table('countries')->insertGetId($row);

        $managerId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-bg-cm-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-BG-CM',
            'type'       => 'country',
            'country_id' => $countryId,
            'di'         => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // The QA schema carries an FK superadmin_banner_requests.user_id ->
        // users.id; production stores the ADMIN id here. Insert a bare users
        // row with the same id so the FK is satisfied without changing
        // semantics (raw insert: the factory's cascade rows would block the
        // id rewrite).
        if (!DB::table('users')->where('id', $managerId)->exists()) {
            DB::table('users')->insert([
                'id'         => $managerId,
                'name'       => 'QA-BG-FK',
                'email'      => 'qa-bg-' . uniqid() . '@example.test',
                'password'   => bcrypt('x'),
                'uid'       => (string) random_int(1000000, 9999999),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $carouselId = DB::table('home_carousels')->insertGetId(
            array_merge(
                ['created_at' => now(), 'updated_at' => now(), 'type' => 'normal', 'input' => 0],
                Schema::hasColumn('home_carousels', 'enable') ? ['enable' => 0] : [],
                Schema::hasColumn('home_carousels', 'img') ? ['img' => ''] : []
            )
        );

        $requestId = DB::table('superadmin_banner_requests')->insertGetId([
            'user_id'          => $managerId,
            'home_carousel_id' => $carouselId,
            'coins_deducted'   => $coinsDeducted,
            'status'           => 'pending',
            'notes'            => 'display_qa_strip_a',
            'hours'            => 1,
            'created_at'       => now(), 'updated_at' => now(),
        ]);

        return [$requestId, $countryId, $managerId];
    }

    private function countryCoins(int $countryId): int
    {
        return (int) DB::table('countries')->where('id', $countryId)->value('coins');
    }

    private function controller(): BannerRequestController
    {
        return app(BannerRequestController::class);
    }

    /** (1) replayed reject refunds exactly once. */
    public function test_replayed_reject_refunds_exactly_once(): void
    {
        if (! \Nwidart\Modules\Facades\Module::isEnabled('AdminPositions')) {
            $this->markTestSkipped('the refund of a rejected paid banner request is the country feature (admin_positions): it is not installed');
        }
        [$requestId, $countryId] = $this->makePendingRequest(500, 0);

        $first = $this->controller()->reject($requestId);
        $this->assertTrue((bool) $first->getData(true)['success'], 'First reject must succeed.');
        $this->assertSame(500, $this->countryCoins($countryId), 'First reject pays the refund once.');

        $second = $this->controller()->reject($requestId); // replay / double-click
        $this->assertFalse((bool) $second->getData(true)['success'], 'A replayed reject must be refused.');
        $this->assertSame(409, $second->getStatusCode());
        $this->assertSame(500, $this->countryCoins($countryId), 'A replayed reject must NOT credit again (no coin minting).');

        $this->assertSame('rejected', BannerRequest::find($requestId)->status);
    }

    /** (2) approve then reject: no refund after activation. */
    public function test_reject_after_approve_pays_no_refund(): void
    {
        [$requestId, $countryId] = $this->makePendingRequest(500, 0);

        $approve = $this->controller()->approve($requestId);
        $this->assertTrue((bool) $approve->getData(true)['success'], 'Approve from pending must succeed.');

        $reject = $this->controller()->reject($requestId);
        $this->assertFalse((bool) $reject->getData(true)['success'], 'Reject after approve must be refused.');
        $this->assertSame(0, $this->countryCoins($countryId), 'No refund may be paid for an approved (live) banner.');
        $this->assertSame('approved', BannerRequest::find($requestId)->status, 'Status must stay approved.');
    }

    /** (3) reject then approve: no activation after a refund. */
    public function test_approve_after_reject_is_refused(): void
    {
        if (! \Nwidart\Modules\Facades\Module::isEnabled('AdminPositions')) {
            $this->markTestSkipped('the refund of a rejected paid banner request is the country feature (admin_positions): it is not installed');
        }
        [$requestId, $countryId] = $this->makePendingRequest(500, 0);

        $this->controller()->reject($requestId);
        $this->assertSame(500, $this->countryCoins($countryId));

        $approve = $this->controller()->approve($requestId);
        $this->assertFalse((bool) $approve->getData(true)['success'], 'Approve after reject must be refused.');
        $this->assertSame('rejected', BannerRequest::find($requestId)->status, 'Status must stay rejected.');

        // The refunded coins stay refunded; nothing was double-processed.
        $this->assertSame(500, $this->countryCoins($countryId));
    }

    /** replayed approve is refused too (idempotent activation). */
    public function test_replayed_approve_is_refused(): void
    {
        [$requestId] = $this->makePendingRequest(500, 0);

        $first = $this->controller()->approve($requestId);
        $this->assertTrue((bool) $first->getData(true)['success']);

        $second = $this->controller()->approve($requestId);
        $this->assertFalse((bool) $second->getData(true)['success'], 'A replayed approve must be refused.');
        $this->assertSame(409, $second->getStatusCode());
    }
}