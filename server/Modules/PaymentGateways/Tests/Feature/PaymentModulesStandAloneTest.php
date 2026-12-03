<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\PaymentGateways\Entities\AgentEarningWithdrawalRequest;
use Modules\PaymentGateways\Services\FilterChargeService;
use Tests\TestCase;

/**
 * Clean separation 2026-10-21: the payment gateways, their add-ons and the charge agency name no class of another feature, and the
 * parts of them that used to reach one (the host-agency picker, the request's agency) work with that feature present and answer
 * empty, without a trace and without an error, when it is not.
 */
final class PaymentModulesStandAloneTest extends TestCase
{
    use DatabaseTransactions;

    private const MODULES = [
        'PaymentGateways', 'PaymentGooglePlay', 'PaymentStripe', 'PaymentPayPal', 'PaymentCodapay',
        'PaymentOpay', 'PaymentCashFree', 'PaymentNowPayments',
    ];

    private const REQUIRED = ['Wallet'];

    /** classes of other features the charging agents still name; the list only shrinks (a new name fails the test below) */
    private const NAMED_FOR_NOW = [
        'Modules/PaymentGateways/Config/null_relations.php' => ['Profile'],
        'Modules/PaymentGateways/Entities/AgentEarningWithdrawalRequest.php' => ['Profile'],
        'Modules/PaymentGateways/Entities/ChargeCountry.php' => ['Profile'],
        'Modules/PaymentGateways/Entities/ShippingAgency.php' => ['Profile'],
        'Modules/PaymentGateways/Http/Controllers/Panel/ChargeCountryController.php' => ['Profile'],
        'Modules/PaymentGateways/Providers/ChargingAgentsServiceProvider.php' => ['Profile'],
        'Modules/PaymentCodapay/Services/CodapayService.php' => ['Profile'],
    ];

    private function namedFeatures(): array
    {
        $named = [];
        foreach (self::MODULES as $module) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path("Modules/{$module}"), \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                if (! str_ends_with($path, '.php') || str_contains($path, "/{$module}/Tests/") || str_contains($path, '/Migrations/') || str_contains($path, '/Replays/')) {
                    continue;
                }
                preg_match_all('/Modules\\\\+(\w+)\\\\/', (string) file_get_contents($path), $m);
                foreach (array_unique($m[1]) as $other) {
                    if (! in_array($other, [$module, 'PaymentGateways', ...self::REQUIRED], true)) {
                        $named[substr($path, strlen(base_path()) + 1)][] = $other;
                    }
                }
            }
        }

        return $named;
    }

    public function test_no_payment_module_names_the_agencies_or_the_dollar_wallet(): void
    {
        $found = [];
        foreach ($this->namedFeatures() as $file => $others) {
            foreach (array_intersect($others, ['AgencyApp', 'Wallet']) as $other) {
                $found[] = "{$file} -> {$other}";
            }
        }

        $this->assertSame([], $found, 'the gateways install without the agencies and the dollar wallet');
    }

    public function test_a_shipping_agency_reads_its_form_and_freeze_history_by_key_and_none_without_the_agencies(): void
    {
        $models = new \ReflectionProperty(\App\Support\FeatureModels::class, 'classes');
        $saved = $models->getValue();
        $models->setValue(null, []);
        try {
            $agency = new \Modules\PaymentGateways\Entities\ShippingAgency();
            $this->assertInstanceOf(\App\Support\NullFeatureModel::class, $agency->additionalInfo()->getRelated());
            $this->assertInstanceOf(\App\Support\NullFeatureModel::class, $agency->lastFreezeChange()->getRelated());

            \App\Support\FeatureModels::register('agency_additional_info', User::class);
            $this->assertInstanceOf(User::class, $agency->additionalInfo()->getRelated());
        } finally {
            $models->setValue(null, $saved);
        }
    }

    public function test_the_other_features_the_charging_agents_name_are_the_pinned_ones_and_no_more(): void
    {
        $found = [];
        foreach ($this->namedFeatures() as $file => $others) {
            $others = array_values(array_diff($others, ['AgencyApp', 'Wallet']));
            $extra = array_diff($others, self::NAMED_FOR_NOW[$file] ?? []);
            if ($extra !== []) {
                $found[] = $file . ' -> ' . implode(', ', $extra);
            }
        }

        $this->assertSame([], $found, 'a payment module names a class of a feature it did not name before');
    }

    public function test_the_host_agency_picker_is_empty_without_the_agencies_feature_and_lists_them_with_it(): void
    {
        $name = 'zzcr3-' . uniqid();
        $row = new \stdClass();
        $row->id = 1;
        $row->name = $name;

        $without = (new FilterChargeService(10, 1))->agencies($name);
        $this->assertSame(0, $without->total(), 'with no agencies feature the picker is empty, not an error');

        $calls = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $saved = $calls->getValue();
        FeatureCalls::register('host_agencies.search', 'agencies', fn (?string $key, int $page, int $perPage) => new LengthAwarePaginator([$row], 1, $perPage, $page));
        try {
            $this->assertSame(1, (new FilterChargeService(10, 1))->agencies($name)->total(), 'the agencies feature answers through its feature call');
        } finally {
            $calls->setValue(null, $saved);
        }
    }

    public function test_a_withdrawal_request_reads_its_host_agency_row(): void
    {
        $owner = User::factory()->create(['notification_id' => null]);
        $agencyId = DB::table('agencies')->insertGetId([
            'name' => 'zzcr3-' . uniqid(), 'type' => 1, 'app_owner_id' => $owner->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $request = AgentEarningWithdrawalRequest::create([
            'agency_id' => $agencyId, 'agency_owner_id' => $owner->id, 'status' => 0, 'type' => 2,
            'payment_gateway_id' => 0, 'country_id' => 0, 'coins' => 0, 'usd' => 1,
        ]);

        $agency = AgentEarningWithdrawalRequest::with('agency')->find($request->id)->agency;
        $this->assertNotNull($agency, 'a host agency (type 1) is not hidden by the shipping-agency filter');
        $this->assertSame($agencyId, (int) $agency->id);
        $this->assertSame($owner->id, (int) $agency->app_owner_id);
        $this->assertSame(1, AgentEarningWithdrawalRequest::whereHas('agency', fn ($q) => $q->where('app_owner_id', $owner->id))->count());

        $shippingId = DB::table('agencies')->insertGetId(['name' => 'zzcr3-' . uniqid(), 'type' => 2, 'app_owner_id' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);
        $other = AgentEarningWithdrawalRequest::create([
            'agency_id' => $shippingId, 'agency_owner_id' => $owner->id, 'status' => 0, 'type' => 2,
            'payment_gateway_id' => 0, 'country_id' => 0, 'coins' => 0, 'usd' => 1,
        ]);
        $this->assertNull(AgentEarningWithdrawalRequest::with('agency')->find($other->id)->agency, 'a request never reaches a shipping agency (type 2)');
        $this->assertSame(0, AgentEarningWithdrawalRequest::whereHas('agency')->whereKey($other->id)->count());
    }

    public function test_the_two_routes_with_no_caller_are_gone_and_the_agent_routes_stay(): void
    {
        $uris = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => $r->uri())->all();

        $this->assertNotContains('api/agencies/shipping-agencies', $uris);
        $this->assertNotContains('api/agencies/hosts-agency-dollars-history', $uris);
        foreach (['api/agencies/search-agent', 'api/agencies/charge-agent-history', 'api/charge-country'] as $uri) {
            $this->assertContains($uri, $uris, "{$uri} is still routed");
        }
    }

    public function test_the_coin_package_api_serves_only_what_is_routed(): void
    {
        $class = \Modules\PaymentGateways\Http\Controllers\Api\CoinController::class;
        $own = array_filter((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC), fn ($m) => $m->class === $class);
        $methods = array_map(fn ($m) => $m->name, $own);
        $routed = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => str_contains($r->getActionName(), 'PaymentGateways\\Http\\Controllers\\Api\\CoinController@'))
            ->map(fn ($r) => explode('@', $r->getActionName())[1])->all();

        foreach (array_diff($methods, ['__construct']) as $method) {
            $this->assertContains($method, $routed, "CoinController::{$method} has no route");
        }
    }
}
