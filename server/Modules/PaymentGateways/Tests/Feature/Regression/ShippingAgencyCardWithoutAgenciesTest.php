<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use App\Models\User;
use App\Support\FeatureCalls;
use Laravel\Sanctum\Sanctum;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * The owner of a SHIPPING agency opens get-info on a server without the agencies feature: the card is the row's own few fields, not a
 * 500 (`$result->resolve()` on null; review 2026-11-03, P2 for the separation).
 */
class ShippingAgencyCardWithoutAgenciesTest extends AgencyRegressionTestCase
{
    public function test_get_info_of_a_shipping_agency_owner_works_without_the_agencies_feature(): void
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class, \App\Http\Middleware\GeneralBanMiddleware::class]);
        $owner = $this->makeUser();
        $agency = $this->insertAgency(['type' => 2, 'status' => 1, 'is_frozen' => 0, 'app_owner_id' => $owner->id, 'name' => 'mine-ag']);
        Sanctum::actingAs(User::find($owner->id));

        $saved = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $saved->setAccessible(true);
        $all = $saved->getValue();
        try {
            $calls = $all;
            unset($calls['host_agencies.card']);
            $saved->setValue(null, $calls);
            $this->assertFalse(FeatureCalls::has('host_agencies.card'));

            $own = $this->getJson('/api/agencies/get-info');
            $own->assertOk();
            $this->assertSame($agency, (int) $own->json('data.id'));
            $this->assertSame('mine-ag', $own->json('data.name'));
            $this->assertFalse($own->json('data.is_frozen'));

            $this->getJson('/api/agencies/get-info/' . $agency)->assertOk();
        } finally {
            $saved->setValue(null, $all);
        }
    }

    public function test_the_card_of_another_agency_does_not_publish_its_phone_without_the_agencies_feature(): void
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class, \App\Http\Middleware\GeneralBanMiddleware::class]);
        $owner = $this->makeUser();
        $agency = $this->insertAgency(['type' => 2, 'status' => 1, 'is_frozen' => 0, 'app_owner_id' => $owner->id, 'name' => 'victim-ag', 'phone' => '201234567890', 'phone_code' => '20']);
        Sanctum::actingAs(User::find($this->makeUser()->id));

        $saved = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $saved->setAccessible(true);
        $all = $saved->getValue();
        try {
            $calls = $all;
            unset($calls['host_agencies.card']);
            $saved->setValue(null, $calls);

            $res = $this->getJson('/api/agencies/get-info/' . $agency);
            $res->assertOk();
            $this->assertSame('victim-ag', $res->json('data.name'));
            $this->assertStringNotContainsString('201234567890', json_encode($res->json()));
            $this->assertArrayNotHasKey('phone', (array) $res->json('data'));
            $this->assertArrayNotHasKey('phone_code', (array) $res->json('data'));
        } finally {
            $saved->setValue(null, $all);
        }
    }
}
