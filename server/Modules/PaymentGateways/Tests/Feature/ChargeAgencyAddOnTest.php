<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use Modules\PaymentGateways\Contracts\ChargeAgencyGrants;
use Modules\PaymentGateways\Support\NullChargeAgencyGrants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\PaymentGateways\Services\EloquentChargeAgencyGrants;
use Tests\TestCase;

/** The agents who pay hosts: their screens, routes and grants belong to the charge agency add-on, and the base asks it through ports. */
final class ChargeAgencyAddOnTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_grants_port_is_the_add_on_one_and_a_grant_is_idempotent(): void
    {
        $this->assertInstanceOf(EloquentChargeAgencyGrants::class, app(ChargeAgencyGrants::class));
        $port = app(ChargeAgencyGrants::class);
        $id = 987650001;

        $this->assertFalse($port->isGranted($id));
        $port->grant($id);
        $port->grant($id);
        $this->assertTrue($port->isGranted($id));
        $this->assertSame(1, DB::table('charge_agencies')->where('agency_id', $id)->count(), 'a second grant adds no row');
        $this->assertContains($id, $port->grantedIds());

        $port->revoke($id);
        $port->revoke($id);
        $this->assertFalse($port->isGranted($id));
        $this->assertNotContains($id, $port->grantedIds());
    }

    public function test_without_the_add_on_nobody_is_a_charge_agent_and_a_grant_is_refused(): void
    {
        $null = new NullChargeAgencyGrants();

        $this->assertFalse($null->isGranted(1));
        $this->assertSame([], $null->grantedIds());
        $null->revoke(1);
        $this->expectException(\LogicException::class);
        $null->grant(1);
    }

    public function test_the_agent_screens_and_routes_are_the_add_on_and_behind_its_switch(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes());

        foreach (['agent-earning-withdrawal-requests', 'charge-country', 'agency-country', 'agent-requests-history'] as $screen) {
            $route = $routes->first(fn ($r) => $r->uri() === "admin/{$screen}");
            $this->assertNotNull($route, "admin/{$screen} is routed");
            $this->assertStringStartsWith('Modules\\PaymentGateways\\Http\\Controllers\\Panel\\', $route->getActionName());
            $this->assertContains('charging-agents', $route->gatherMiddleware());
        }

        $api = [
            ['api/agencies/search-agent', 'POST'],
            ['api/agencies/charge-agent-history', 'GET'], ['api/charge-country', 'GET'],
        ];
        foreach ($api as [$uri, $verb]) {
            $route = $routes->first(fn ($r) => $r->uri() === $uri && in_array($verb, $r->methods(), true));
            $this->assertNotNull($route, "{$verb} {$uri} is routed");
            $this->assertStringContainsString('Modules\\PaymentGateways\\Http\\Controllers\\Api\\ChargeAgentLookupsController', $route->getActionName());
            $this->assertContains('appFeatureEnable:payment_gateways', $route->gatherMiddleware(), "{$uri} is behind the add-on switch");
        }
    }

    public function test_the_base_holds_no_charge_agency_table_or_entity_any_more(): void
    {
        $files = [
            'Modules/PaymentGateways/Entities/ShippingAgency.php', 'Modules/AgencyApp/Exports/ChargeAgencyExporter.php', 'Modules/PaymentGateways/Helpers/ShippingAgencyHelper.php',
            'Modules/Games/Services/GamesVisibility.php', 'Modules/PaymentGateways/Repositories/ShippingAgencyRepository.php',
            'Modules/AgencyApp/Entities/Agency.php', 'Modules/AgencyApp/Providers/AgencyAppServiceProvider.php',
        ];
        foreach ($files as $file) {
            $src = (string) file_get_contents(base_path($file));
            $this->assertStringNotContainsString('Entities\\ChargeAgency', $src, $file);
            $this->assertStringNotContainsString('Entities\\ChargeCountry', $src, $file);
            // the key of the official-message target list is a label, not the table: only a query on the table counts
            $this->assertDoesNotMatchRegularExpression("/(?:table|from|join)\('charge_agencies'/", $src, $file);
        }
        $this->assertFileDoesNotExist(base_path('Modules/SalaryTransaction/Entities/ChargeAgency.php'));
        $this->assertFileDoesNotExist(base_path('Modules/SalaryTransaction/Entities/ChargeCountry.php'));
        $this->assertFileDoesNotExist(base_path('Modules/SalaryTransaction/Entities/AgentEarningWithdrawalRequest.php'));
    }
}
