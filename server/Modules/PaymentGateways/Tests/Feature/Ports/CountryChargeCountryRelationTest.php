<?php

namespace Modules\PaymentGateways\Tests\Feature\Ports;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Entities\ChargeCountry;
use Tests\TestCase;

/**
 * W6 K2 / agencies side: `Country::chargeCountry` is no longer a method of the base model; the agencies feature registers it
 * (AgencyAppServiceProvider::registerUserRelations, the real provider, no flush) as a hasMany over charge_countries.country_id.
 * Its consumer is ChargeCountryController's country pickers (whereDoesntHave): only countries WITHOUT a charge-country row are offered.
 */
class CountryChargeCountryRelationTest extends TestCase
{
    use DatabaseTransactions;

    /** the country model, asked by its key like the feature asks it (never by the profile's class) */
    private function model(): string
    {
        if (! \App\Support\FeatureModels::has('country')) {
            $this->markTestSkipped('needs the profile (it gives the country model)');
        }

        return \App\Support\FeatureModels::of('country');
    }

    private function country(int $status = 1): int
    {
        return DB::table('countries')->insertGetId([
            'name' => 'W6-C-' . uniqid(), 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function charge(int $countryId): int
    {
        return DB::table('charge_countries')->insertGetId(['country_id' => $countryId, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_base_model_no_longer_defines_the_relation_but_the_feature_does(): void
    {
        $this->assertFalse(method_exists($this->model(), 'chargeCountry'), 'the base model does not name the agencies entity');
        $this->assertTrue((new ($this->model())())->isRelation('chargeCountry'), 'the feature registers it');
    }

    public function test_the_relation_is_a_has_many_over_country_id(): void
    {
        $with = $this->country();
        $a = $this->charge($with);

        $relation = $this->model()::find($with)->chargeCountry();

        $this->assertInstanceOf(\Illuminate\Database\Eloquent\Relations\HasMany::class, $relation);
        $this->assertSame('charge_countries.country_id', $relation->getQualifiedForeignKeyName());
        $this->assertSame([$a], $this->model()::find($with)->chargeCountry->pluck('id')->all());
        $this->assertInstanceOf(ChargeCountry::class, $this->model()::find($with)->chargeCountry->first());
    }

    public function test_the_create_picker_offers_only_countries_without_a_charge_country(): void
    {
        $taken = $this->country();
        $free = $this->country();
        $off = $this->country(0);
        $this->charge($taken);

        $ids = $this->model()::query()->where('status', 1)->WhereDoesntHave('chargeCountry')->pluck('id')->all();

        $this->assertContains($free, $ids);
        $this->assertNotContains($taken, $ids, 'a country that already has a charge-country is not offered again');
        $this->assertNotContains($off, $ids, 'a closed country is not offered');
    }

    public function test_the_edit_picker_also_keeps_the_current_country(): void
    {
        $taken = $this->country();
        $other = $this->country();
        $free = $this->country();
        $this->charge($taken);
        $this->charge($other);

        $ids = $this->model()::query()
            ->where(function ($q) use ($taken) {
                $q->whereDoesntHave('chargeCountry')->orWhere('id', $taken);
            })
            ->pluck('id')->all();

        $this->assertContains($taken, $ids, 'the country being edited stays selectable');
        $this->assertContains($free, $ids);
        $this->assertNotContains($other, $ids, 'another charge-country is still excluded');
    }
}
