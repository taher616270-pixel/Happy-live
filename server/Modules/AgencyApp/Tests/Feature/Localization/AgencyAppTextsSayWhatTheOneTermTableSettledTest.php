<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Localization;

use PHPUnit\Framework\TestCase;

/**
 * One key, one value (the one-term table of 2026-11-04): a text the app shows under the same key from more than one file must say the same
 * thing in every one of them, and the file that is read last wins. Five keys of the agencies' file said something else than the rest of the
 * product ("إضافة مسؤول" where the live and the rooms say "تعيين مشرف", "من فضلك أدخل كل البيانات!!" where the product says "يرجى"...); they say
 * what the table settled. The file is read the way the importer reads it: the JSON of Resources/i18n/app/ar.json.
 */
final class AgencyAppTextsSayWhatTheOneTermTableSettledTest extends TestCase
{
    /** @return array<string,array{0:string,1:string}> a name => [the key, the text the table settled] */
    public static function settled(): array
    {
        return [
            'add admin' => ['Add Admin', 'تعيين مشرف'],
            'bio' => ['Bio', 'النبذة'],
            'moment' => ['Moment', 'لحظة'],
            'the empty hour of the ranking' => ['No leading users this hour so far!', 'لا يوجد متصدرون لهذه الساعة حتى الآن!'],
            'a form with missing data' => ['Please enter all data!!', 'يرجى إدخال جميع البيانات'],
        ];
    }

    /** @dataProvider settled */
    public function test_the_key_says_the_text_the_table_settled(string $key, string $text): void
    {
        $texts = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/Resources/i18n/app/ar.json'), true, 8, JSON_THROW_ON_ERROR);

        $this->assertSame($text, $texts[$key] ?? null);
    }
}
