<?php

namespace Modules\AgencyApp\Tests\Concerns;

use App\Models\Admin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;

/**
 * Karam's probe of 11-12 (a country or region portal account holding EVERY permission, real HTTP requests), shared by the tests that keep the app's
 * money off the portal pages: a country of its own, an account of a portal with the administrator role (and the wildcard when asked), and the
 * needles a page carries.
 */
trait ProbesPortalMoney
{
    use ProvisionsAdminRbac;

    private int $country;

    protected function setUpPortalMoneyProbe(): void
    {
        Cache::put('host_agency', 1);
        $this->country = (int) DB::table('countries')->insertGetId(['name' => 'QA-PPM-' . uniqid(), 'e_name' => 'QA-PPM-EN-' . uniqid(), 'status' => '1', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** a portal account with the administrator role: every permission there is */
    private function account(string $type, bool $wildcard = false): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-ppm-' . $type . '-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA PPM ' . $type, 'type' => $type,
            'country_id' => $type === 'country' ? $this->country : 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($type === 'region') {
            $region = DB::table('regions')->insertGetId(['name' => 'QA-PPM-R-' . uniqid(), 'manager_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('region_countries')->insert(['region_id' => $region, 'country_id' => $this->country, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        if ($wildcard) {
            // the wildcard permission, so the panel's own permission check lets the request through and what refuses it is the guard under test
            $pid = DB::table('admin_permissions')->insertGetId(['name' => 'All ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_user_permissions')->insert(['user_id' => $id, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    /** @return list<string> the needles the page carries; the page must answer 200 (a 500 page carries no needle and would pass for clean) */
    private function marks(string $uri, Admin $as, array $needles): array
    {
        $html = $this->opened($uri, $as);

        return array_values(array_filter($needles, fn ($n) => str_contains($html, (string) $n)));
    }

    /** the page, which must answer 200 and must not be an exception Encore drew inside a 200 page (partials/exception: such a page carries no money word either) */
    private function opened(string $uri, Admin $as): string
    {
        $response = $this->actingAs($as, 'admin')->get($uri);
        $this->assertSame(200, $response->getStatusCode(), "{$uri} did not open");
        $html = (string) $response->getContent();
        $this->assertStringNotContainsString('laravel-admin-exception-trace', $html, "{$uri} drew an exception");
        $this->assertStringNotContainsString(__('An error occurred while loading this page.'), $html, "{$uri} drew an exception");

        return $html;
    }
}
