<?php

namespace Modules\AgencyApp\Tests\Feature\Security;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\Concerns\ProbesPortalMoney;
use Tests\TestCase;

/** Owner 2026-11-05: the country and the region see no money of the app - the host form of a portal (Karam, 11-12): no coin field and a posted coin_balance is dropped, on a create as on an edit. The platform admin keeps it. */
class HostFormOfAPortalTakesNoCoinsTest extends TestCase
{
    use DatabaseTransactions;
    use ProbesPortalMoney;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPortalMoneyProbe();
    }

    /**
     * RED on 4a5fe4d0c6: the host form of a portal declared `coin_balance` on a create and did not ignore it there, so a create minted coins with
     * no ledger line (Karam). Measured on the form the screen builds, because a real create on this test database stops earlier, in the uid rule
     * that reads the store's `wares` table (reported apart).
     */
    public function test_the_host_form_of_a_portal_takes_no_coins(): void
    {
        $this->actingAs($this->account('country', wildcard: true), 'admin');
        $request = \Illuminate\Http\Request::create('/country/ag/users', 'POST', ['coin_balance' => 5000]);
        $request->setRouteResolver(fn () => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);

        $controller = app(\Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyUserController::class);
        $form = (new \ReflectionMethod($controller, 'form'))->invoke($controller);

        $columns = $form->builder()->fields()->map(fn ($field) => $field->column())->all();
        $ignored = (new \ReflectionProperty($form, 'ignored'))->getValue($form);
        $this->assertNotContains('coin_balance', $columns, 'the create form draws a coin field');
        $this->assertContains('coin_balance', $ignored, 'a posted coin_balance is written on a create');
        $this->assertContains('name', $columns, 'the control: the form is the host form');
    }
}
