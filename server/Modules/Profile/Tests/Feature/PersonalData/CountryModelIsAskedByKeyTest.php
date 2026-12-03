<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\PersonalData;

use App\Support\FeatureModels;
use Modules\Profile\PersonalData\Entities\Country;
use Tests\TestCase;

/** The profile gives the country model by the key "country" (the payment gateways ask for it by key, never by the profile class). */
final class CountryModelIsAskedByKeyTest extends TestCase
{
    public function test_the_country_key_answers_the_profile_country_model(): void
    {
        $this->assertTrue(FeatureModels::has('country'));
        $this->assertSame(Country::class, FeatureModels::of('country'));
        $this->assertInstanceOf(Country::class, new (FeatureModels::of('country'))());
    }
}
