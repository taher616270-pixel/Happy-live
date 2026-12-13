<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Ports;

use Modules\AgencyApp\Support\AgencyBdAnswers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Entities\Agency;
use App\Support\FeatureCalls;
use Tests\TestCase;

/**
 * PORT BdDirectory: the agencies feature asks about a BD through it, and an install without the bd add-on answers with the defaults at the call site:
 * nothing found, nothing assigned, no BD tab. The real answer (the add-on) is pinned by DefaultBdInvariantTest,
 * AgencyInACountryWithNoBdTakesTheGlobalDefaultTest and BdReportShowsTheBdNetSalaryTest.
 */
final class BdDirectoryPortTest extends TestCase
{
    use DatabaseTransactions;

    public function test_with_the_bd_add_on_the_real_directory_is_bound(): void
    {
        $this->assertTrue(FeatureCalls::has('bd.find'));
    }

    public function test_the_null_directory_has_no_bd_and_no_report(): void
    {
        FeatureCalls::flush();   // no BD add-on answers
        $null = new AgencyBdAnswers();

        $this->assertNull($null->find(1));
        $this->assertFalse($null->exists(1));
        $this->assertSame([], $null->labels(1));
        $this->assertSame(0, $null->pickerPage('x', [1], 1, 10)->total());
        $this->assertNull($null->reportTotal());
        $this->assertNull($null->reportGrid());
    }

    public function test_without_the_add_on_an_agency_with_a_country_and_no_bd_is_saved_as_it_is(): void
    {
        $country = DB::table('countries')->insertGetId(['name' => 'QA-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        FeatureCalls::flush();

        $agency = Agency::create(['name' => 'QA agency ' . uniqid(), 'type' => 1, 'status' => 1, 'country_id' => $country]);

        $this->assertEmpty(DB::table('agencies')->where('id', $agency->id)->value('bd_id'), 'nobody assigned a BD, and nothing threw');
    }
}
