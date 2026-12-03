<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Owner 11-06: the list of countries with their category filter (`GET countries`, `GET countries/categories`) fed only the home country strip of
 * the closed features that used it. The routes, their controller methods, the list repository and the list parts are gone; picking a country
 * (`countries/change-request`, `me/country`, `auth/all-countries`) stays.
 */
final class CountriesStripEndpointsAreGoneTest extends RegressionTestCase
{
    private function paths(): array
    {
        $out = [];
        foreach (Route::getRoutes() as $route) {
            $out[] = $route->methods()[0] . ' ' . $route->uri();
        }

        return $out;
    }

    public function test_the_two_strip_routes_are_not_registered_and_the_picking_routes_are(): void
    {
        $paths = $this->paths();
        $has = fn (string $verb, string $uri): bool => in_array($verb . " api/" . $uri, $paths, true);
        $this->assertFalse($has("GET", "countries"));
        $this->assertFalse($has("GET", "countries/categories"));
        $this->assertTrue($has("POST", "countries/change-request"));
        $this->assertTrue($has("GET", "auth/all-countries"));
    }

    public function test_no_class_of_the_strip_is_left(): void
    {
        $this->assertFileDoesNotExist(base_path("Modules/Profile/PersonalData/Http/Resources/CountrySupportersResource.php"));
        $this->assertFileDoesNotExist(base_path("Modules/Profile/PersonalData/Support/CountryListParts.php"));
        $this->assertFalse(method_exists(\Modules\Profile\PersonalData\Http\Controllers\CountryController::class, 'allCountries'));
        $this->assertFalse(method_exists(\Modules\Profile\PersonalData\Http\Controllers\CountryController::class, 'countryCategory'));
        $this->assertFalse(method_exists(\Modules\Profile\PersonalData\Repositories\CountryRepository::class, 'orderByHotAndSupporters'));
        $this->assertFalse(method_exists(\Modules\Profile\PersonalData\Services\CountryService::class, 'countryCategory'));
    }
}
