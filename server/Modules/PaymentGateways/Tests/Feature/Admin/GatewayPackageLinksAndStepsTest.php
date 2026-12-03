<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Modules\PaymentGateways\Services\GatewayRegistry;
use Modules\PaymentGateways\Support\GatewayActivation;
use Modules\PaymentGateways\Support\GatewaySecrets;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The recharge centre's way from "a gateway that is closed" to "a gateway that is open", for an admin who sees it for the first time (owner 2026-11-21):
 * the "Coin packages" button and every link of "Complete the data" open a page (they answered 404: the packages screen is coins/{paymentGatwayId} and the
 * links were built with a query), and what is missing is a numbered list in the order it can be done (keys, settings, packages), each step with its own
 * place. Every gateway that is installed is walked through the same way. Values are throwaway fixtures.
 */
class GatewayPackageLinksAndStepsTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app('translator')->setLoaded([]);
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-steps-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA STEPS', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->admin = Admin::find($id);
        DB::table('settings')->whereIn('key', [...GatewaySecrets::KEYS, 'google_pay_package_name'])->delete();
        Cache::flush();
    }

    private function gateway(string $type, int $status = 0): PaymentCoin
    {
        return PaymentCoin::updateOrCreate(['type' => $type, 'package_type' => 'user'], ['title' => $type, 'status' => $status]);
    }

    private function open(string $url)
    {
        return $this->actingAs($this->admin, 'admin')->get($url);
    }

    /** the page path of a link the panel drew (what the browser would request) */
    private static function path(string $url): string
    {
        return (string) parse_url($url, PHP_URL_PATH) . (parse_url($url, PHP_URL_QUERY) ? '?' . parse_url($url, PHP_URL_QUERY) : '');
    }

    /** @return list<string> the hrefs of the page that point at this gateway's package screens */
    private static function packageLinks(string $html, int $gatewayId): array
    {
        preg_match_all('#href="([^"]*/coins[^"]*)"#', $html, $m);

        return array_values(array_filter(array_unique($m[1]), fn (string $h) => str_contains($h, '/coins/' . $gatewayId) || str_contains($h, 'paymentGatwayId=' . $gatewayId)));
    }

    public function test_the_coin_packages_button_opens_the_packages_of_that_gateway(): void
    {
        $gateway = $this->gateway('google_pay');
        $other = $this->gateway('opay');
        $mine = Coin::create(['usd' => 3, 'coin' => 3333, 'status' => 1, 'payment_gateway_id' => $gateway->id]);
        $theirs = Coin::create(['usd' => 4, 'coin' => 4444, 'status' => 1, 'payment_gateway_id' => $other->id]);

        $list = (string) $this->open('/admin/payment-coins')->assertOk()->getContent();
        $links = self::packageLinks($list, $gateway->id);

        $this->assertNotSame([], $links, 'the list draws the packages button');
        $this->assertStringNotContainsString('paymentGatwayId=', $list, 'no link carries the gateway as a query: the route has it in the path');
        foreach ($links as $href) {
            $page = (string) $this->open(self::path($href))->assertOk()->getContent();
            $this->assertStringContainsString('3333', $page);
            $this->assertStringNotContainsString('4444', $page, 'the packages of another gateway are not listed');
        }

        // the add-package form of the same gateway, and the switch of one of its packages
        $this->open('/admin/coins/' . $gateway->id . '/create')->assertOk();
        $page = (string) $this->open('/admin/coins/' . $gateway->id)->assertOk()->getContent();
        $this->assertStringContainsString('/admin/coins/' . $gateway->id . '/' . $mine->id, $page, 'the package switch posts to the route that exists');
        $answer = $this->actingAs($this->admin, 'admin')->putJson('/admin/coins/' . $gateway->id . '/' . $mine->id, ['status' => 0]);
        $this->assertContains($answer->getStatusCode(), [200, 302], 'the route exists (a 404 here was the bug)');
        $this->assertSame(0, (int) $mine->fresh()->status);
        $this->assertSame(1, (int) $theirs->fresh()->status);
    }

    public function test_a_package_is_added_from_the_new_package_form_of_its_gateway(): void
    {
        $gateway = $this->gateway('google_pay');

        $this->actingAs($this->admin, 'admin')->post('/admin/coins/' . $gateway->id, ['usd' => '5', 'coin' => '5000', 'status' => 'on'])->assertRedirect();

        $this->assertSame(1, Coin::query()->where('payment_gateway_id', $gateway->id)->where('coin', 5000)->count(), 'the package hangs from the gateway of the path');
    }

    /** @return array<string, array{0: string}> */
    public static function types(): array
    {
        return array_combine($t = ['strip', 'paypal', 'cash_free', 'opay', 'codapay', 'nowpayments', 'google_pay'], array_map(fn ($x) => [$x], $t));
    }

    /**
     * A gateway with nothing set lists what it lacks in order; the first step is where "Complete the data" goes; as each is done the list shrinks to what is
     * next; every place a step points at opens (200); the last step done, the gateway is ready.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('types')]
    public function test_each_gateway_is_walked_through_its_missing_steps_in_order_and_every_step_opens(string $type): void
    {
        if (app(GatewayRegistry::class)->find($type) === null) {
            $this->markTestSkipped("the {$type} add-on is not installed");
        }
        $gateway = $this->gateway($type);
        $missing = GatewayActivation::missing($gateway);

        $steps = GatewayActivation::steps($gateway);
        $keys = array_column($steps, 'key');
        $expected = array_values(array_filter([
            $missing['secrets'] !== [] ? 'secrets' : null,
            $missing['settings'] !== [] ? 'settings' : null,
            $missing['packages'] ? 'packages' : null,
        ]));
        $this->assertSame($expected, $keys, 'the steps are the keys, then the settings, then the packages, only what is missing');
        $this->assertContains('packages', $keys, 'a gateway with no package always lacks one');
        $this->assertSame($steps[0]['url'], GatewayActivation::completeUrl($gateway), '"Complete the data" goes to the first open step');

        $listCell = (string) $this->open('/admin/payment-coins')->assertOk()->getContent();
        foreach ($steps as $step) {
            $this->assertStringContainsString(self::path($step['url']), $listCell, "the list links the {$step['key']} step");
            $this->open(self::path($step['url']))->assertOk();
        }

        // the keys and the settings done: the packages are what is left, and the new package form is where
        foreach ([...$missing['secrets'], ...$missing['settings']] as $key) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => 'FIXTURE-' . $key, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::flush();
        $steps = GatewayActivation::steps($gateway->fresh());
        $this->assertSame(['packages'], array_column($steps, 'key'));
        $this->assertSame(GatewayActivation::addPackageUrl($gateway), $steps[0]['url']);
        $this->assertSame(GatewayActivation::addPackageUrl($gateway), GatewayActivation::completeUrl($gateway->fresh()), '"Complete the data" goes to the new package form');
        $this->open(self::path($steps[0]['url']))->assertOk();

        // a package that is switched off: the list of the packages is where it is switched on
        $package = Coin::create(['usd' => 1, 'coin' => 1000, 'status' => 0, 'payment_gateway_id' => $gateway->id]);
        $steps = GatewayActivation::steps($gateway->fresh());
        $this->assertSame(['packages'], array_column($steps, 'key'));
        $this->assertSame(GatewayActivation::packagesUrl($gateway), $steps[0]['url']);
        $this->assertSame(GatewayActivation::packagesUrl($gateway), GatewayActivation::completeUrl($gateway->fresh()), '"Complete the data" goes to the list where the packages are switched on');
        $this->open(self::path($steps[0]['url']))->assertOk();

        // the package open: nothing is missing
        $package->update(['status' => 1]);
        $this->assertSame([], GatewayActivation::steps($gateway->fresh()));
        $this->assertStringContainsString(__('paymentgateways::admin.ready'), (string) $this->open('/admin/payment-coins')->getContent());
    }

    public function test_the_edit_form_of_each_gateway_opens(): void
    {
        foreach (array_keys(self::types()) as $type) {
            if (app(GatewayRegistry::class)->find($type) === null) {
                continue;
            }
            $gateway = $this->gateway($type);
            $this->open('/admin/payment-coins/' . $gateway->id . '/edit')->assertOk();
        }
    }
}
