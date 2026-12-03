<?php

declare(strict_types=1);

namespace Modules\Live\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Live\Admin\Controllers\Concerns\LiveStreamsPortalTrait;
use Modules\Profile\PersonalData\Entities\Country;
use Tests\TestCase;

/**
 * The country filter of the streams list shows each country in the language of the reader, from the country catalog, never from the raw
 * e_name / name columns.
 */
final class LiveCountryFilterNamesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_filter_names_a_country_in_the_readers_language(): void
    {
        $id = (int) DB::table('countries')->insertGetId([
            'name' => 'QA-ARABIC-COLUMN',
            'e_name' => 'QA-ENGLISH-COLUMN',
            'translations' => json_encode(['ar' => 'اسم-بالعربي', 'en' => 'QA-NAME-EN', 'fr' => 'QA-NOM-FR']),
            'status' => '1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $list = new class {
            use LiveStreamsPortalTrait {
                countryChoices as public;
            }

            protected function streamsUrl(): string
            {
                return '/x';
            }

            protected function userUrl(int $id): ?string
            {
                return null;
            }
        };

        foreach (['fr' => 'QA-NOM-FR', 'en' => 'QA-NAME-EN', 'ar' => 'اسم-بالعربي'] as $locale => $expected) {
            app()->setLocale($locale);
            $this->assertSame($expected, $list->countryChoices()[$id], $locale);
        }
    }
}
