<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Unit;

use App\Support\I18n\Glossary;
use PHPUnit\Framework\TestCase;

/**
 * The owner's rule (10-19, 11-01, 11-02): the name of a product and a technical term are written in English in EVERY language, and only the
 * words around them are translated: "Google ID", "إصدار Android", "Google Pay", "WhatsApp", never «معرّف جوجل», «إصدار أندرويد», «جوجل باي», «واتساب».
 * The number of a record is ID, not «معرّف» or «آيدي» (docs/GLOSSARY.md; the wallet is held here to the 10-30 words of Glossary::RETIRED_IN_BASE too).
 *
 * The files are read as they ship (no application, no database): every text of the wallet's panel (the lang JSON of each language and the
 * group files) and of the app (`Resources/i18n/app/ar.json`) against its English source. The screens ask with English sentences and with code
 * like keys (`google_pay`, `coin_log_type_google_pay`), so a text is held against the key AND the English file's text of that key.
 *
 * Glossary::KEEP is the base's list and does not hold Huawei or Apple yet (a base file, not this feature's), so the wallet passes the two as EXTRA_NAMES.
 */
final class WalletTextsKeepProductNamesAndTermsTest extends TestCase
{
    /** names the owner named that Glossary::KEEP does not carry yet */
    private const EXTRA_NAMES = ['Huawei', 'Apple'];

    /** the names as people write them in Arabic letters (a prefix letter or the article may stand before one) */
    private const IN_ARABIC_LETTERS = [
        'جوجل', 'غوغل', 'قوقل', 'هواوي', 'فيسبوك', 'فيس بوك', 'واتساب', 'واتس اب', 'أندرويد', 'اندرويد', 'آبل', 'أبل', 'آيفون', 'ايفون',
    ];

    private static function inArabicLetters(): string
    {
        return '/(?<!\p{Arabic})[وفبلك]?(?:ال)?(?:' . implode('|', array_map(static fn (string $w): string => preg_quote($w, '/'), self::IN_ARABIC_LETTERS)) . ')(?!\p{Arabic})/u';
    }

    private static function langDir(): string
    {
        return dirname(__DIR__, 2) . '/Resources/lang';
    }

    /** @return array<string, string> */
    private static function json(string $file): array
    {
        $texts = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

        return array_filter($texts, 'is_string');
    }

    /** @return array<string, string> the group files (`Resources/lang/<lang>/*.php`) as `group.key => text` */
    private static function groupTexts(string $lang): array
    {
        return array_filter(Glossary::textsOf(self::langDir(), $lang), static fn (string $key): bool => ! str_starts_with($key, $lang . '.json:'), ARRAY_FILTER_USE_KEY);
    }

    /**
     * What is wrong with a set of texts of one language (empty when it is sound).
     *
     * @param array<string, string> $texts the translations, key => text
     * @param array<string, string> $english the English text of the same keys (a key that is the sentence itself has none)
     * @return list<string>
     */
    private static function problems(array $texts, array $english, string $lang): array
    {
        $found = [];
        foreach ($texts as $key => $text) {
            foreach (array_unique([(string) $key, $english[$key] ?? (string) $key]) as $source) {
                foreach (Glossary::termsLost($source, $text, self::EXTRA_NAMES) as $term) {
                    $found[] = "{$key}: \"{$source}\" holds {$term} and \"{$text}\" does not";
                }
            }
            if ($lang === 'ar' && preg_match(self::inArabicLetters(), $text, $m) === 1) {
                $found[] = "{$key}: a name written in Arabic letters ({$m[0]}) in \"{$text}\"";
            }
        }
        foreach (Glossary::violations($texts, $lang, true) as $v) {
            $found[] = "{$v['key']}: '{$v['word']}' is retired, use {$v['use']} (\"{$v['text']}\")";
        }

        return array_values(array_unique($found));
    }

    public function test_the_arabic_panel_texts_keep_the_product_names_and_the_terms(): void
    {
        $problems = self::problems(self::json(self::langDir() . '/ar.json'), self::json(self::langDir() . '/en.json'), 'ar');

        $this->assertSame([], $problems, "Arabic panel texts that write a product name or a technical term in Arabic:\n" . implode("\n", $problems));
    }

    public function test_every_other_language_file_keeps_them_too(): void
    {
        $english = self::json(self::langDir() . '/en.json');
        $files = glob(self::langDir() . '/*.json') ?: [];
        $this->assertGreaterThan(10, count($files), 'the language files were read');

        $problems = [];
        foreach ($files as $file) {
            $lang = basename($file, '.json');
            if ($lang === 'ar') {
                continue;
            }
            foreach (self::problems(self::json($file), $lang === 'en' ? [] : $english, $lang) as $problem) {
                $problems[] = "{$lang}.json {$problem}";
            }
        }

        $this->assertSame([], $problems, "Texts of the language files that lost a product name or a technical term:\n" . implode("\n", $problems));
    }

    public function test_the_group_files_keep_them(): void
    {
        $problems = [];
        foreach (['ar', 'en'] as $lang) {
            foreach (self::problems(self::groupTexts($lang), $lang === 'en' ? [] : self::groupTexts('en'), $lang) as $problem) {
                $problems[] = "{$lang}/ {$problem}";
            }
        }

        $this->assertNotSame([], self::groupTexts('ar'), 'the group files were read');
        $this->assertSame([], $problems, "Texts of the group files that lost a product name or a technical term:\n" . implode("\n", $problems));
    }

    public function test_the_app_texts_keep_them(): void
    {
        $texts = self::json(dirname(__DIR__, 2) . '/Resources/i18n/app/ar.json');

        $this->assertArrayHasKey('Order ID: {id}', $texts, 'the app file was read');
        $problems = self::problems($texts, [], 'ar');

        $this->assertSame([], $problems, "App texts that write a product name or a technical term in Arabic:\n" . implode("\n", $problems));
    }

    public function test_the_texts_the_owner_named_are_written_as_he_decided(): void
    {
        $ar = self::json(self::langDir() . '/ar.json');
        $expected = [
            'Google id' => 'Google ID',
            'Huawei id' => 'Huawei ID',
            'Facebook id' => 'Facebook ID',
            'Whatsapp' => 'WhatsApp',
            'Android version' => 'إصدار Android',
            'Huawei version' => 'إصدار Huawei',
            'coin_log_type_google_pay' => 'دفع Google',
            'google_pay' => 'Google Pay',
            'Agency id' => 'ID الوكالة',
            'receiver_id' => 'ID المستلم',
            'numid' => 'ID مخصص',
            'coin_log_type_special_id_purchase' => 'شراء ID مميز',
            'The user ID does not exist.' => 'ID المستخدم غير موجود.',
            'Target token usd' => 'Token الدولار المستهدف',
            'UID' => 'UID',
            'UID:' => 'UID:',
            'Operation UID' => 'UID العملية',
        ];

        foreach ($expected as $key => $text) {
            $this->assertSame($text, $ar[$key] ?? null, "the Arabic text of '{$key}'");
        }
        $this->assertSame('UID', self::json(self::langDir() . '/en.json')['UID'], 'the English panel says the same word the Arabic one does');
    }

    public function test_the_check_catches_the_texts_as_they_shipped_before(): void
    {
        $old = [
            'Google id' => 'معرّف جوجل', 'Huawei id' => 'معرّف هواوي', 'Facebook id' => 'معرّف فيسبوك', 'Whatsapp' => 'واتساب',
            'Android version' => 'إصدار أندرويد', 'Huawei version' => 'إصدار هواوي', 'coin_log_type_google_pay' => 'دفع جوجل', 'google_pay' => 'جوجل باي',
            'Family id' => 'معرّف العائلة', 'coin_log_type_special_id_purchase' => 'شراء آيدي مميز', 'Target token usd' => 'رمز الدولار المستهدف',
            'Operation UID' => 'ID العملية', 'UID' => 'ID', 'Ref ID:' => 'الرقم المرجعي:',
        ];
        $english = [
            'Google id' => 'Google ID', 'Huawei id' => 'Huawei ID', 'Facebook id' => 'Facebook ID', 'Whatsapp' => 'WhatsApp',
            'coin_log_type_google_pay' => 'Google payment', 'google_pay' => 'Google Pay', 
            'coin_log_type_special_id_purchase' => 'Special ID purchase',
        ];

        $problems = self::problems($old, $english, 'ar');

        foreach (array_keys($old) as $key) {
            $this->assertNotEmpty(preg_grep('/^' . preg_quote($key, '/') . ': /u', $problems), "the check lets the old text of {$key} through");
        }
    }

    public function test_the_check_lets_the_right_texts_and_plain_arabic_words_through(): void
    {
        $texts = [
            'Google id' => 'Google ID', 'Whatsapp' => 'WhatsApp', 'Android version' => 'إصدار Android', 'google_pay' => 'Google Pay',
            'weekly_star_description' => 'ربحت :amount كوين من النجمة الأسبوعية', 'packs.purchase_description' => 'تم خصم :amount عملة مقابل شراء :item من المتجر.',
            'Notice' => 'قابل للتحويل',
        ];

        $this->assertSame([], self::problems($texts, ['Google id' => 'Google ID', 'google_pay' => 'Google Pay'], 'ar'), 'a word that only has the letters of a name inside it is not the name');
    }
}
