<?php

namespace Modules\Profile\Tests\Feature\PersonalData;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Profile\Database\Seeders\WorldCountriesSeeder;
use Tests\TestCase;

/**
 * Every country of a server answered `flag: ""` (245 of 245): the seeder looked for the svg under public/images/flags, which exists only after
 * the install publishes the feature's assets, so a server seeded before (or without) publishing kept blank flags for ever. The flag is
 * `images/flags/<iso2>.svg` from the bundled library, whether or not it is published yet.
 */
class SeederFillsFlagsWithoutPublishedAssetsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_blank_flag_is_filled_from_the_bundled_library_with_nothing_published(): void
    {
        $emptyPublic = sys_get_temp_dir() . '/menna_no_public_' . uniqid();
        mkdir($emptyPublic);
        $this->app->usePublicPath($emptyPublic);
        try {
            DB::table('countries')->where('iso', 'EG')->update(['flag' => '']);
            if (! DB::table('countries')->where('iso', 'EG')->exists()) {
                DB::table('countries')->insert(['name' => 'Egypt', 'e_name' => 'Egypt', 'iso' => 'EG', 'flag' => '', 'status' => 1]);
            }

            (new WorldCountriesSeeder())->run();

            $this->assertSame('images/flags/eg.svg', DB::table('countries')->where('iso', 'EG')->value('flag'));
        } finally {
            @rmdir($emptyPublic);
        }
    }
}
