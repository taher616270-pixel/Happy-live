<?php

namespace Modules\Mall\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * The rewards table of a super package (/admin/super-package-rewards, the "rewards" column of each row) printed the
 * reward's EXPIRE under the "quantity" heading and its QUANTITY under "expire" - the two values swapped against
 * their own headings, so a package of 7 items for 30 days read as 30 items for 7 days. The two sibling screens
 * (country rewards and their history) print them the right way round; this one now does too.
 */
class SuperPackageRewardsTableColumnsTest extends TestCase
{
    use \Modules\Mall\Tests\Support\RequiresFeatures;

    protected array $needsFeatures = ['Profile'];

    use ProvisionsAdminRbac, DatabaseTransactions, FillsRows;

    public function test_the_quantity_is_under_quantity_and_the_expire_under_expire(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }
        if (! \Illuminate\Support\Facades\Schema::hasTable('super_package_rewards')) {
            $this->markTestSkipped('needs the feature that owns the super package installed');
        }

        \Modules\Mall\Tests\Support\FixturePackageRewardKinds::install(fn ($end) => $this->beforeApplicationDestroyed($end));
        Cache::flush();
        Cache::put('host_agency', 1);
        DB::table('admin_users')->where('id', 1)->delete();
        $adminId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-sp-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA super package',
            'type' => 'employee', ...(\Illuminate\Support\Facades\Schema::hasColumn('admin_users', 'country_id') ? ['country_id' => 0] : []), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(Admin::find($adminId), 'admin');

        $wareId = (int) DB::table('wares')->insertGetId([
            'name' => 'QA-sp-ware', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4,
            'price' => 1, 'expire' => 30, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $package = $this->fillRow('super_package_rewards', ['title' => 'QA-SP-' . uniqid()]);
        // 7 items, lasting 31 days: two numbers that cannot be mistaken for each other or for an id
        $this->fillRow('package_rewards', ['super_package_id' => $package, 'type' => 'ware', 'target' => $wareId, 'quantity' => 7, 'expire' => 31]);

        $html = $this->get('/admin/super-package-rewards?id=' . $package)->assertOk()->getContent();

        // the headings, in order: ... quantity, expire
        $this->assertMatchesRegularExpression('#<th>[^<]*</th>\s*<th>[^<]*</th>\s*<th>[^<]*</th>\s*<th>[^<]*</th>\s*<th>Quantity</th>\s*<th>Expiration</th>#', $html, 'the rewards table was not on the page');
        $this->assertMatchesRegularExpression('#<td[^>]*>\s*7\s*</td>\s*<td[^>]*>\s*31\s*</td>#', $html, 'quantity 7 then expire 31, in the order of the headings');
        $this->assertDoesNotMatchRegularExpression('#<td[^>]*>\s*31\s*</td>\s*<td[^>]*>\s*7\s*</td>#', $html, 'the two values are swapped against their headings');
    }
}
