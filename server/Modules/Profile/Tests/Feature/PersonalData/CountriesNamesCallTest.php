<?php

namespace Modules\Profile\Tests\Feature\PersonalData;

use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Profile\PersonalData\Entities\Country;
use Tests\TestCase;

/** `countries.names`: [id => ['name' => ..., 'flag' => ...]] for the asked ids, the shape idea of regions.names. */
class CountriesNamesCallTest extends TestCase
{
    use DatabaseTransactions;

    public function test_it_answers_name_and_flag_by_id_and_skips_unknown_ids(): void
    {
        $a = Country::create(['name' => 'مصرx', 'e_name' => 'Egyptx', 'flag' => 'images/flags/eg.svg', 'iso' => 'XA', 'status' => 1]);
        $b = Country::create(['name' => 'بلا', 'e_name' => 'NoFlagLand', 'iso' => 'XB', 'status' => 1]);

        $this->assertSame('profile', FeatureCalls::registered()['countries.names']);
        $got = FeatureCalls::call('countries.names', null, [$a->id, $b->id, 99999999]);

        $this->assertSame([$a->id, $b->id], array_keys($got));
        $this->assertSame(['name' => 'Egyptx', 'flag' => 'images/flags/eg.svg'], $got[$a->id]);
        $this->assertSame(['name' => 'NoFlagLand', 'flag' => ''], $got[$b->id]);
    }

    public function test_an_empty_list_is_an_empty_answer_never_all(): void
    {
        Country::create(['name' => 'x', 'e_name' => 'Xland', 'iso' => 'XC', 'status' => 1]);

        $this->assertSame([], FeatureCalls::call('countries.names', null, []));
        $this->assertSame([], FeatureCalls::call('countries.names', null, [0, '']));
    }
}
