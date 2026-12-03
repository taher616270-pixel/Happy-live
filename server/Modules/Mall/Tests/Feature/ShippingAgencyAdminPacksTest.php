<?php

namespace Modules\Mall\Tests\Feature;

use Modules\PaymentGateways\Repositories\ShippingAgencyRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** The shipping agency page loads its admins' users with the store's packs, asked through the user-info place the store registers. */
final class ShippingAgencyAdminPacksTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_store_adds_the_packs_of_the_admins_users_to_the_agency_query(): void
    {
        $with = (function () {
            return $this->adminUserRelations();
        })->call(app(ShippingAgencyRepository::class));

        $this->assertContains('admins.user.packs', $with);
    }

    public function test_without_the_store_the_query_loads_nothing_of_it(): void
    {
        \App\Support\UserInfoSections::flush();

        $with = (function () {
            return $this->adminUserRelations();
        })->call(app(ShippingAgencyRepository::class));

        $this->assertSame([], $with);
    }
}
