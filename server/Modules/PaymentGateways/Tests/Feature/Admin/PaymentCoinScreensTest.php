<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The two recharge-gateway screens of the platform (/admin/payment-coins, the users' recharge centre, and
 * /admin/shipping-agency-payment-coins, the charging agents') run ONE copy (PaymentCoinPackageScreen): each owns the rows of its own
 * package_type on every path (list, open, edit, create), the users' page lists only the enabled gateways by default and the agents'
 * page lists all of them, and a closed gateway is not opened while its secrets are unsaved. Pinned on both, as they were when they were
 * two files.
 */
class PaymentCoinScreensTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Modules\PaymentGateways\Tests\Support\RequiresFeatures;

    private const SCREENS = ['user' => '/admin/payment-coins', 'shipping_agency' => '/admin/shipping-agency-payment-coins'];

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-pc-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA PC', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::find($id);
    }

    private function coin(string $title, string $package, int $status = 1, ?string $type = null): int
    {
        // a gateway of this type is a row the installed add-on already made (type + package_type is unique): it is taken as the test needs it
        if ($type !== null && ($existing = DB::table('payment_coins')->where('type', $type)->where('package_type', $package)->value('id')) !== null) {
            DB::table('payment_coins')->where('id', $existing)->update(['title' => $title, 'status' => $status, 'updated_at' => now()]);

            return (int) $existing;
        }

        return (int) DB::table('payment_coins')->insertGetId([
            'title' => $title, 'package_type' => $package, 'status' => $status, 'type' => $type, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function fetch(string $url)
    {
        return $this->actingAs($this->admin(), 'admin')->get($url);
    }

    private function gateways(): array
    {
        return [
            'user_on' => $this->coin('QA-PC-USER-ON', 'user'),
            'user_off' => $this->coin('QA-PC-USER-OFF', 'user', 0),
            'ship_on' => $this->coin('QA-PC-SHIP-ON', 'shipping_agency'),
            'ship_off' => $this->coin('QA-PC-SHIP-OFF', 'shipping_agency', 0),
        ];
    }

    public function test_each_screen_lists_only_its_own_package_type(): void
    {
        $this->gateways();

        $users = (string) $this->fetch(self::SCREENS['user'] . '?_scope_=all')->assertOk()->getContent();
        $this->assertTrue(str_contains($users, 'QA-PC-USER-ON') && str_contains($users, 'QA-PC-USER-OFF'));
        $this->assertFalse(str_contains($users, 'QA-PC-SHIP-'), 'the users\' screen lists no agent gateway');

        $agents = (string) $this->fetch(self::SCREENS['shipping_agency'])->assertOk()->getContent();
        $this->assertTrue(str_contains($agents, 'QA-PC-SHIP-ON') && str_contains($agents, 'QA-PC-SHIP-OFF'));
        $this->assertFalse(str_contains($agents, 'QA-PC-USER-'), 'the agents\' screen lists no user gateway');
    }

    public function test_both_screens_list_every_gateway_by_default_a_closed_one_included(): void
    {
        $this->gateways();

        $users = (string) $this->fetch(self::SCREENS['user'])->assertOk()->getContent();
        $this->assertTrue(str_contains($users, 'QA-PC-USER-ON'));
        $this->assertTrue(str_contains($users, 'QA-PC-USER-OFF'), 'a closed gateway stays in the list (owner 2026-11-08): it is opened again from here');
        $narrowed = (string) $this->fetch(self::SCREENS['user'] . '?_scope_=active')->assertOk()->getContent();
        $this->assertFalse(str_contains($narrowed, 'QA-PC-USER-OFF'), 'the "active" scope still narrows the list');

        $agents = (string) $this->fetch(self::SCREENS['shipping_agency'])->assertOk()->getContent();
        $this->assertTrue(str_contains($agents, 'QA-PC-SHIP-OFF'), 'the agents\' page has no default scope');
    }

    public function test_a_row_of_the_other_package_type_is_not_found_on_every_per_id_path(): void
    {
        $ids = $this->gateways();
        $admin = $this->admin();

        foreach (['user' => 'ship_on', 'shipping_agency' => 'user_on'] as $package => $other) {
            $base = self::SCREENS[$package];
            $this->actingAs($admin, 'admin')->get("{$base}/{$ids[$other]}")->assertNotFound();
            $this->actingAs($admin, 'admin')->get("{$base}/{$ids[$other]}/edit")->assertNotFound();
            $this->actingAs($admin, 'admin')->put("{$base}/{$ids[$other]}", ['title' => 'QA-PC-RENAMED'])->assertNotFound();
        }
        $this->assertSame(0, DB::table('payment_coins')->where('title', 'QA-PC-RENAMED')->count());

        foreach (['user' => 'user_on', 'shipping_agency' => 'ship_on'] as $package => $own) {
            $this->actingAs($admin, 'admin')->get(self::SCREENS[$package] . "/{$ids[$own]}/edit")->assertOk();
        }
    }

    public function test_a_row_created_on_a_screen_belongs_to_that_screen_whatever_the_request_says(): void
    {
        $admin = $this->admin();

        foreach (['user' => 'shipping_agency', 'shipping_agency' => 'user'] as $package => $posted) {
            $title = 'QA-PC-NEW-' . $package;
            $this->actingAs($admin, 'admin')->post(self::SCREENS[$package], ['title' => $title, 'package_type' => $posted, 'status' => 'off']);

            $this->assertSame($package, DB::table('payment_coins')->where('title', $title)->value('package_type'), "created on the {$package} screen with {$posted} in the request");
        }
    }

    public function test_a_closed_gateway_is_not_opened_while_its_secrets_are_unsaved(): void
    {
        $this->requireFeatures('PaymentOpay');
        $admin = $this->admin();
        foreach (['user', 'shipping_agency'] as $package) {
            $id = $this->coin('QA-PC-NOSECRET-' . $package, $package, 0, 'opay');
            DB::table('settings')->where('key', 'opay_secret_key')->delete();

            $response = $this->actingAs($admin, 'admin')->putJson(self::SCREENS[$package] . '/' . $id, ['title' => 'QA-PC-NOSECRET-' . $package, 'status' => 'on']);

            $this->assertSame(422, $response->getStatusCode(), $package);
            $this->assertSame(0, (int) DB::table('payment_coins')->where('id', $id)->value('status'), "{$package}: still closed");
        }
    }
}
