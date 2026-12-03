<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Unit\I18n;

use PHPUnit\Framework\TestCase;

/**
 * Misspellings the Arabic texts of the voice rooms and their add-ons had and must not get back: a hamza dropped (الاجراءات, اغلاق, الاب),
 * a feminine ending written with "ه" instead of "ة" (الهديه, الخلفيه), "فى" for "في", and the like. The list is the base guard's
 * (tests/Unit/ArabicBaseTextsSpellingTest.php) plus the words found in these modules. A word is matched whole: a pronoun ending
 * ("ه" = him/it) is correct and is not in the list.
 */
final class RoomModulesArabicSpellingTest extends TestCase
{
    private const MODULES = [
        'VoiceRooms', 'Emoji', 'RoomBoom', 'RoomPk', 'RoomTarget', 'RoomBackgrounds', 'Music', 'Charizma', 'RoomCinema', 'RoomData', 'RoomMedals',
        'RoomMode8', 'RoomMode12', 'RoomMode22', 'RoomModeCp', 'RoomModeDate', 'RoomModeParty', 'RoomModeStar20', 'RoomModeStar30', 'RoomModeStar40', 'SpecialMessage',
    ];

    private const WRONG = [
        // the base guard's
        'خطئ' => 'خطأ', 'الرساله' => 'الرسالة', 'المحذوفه' => 'المحذوفة', 'بالنسبه' => 'بالنسبة', 'المئويه' => 'المئوية', 'الشبكه' => 'الشبكة',
        'لمده' => 'لمدة', 'ساعه' => 'ساعة', 'الصفحه' => 'الصفحة', 'القائمه' => 'القائمة', 'الاحداث' => 'الأحداث', 'احصائيات' => 'إحصائيات',
        'اعدادات' => 'إعدادات', 'الاذونات' => 'الأذونات', 'والاذونات' => 'والأذونات', 'الاكواد' => 'الأكواد', 'اخري' => 'أخرى', 'اخر' => 'آخر',
        // found in the rooms' files
        'الاجراءات' => 'الإجراءات', 'اغلاق' => 'إغلاق', 'الارسال' => 'الإرسال', 'بارسال' => 'بإرسال', 'ارسال' => 'إرسال', 'الاب' => 'الأب',
        'الاعضاء' => 'الأعضاء', 'ايقاف' => 'إيقاف', 'الاساسي' => 'الأساسي', 'الاكثر' => 'الأكثر', 'تفاعلا' => 'تفاعلًا', 'الاعلى' => 'الأعلى',
        'الخلفيه' => 'الخلفية', 'تكلفه' => 'تكلفة', 'الاداره' => 'الإدارة', 'الهديه' => 'الهدية', 'فى' => 'في', 'مأكد' => 'متأكد',
        'انت' => 'أنت', 'اختار' => 'اختر', 'الاعدادات' => 'الإعدادات', 'الاسبوع' => 'الأسبوع', 'الاشعارات' => 'الإشعارات', 'الغاء' => 'إلغاء',
    ];

    /** colloquial words (the owner's rule: product texts are plain standard Arabic, no dialect); each is matched as a whole word */
    private const COLLOQUIAL_WORDS = [
        'مش', 'اللي', 'عشان', 'دلوقتي', 'كده', 'إزاي', 'ازاي', 'إيه', 'ايه', 'عايز', 'عاوز', 'لازم', 'هيتم', 'مفيش', 'ينفعش', 'ده', 'دول', 'دي',
        'فين', 'ليه', 'لسه', 'برضه', 'شوية', 'يوزر', 'شات', 'بتاع', 'بتاعت', 'كمان',
    ];

    /** present-tense dialect prefixes (بيفتح، بتدير ...) on the verbs these texts use; a stem list, not "بي" / "بت" alone, which start real words (بيت، بين، بتصنيفات) */
    private const COLLOQUIAL_VERBS = 'بي(?:ختار|فتح|ظبط|شغ|رفع|حتفظ|بدأ|كسب|بحث|لبس|ملأ|نفجر|بعت|دخل|ستلم|تنافس|خد|وصل|قفل|ظهر|حفظ|عمل|قدر|عرف|شوف)|بت(?:دخل|دير|ضاف|ملا|بعت|ظهر|ظبط|تفرج|راجع|ولد|نفجر|اخد|قدر|عرف|شغ|قفل)';

    /** phrases that hold a dialect-looking word and are not dialect: the Arabic spelling of the product word "BD" */
    private const NOT_DIALECT = ['البي دي'];

    private function label(string $file): string
    {
        return preg_match('#/Modules/([^/]+)/Resources/(.+)$#', str_replace('\\', '/', $file), $m) === 1 ? "{$m[1]}/{$m[2]}" : basename($file);
    }

    /** @return list<string> */
    private function files(): array
    {
        $root = dirname(__DIR__, 4);
        $files = [];
        foreach (self::MODULES as $module) {
            $files = array_merge(
                $files,
                glob("{$root}/{$module}/Resources/lang/ar.json") ?: [],
                glob("{$root}/{$module}/Resources/lang/ar/*.php") ?: [],
                glob("{$root}/{$module}/Resources/i18n/app/ar.json") ?: [],
            );
        }
        $this->assertNotEmpty($files);

        return $files;
    }

    private function hit(string $word, string $source): bool
    {
        return preg_match('/(?<![\x{0621}-\x{064A}])' . preg_quote($word, '/') . '(?![\x{0621}-\x{064A}])/u', $source) === 1;
    }

    public function test_no_arabic_text_of_the_rooms_carries_a_known_misspelling(): void
    {
        $found = [];
        foreach ($this->files() as $file) {
            $source = (string) file_get_contents($file);
            foreach (self::WRONG as $wrong => $right) {
                if ($this->hit($wrong, $source)) {
                    $found[] = $this->label($file) . ": \"{$wrong}\" is a misspelling of \"{$right}\"";
                }
            }
        }

        $this->assertSame([], $found);
    }

    public function test_the_guard_catches_a_misspelling_and_lets_the_right_word_pass(): void
    {
        $this->assertTrue($this->hit('الاجراءات', '"Procedures": "الاجراءات"'));
        $this->assertFalse($this->hit('الاجراءات', '"Procedures": "الإجراءات"'));
        $this->assertTrue($this->hit('الهديه', '"gift_price": "سعر الهديه"'));
        $this->assertFalse($this->hit('الهديه', '"gift_price": "سعر الهدية"'));
        $this->assertFalse($this->hit('اغلاق', '"x": "إغلاق غرفة"'), 'the corrected word is not the wrong one');
    }

    /** @return list<string> */
    private function dialectIn(string $source): array
    {
        $source = str_replace(self::NOT_DIALECT, '', $source);
        $before = '(?<![\x{0621}-\x{064A}])';
        $after = '(?![\x{0621}-\x{064A}])';
        $found = [];
        foreach (self::COLLOQUIAL_WORDS as $word) {
            if (preg_match('/' . $before . preg_quote($word, '/') . $after . '/u', $source) === 1) {
                $found[] = $word;
            }
        }
        if (preg_match_all('/' . $before . '(?:' . self::COLLOQUIAL_VERBS . ')[\x{0621}-\x{064A}]*/u', $source, $m) > 0) {
            $found = array_merge($found, $m[0]);
        }

        return $found;
    }

    public function test_no_arabic_text_of_the_rooms_is_in_dialect(): void
    {
        $found = [];
        foreach ($this->files() as $file) {
            $words = $this->dialectIn((string) file_get_contents($file));
            if ($words !== []) {
                $found[] = $this->label($file) . ': ' . implode(' ', array_unique($words));
            }
        }

        $this->assertSame([], $found, 'product texts are plain standard Arabic, no dialect');
    }

    public function test_the_dialect_guard_catches_dialect_and_lets_standard_arabic_and_names_pass(): void
    {
        $this->assertSame(['مش'], $this->dialectIn('الغرفة مش موجودة'));
        $this->assertSame(['اللي'], $this->dialectIn('الهدايا اللي يرسلها الناس'));
        $this->assertNotSame([], $this->dialectIn('صاحب الغرفة بيفتحها'));
        $this->assertNotSame([], $this->dialectIn('لوحة التحكم بتدير المستويات'));
        $this->assertSame([], $this->dialectIn('يفتحها صاحب الغرفة وتدير لوحة التحكم المستويات'), 'standard Arabic');
        $this->assertSame([], $this->dialectIn('بتصنيفات وبترتيب وبتحويل وبيت وبين الغرفتين وبتزامن'), 'real words that start with بت / بي');
        $this->assertSame([], $this->dialectIn('سوبر أدمن البي دي'), 'the product word BD in Arabic letters');
        $this->assertSame([], $this->dialectIn('حاول مرة أخرى هنا'), 'standard imperative and adverb');
    }
}
