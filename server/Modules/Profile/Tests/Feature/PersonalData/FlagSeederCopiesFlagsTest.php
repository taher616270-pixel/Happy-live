<?php

namespace Modules\Profile\Tests\Feature\PersonalData;

use Modules\Profile\PersonalData\Support\FlagLibrary;
use Modules\Profile\Database\Seeders\WorldCountriesSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The flags are part of the countries catalogue (the regions-and-countries feature): countries.flag is `images/flags/<iso2>.svg` and getImagePath() turns it into a URL of the disk the media is
 * served from. The svg files only shipped in public/images/flags, so on a local-disk server /storage/images/flags/eg.svg answered 404.
 */
class FlagSeederCopiesFlagsTest extends TestCase
{
    public function test_the_country_seeder_runs_the_flag_copy(): void
    {
        $this->assertStringContainsString('FlagLibrary::syncToStorage', (string) file_get_contents((new \ReflectionClass(WorldCountriesSeeder::class))->getFileName()));
    }
}
