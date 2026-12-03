<?php

declare(strict_types=1);

namespace Modules\DailyPrize\Tests\Feature\Localization;

use Tests\TestCase;

/**
 * Panel audit 2026-11-08 (second round): the old Arabic texts of the check-in had slips (the column "الاجرائات", "اضافه هدايه", "هديه",
 * "الجائزه", "الايام", a missing or double space). The column title comes from the base word "Actions" (so the module has no word of its own
 * for it), and no text of the feature carries a colloquial verb form.
 */
final class DailyPrizeArabicTextsAreSpelledRightTest extends TestCase
{
    private const WRONG = ['الاجرائات', 'اضافه', 'اضافة', 'الايام', 'تارجت', 'هدايه', 'هداية', 'هديه', 'الجائزه', 'إنشاءهدية', 'اليومى', 'بتتجمع', 'بتبدأ', 'بيحدد', 'ويدوس', 'متركّبة'];

    /** @return array<string,string> every Arabic text the feature owns, by where it lives */
    private function texts(): array
    {
        $texts = [];
        $words = json_decode((string) file_get_contents(base_path('Modules/DailyPrize/Resources/lang/ar.json')), true);
        foreach ($words as $key => $value) {
            $texts["lang/ar.json:{$key}"] = $value;
        }
        foreach (['api', 'feature'] as $file) {
            foreach (require base_path("Modules/DailyPrize/Resources/lang/ar/{$file}.php") as $key => $value) {
                $texts["lang/ar/{$file}.php:{$key}"] = $value;
            }
        }
        foreach (json_decode((string) file_get_contents(base_path('Modules/DailyPrize/Resources/i18n/app/ar.json')), true) as $key => $value) {
            $texts["i18n/app/ar.json:{$key}"] = $value;
        }

        return $texts;
    }

    public function test_no_text_carries_a_known_slip_or_a_stray_space(): void
    {
        foreach ($this->texts() as $where => $text) {
            foreach (self::WRONG as $wrong) {
                $this->assertStringNotContainsString($wrong, $text, "{$where}: '{$wrong}'");
            }
            $this->assertSame(trim($text), $text, "{$where}: spaces around the text");
            $this->assertDoesNotMatchRegularExpression('/ {2,}/', $text, "{$where}: a double space");
        }
    }

    public function test_the_target_label_of_the_gift_page_is_its_own_plain_key_and_the_dead_days_key_is_gone(): void
    {
        $words = json_decode((string) file_get_contents(base_path('Modules/DailyPrize/Resources/lang/ar.json')), true);
        $this->assertSame('الجائزة (الكمية أو رقم العنصر)', $words['daily_prize_target_label']);
        $this->assertArrayNotHasKey('daily_prize_host_target', $words, 'the target of a gift is its prize, not a host target');
        $this->assertArrayNotHasKey('Target', $words);
        $this->assertArrayNotHasKey('total_days', $words);
        $this->assertStringContainsString("__('daily_prize_target_label')", (string) file_get_contents(base_path('Modules/DailyPrize/Http/Controllers/web/DailyPrizeController.php')));
        $this->assertSame('إضافة هدية تسجيل الدخول اليومي', $words['add a daily login gift']);
    }

    public function test_the_actions_column_of_the_page_reads_the_base_word_and_says_it_right(): void
    {
        $controller = (string) file_get_contents(base_path('Modules/DailyPrize/Http/Controllers/web/DailyPrizeTypeController.php'));
        $this->assertStringContainsString("__('Actions')", $controller);
        $this->assertStringNotContainsString("__('procedures')", $controller);

        app()->setLocale('ar');
        $this->assertSame('الإجراءات', __('Actions'));
        $this->assertArrayNotHasKey('procedures', json_decode((string) file_get_contents(base_path('Modules/DailyPrize/Resources/lang/ar.json')), true));
    }
}
