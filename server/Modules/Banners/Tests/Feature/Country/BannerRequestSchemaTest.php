<?php

namespace Modules\Banners\Tests\Feature\Country;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Banners\Entities\BannerRequest;
use Tests\TestCase;

/**
 * Two defects in how superadmin_banner_requests is declared, measured
 * 2026-09-15 and fixed by 2026_09_15_210000 and by the entity's $fillable.
 *
 * (1) user_id was FK-constrained to users(id) while every writer stores an
 *     admin_users id (AuthenticateWeb pins auth.defaults.guard to 'admin') and
 *     every reader resolves it there -- CountryAccount maps onto admin_users,
 *     the country screens look the id up in
 *     admin_users, the grid links to /admin/country-users/{user_id}. Filing a
 *     banner request therefore died with SQLSTATE 1452 unless an unrelated
 *     users row happened to carry the same id.
 *
 *     Four existing fixtures (BannerResendTest, PortalBannerGuardTest,
 *     Regression\AdamScopeGapsPortalProfileTest, Regression\BannerRequestStateGuardTest)
 *     create a users row and an admin_users row with a deliberately shared id
 *     to get past it. This test asserts the condition they were forging: an
 *     admin_users id with NO users twin has to insert.
 *
 * (2) created_at was outside $fillable while processResendRequest() writes it,
 *     so the stamp was dropped in silence and getLatestBannerRequest() --
 *     latest(), i.e. ORDER BY created_at DESC -- kept returning the older row.
 */
class BannerRequestSchemaTest extends TestCase
{
    use DatabaseTransactions;

    private int $accountId;

    private int $bannerId;

    protected function setUp(): void
    {
        parent::setUp();

        if (! \Illuminate\Support\Facades\Schema::hasColumn('admin_users', 'country_id')) {
            $this->markTestSkipped('the paid banner requests of the country accounts need the country features (admin_positions)');
        }

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the real MySQL test DB');
        }

        foreach (['countries', 'admin_users', 'users', 'home_carousels', 'superadmin_banner_requests'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table {$table} missing in the test DB");
            }
        }

        $countryId = (int) DB::table('countries')->insertGetId([
            'name' => 'QA-BFK-' . uniqid(), 'e_name' => 'QA-BFK', 'coins' => 100000,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Deliberately NOT mirrored into `users`, and deliberately past the
        // highest users id so the row cannot satisfy the old constraint by
        // coincidence on a database where the two sequences happen to overlap.
        $this->accountId = (int) DB::table('admin_users')->insertGetId([
            'email'   => 'qa-bfk-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-BFK-country',
            'type'       => 'country',
            'country_id' => $countryId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertDatabaseMissing('users', ['id' => $this->accountId]);

        $this->bannerId = (int) DB::table('home_carousels')->insertGetId([
            'img' => 'qa/bfk.png', 'enable' => 1, 'type' => 'normal', 'input' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_request_inserts_for_an_admin_account_that_has_no_users_row(): void
    {
        $request = BannerRequest::create([
            'user_id'          => $this->accountId,
            'home_carousel_id' => $this->bannerId,
            'coins_deducted'   => 20,
            'status'           => 'pending',
            'notes'            => 'display_qa_strip_a',
            'hours'            => 2,
        ]);

        $this->assertDatabaseHas('superadmin_banner_requests', [
            'id'      => $request->id,
            'user_id' => $this->accountId,
        ]);
    }

    public function test_the_user_id_constraint_points_at_admin_users_not_users(): void
    {
        $referenced = DB::table('information_schema.KEY_COLUMN_USAGE')
            ->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'superadmin_banner_requests')
            ->where('COLUMN_NAME', 'user_id')
            ->whereNotNull('REFERENCED_TABLE_NAME')
            ->pluck('REFERENCED_TABLE_NAME')
            ->all();

        $this->assertNotContains(
            'users',
            $referenced,
            'user_id still FKs to users(id); every writer stores an admin_users id.'
        );
    }

    public function test_the_account_relation_resolves_through_admin_users(): void
    {
        $request = BannerRequest::create([
            'user_id'          => $this->accountId,
            'home_carousel_id' => $this->bannerId,
            'coins_deducted'   => 20,
            'status'           => 'pending',
            'notes'            => 'display_qa_strip_a',
            'hours'            => 1,
        ]);

        $this->assertSame(
            'QA-BFK-country',
            $request->requester?->name,
            'user_id must resolve to the country account the screens of the country read.'
        );
    }

    /**
     * The resend path reuses the row and restamps created_at; latest() is what
     * finds it again. Without created_at in $fillable the stamp never lands, so
     * the older request stays "latest" forever.
     */
    public function test_restamping_created_at_makes_the_resent_request_the_latest(): void
    {
        $older = $this->seedRequest(now()->subDays(3));
        $newer = $this->seedRequest(now()->subDay());

        $this->assertSame($newer->id, $this->latestFor($this->bannerId)->id);

        $older->update([
            'status'         => 'pending',
            'coins_deducted' => 40,
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);

        $this->assertDatabaseHas('superadmin_banner_requests', [
            'id'         => $older->id,
            'created_at' => now()->format('Y-m-d H:i:s'),
        ]);

        $this->assertSame(
            $older->id,
            $this->latestFor($this->bannerId)->id,
            'latest() still returns the other request: created_at was filtered out of the update.'
        );
    }

    /**
     * Seeded through the query builder, not the model: the point of the test
     * is the model's mass-assignment rules, so the fixture must not depend on
     * them or a regression would simply flatten every row to the same date and
     * the ordering assertion would pass on a tie.
     */
    private function seedRequest(\Carbon\CarbonInterface $createdAt): BannerRequest
    {
        $id = DB::table('superadmin_banner_requests')->insertGetId([
            'user_id'          => $this->accountId,
            'home_carousel_id' => $this->bannerId,
            'coins_deducted'   => 20,
            'status'           => 'rejected',
            'notes'            => 'display_qa_strip_a',
            'hours'            => 1,
            'created_at'       => $createdAt,
            'updated_at'       => $createdAt,
        ]);

        return BannerRequest::findOrFail($id);
    }

    /**
     * The same query getLatestBannerRequest() runs, minus the auth lookup.
     */
    private function latestFor(int $bannerId): BannerRequest
    {
        return BannerRequest::where('home_carousel_id', $bannerId)
            ->where('user_id', $this->accountId)
            ->latest()
            ->firstOrFail();
    }
}
