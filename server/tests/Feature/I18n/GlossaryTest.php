<?php

namespace Tests\Feature\I18n;

use App\Support\I18n\Glossary;
use App\Support\I18n\TranslationGuard;
use Tests\TestCase;

/**
 * docs/GLOSSARY.md: one name per concept. A word the glossary retired (the e-mail slang, "the panel" without its name,
 * ticket for complaint...) may not appear in the base's translations (server, panel and app).
 */
class GlossaryTest extends TestCase
{
    private function report(array $violations): string
    {
        return implode("\n", array_map(fn ($v) => "{$v['key']}: '{$v['word']}' -> use '{$v['use']}' ({$v['text']})", $violations));
    }

    public function test_the_base_translations_use_only_glossary_words(): void
    {
        $dir = base_path('resources/lang');
        $violations = array_merge(
            Glossary::violations(Glossary::textsOf($dir, 'ar'), 'ar', true),
            Glossary::violations(Glossary::textsOf($dir, 'en'), 'en', true),
            Glossary::violations((array) json_decode((string) file_get_contents(base_path('database/i18n/app/ar.json')), true), 'ar', true),
        );

        $this->assertSame([], $violations, "Retired words in the base translations:\n" . $this->report($violations));
    }

    public function test_the_guard_catches_a_retired_word_in_each_language(): void
    {
        $ar = Glossary::violations(['k' => 'ابحث بالإيميل أو UID', 'ok' => 'ابحث بالبريد الإلكتروني أو ID'], 'ar');
        $en = Glossary::violations(['k' => 'Open the ticket', 'u' => 'Enter UID', 'ok' => 'Open the complaint'], 'en');

        $this->assertSame(['k'], array_column($ar, 'key'), 'the e-mail slang is retired; UID is a term of its own (the public number), not a retired word');
        $this->assertSame(['k'], array_column($en, 'key'));
    }

    public function test_the_base_only_rules_catch_the_old_id_and_ban_words(): void
    {
        $ar = Glossary::violations(['a' => 'ابحث بالآيدي', 'b' => 'تم إيقاف حسابك', 'c' => 'إيقاف المفتاح يخفي الميزة', 'ok' => 'ابحث بـ ID', 'd' => 'محتوى الأدمن'], 'ar', true);
        $feature = Glossary::violations(['a' => 'ابحث بالآيدي'], 'ar');

        $this->assertSame(['a', 'b', 'd', 'd'], array_column($ar, 'key'));
        $this->assertSame([], $feature, 'a feature is held to the base-only rules after it has been brought to them');
    }

    public function test_the_base_translations_keep_the_technical_terms_in_english(): void
    {
        $dir = base_path('resources/lang');
        $dropped = array_merge(
            Glossary::translatedTerms((array) json_decode((string) file_get_contents($dir . '/ar.json'), true)),
            Glossary::translatedTerms((array) json_decode((string) file_get_contents($dir . '/en.json'), true)),
            Glossary::translatedTerms((array) json_decode((string) file_get_contents(base_path('database/i18n/app/ar.json')), true)),
        );

        $this->assertSame([], $dropped, "A technical term was translated:
" . implode("
", array_map(fn ($d) => "{$d['term']}: {$d['key']} => {$d['text']}", $dropped)));
    }

    public function test_the_guard_catches_a_translated_term_and_every_term_of_the_owners_list_is_kept(): void
    {
        foreach (['ID', 'URL', 'API', 'OTP', 'PIN', 'QR', 'PDF', 'CSV', 'IP', 'MAC', 'SMS', 'VIP', 'PK'] as $term) {
            $this->assertContains($term, Glossary::KEEP);
            $this->assertSame([$term], array_column(Glossary::translatedTerms(["Enter the $term" => 'أدخل الرقم']), 'term'));
            $this->assertSame([], Glossary::translatedTerms(["Enter the $term" => "أدخل $term"]));
        }
        $this->assertSame([], Glossary::translatedTerms(['Paid and valid' => 'مدفوع وصالح']), 'a word that only contains the letters is not the term');
        $this->assertSame([], Glossary::violations(['k' => 'UID: 7'], 'ar', true), 'UID is not retired');
        $this->assertContains('UID', Glossary::KEEP, 'UID (the public number of a user) is a technical term: UID: {uid} stays English');
        $this->assertSame(['UID'], array_column(Glossary::translatedTerms(['Enter the UID' => 'أدخل الرقم']), 'term'));
        $this->assertSame(['SKU'], array_column(Glossary::translatedTerms(['Enter the SKU' => 'أدخل الرقم'], ['SKU']), 'term'), 'an add-on passes the term of its own number and is held to it');
    }

    public function test_the_names_of_the_login_and_payment_providers_stay_english_in_every_language(): void
    {
        foreach (['Apple', 'Huawei', 'PayPal', 'Stripe', 'OPay', 'NowPayments', 'Twilio'] as $name) {
            $this->assertContains($name, Glossary::KEEP);
            $this->assertNotContains($name, Glossary::KEEP_TECHNICAL, 'a company name, not a technical term');
            $this->assertSame([$name], array_column(Glossary::translatedTerms(["Pay with $name" => 'ادفع بالاسم المكتوب بالعربي']), 'term'), "$name written in Arabic letters is a translated name");
            $this->assertSame([], Glossary::translatedTerms(["Pay with $name" => "ادفع عبر $name"]));
            $this->assertContains(TranslationGuard::KEPT, TranslationGuard::violations("Pay with $name", 'ادفع بالاسم المكتوب بالعربي'), "the importer and the panel's editor refuse it too");
        }
        $this->assertSame([], Glossary::translatedTerms(['A pineapple' => 'أناناس', 'Payments' => 'المدفوعات', 'Striped' => 'مخطط']), 'a word that only contains the letters is not the name');
    }

    public function test_the_games_provider_quantum_nexus_stays_english_in_every_language(): void
    {
        // the provider's name stays shown (it gets its own advert), so no translation may rewrite it
        $this->assertContains('Quantum Nexus', Glossary::KEEP);
        $this->assertNotContains('Quantum Nexus', Glossary::KEEP_TECHNICAL, 'a company name, not a technical term');
        $this->assertSame(['Quantum Nexus'], Glossary::keptIn('Paths Quantum Nexus calls on this server'), 'a translator is told to protect it');
        $this->assertSame(['Quantum Nexus'], array_column(Glossary::translatedTerms(['Games by Quantum Nexus' => 'ألعاب من كوانتم نكسس']), 'term'), 'written in Arabic letters it is a translated name');
        $this->assertSame([], Glossary::translatedTerms(['Games by Quantum Nexus' => 'ألعاب من Quantum Nexus']));
        $this->assertContains(TranslationGuard::KEPT, TranslationGuard::violations('Games by Quantum Nexus', 'ألعاب من كوانتم نكسس'), "the importer and the panel's editor refuse it too");
    }

    public function test_bd_is_a_kept_term_and_its_plural_too(): void
    {
        $this->assertContains('BD', Glossary::KEEP);
        $this->assertNotContains('BD', Glossary::KEEP_TECHNICAL, 'a role name of the product, not a technical term');
        $this->assertSame(['BD'], array_column(Glossary::translatedTerms(['Your BD' => 'مسؤولك']), 'term'), 'a translation that drops BD is caught');
        $this->assertSame(['BD'], array_column(Glossary::translatedTerms(['The BDs of the country' => 'مسؤولو الدولة']), 'term'), 'so is its plural');
        $this->assertSame([], Glossary::translatedTerms(['Your BD' => 'BD الخاص بك', 'The BDs of the country' => 'BDs الدولة']), 'kept in the translation is fine');
        $this->assertSame([], Glossary::translatedTerms(['Abdomen' => 'البطن']), 'a word that only contains the letters is not the term');
    }

    public function test_lv_is_kept_so_the_arabic_level_chip_may_be_written_lv_dot_level(): void
    {
        $this->assertContains('Lv', Glossary::KEEP);
        $this->assertNotContains('Lv', Glossary::KEEP_TECHNICAL, 'a product label, not a technical term');
        $this->assertSame([], Glossary::translatedTerms(['Lv.{level}' => 'Lv.{level}']), 'the Arabic value keeps it');
        $this->assertSame([], TranslationGuard::violations('Lv.{level}', 'Lv.{level}'));
        $this->assertSame(['Lv'], array_column(Glossary::translatedTerms(['Lv.{level}' => 'مستوى {level}']), 'term'), 'a translated Lv is still refused');
        $this->assertContains(TranslationGuard::KEPT, TranslationGuard::violations('Lv.{level}', 'مستوى {level}'));

        // the Latin left in an Arabic value once the glossary words are taken out (the rule of KitLibraryTextTest::staysLatin): Lv goes, another word does not
        $stays = new \ReflectionMethod(\Tests\Feature\Admin\KitLibraryTextTest::class, 'staysLatin');
        $rx = $stays->invoke(null);
        $left = fn (string $text) => (string) preg_replace($rx, '', $text);
        $this->assertSame(0, preg_match('/[A-Za-z]{2,}/', $left('Lv.6')));
        $this->assertSame(0, preg_match('/[A-Za-z]{2,}/', $left('المستوى Lv.6')));
        $this->assertSame(1, preg_match('/[A-Za-z]{2,}/', $left('Rank.6')), 'a Latin word that is not in KEEP is still untranslated text');
        $this->assertSame(1, preg_match('/[A-Za-z]{2,}/', $left('Lx.6')), 'two letters that are not Lv are refused too');
    }

    public function test_the_docs_list_every_word_of_the_kept_list(): void
    {
        $this->assertSame(1, preg_match('/^Words that stay English in EVERY language[^\n]*$/m', (string) file_get_contents(base_path('docs/GLOSSARY.md')), $line), 'the line of docs/GLOSSARY.md that lists them');
        $missing = array_values(array_filter(Glossary::KEEP, fn (string $term) => preg_match('/(?<![A-Za-z0-9])' . preg_quote($term, '/') . '(?![A-Za-z0-9])/', $line[0]) !== 1));

        $this->assertSame([], $missing, 'Glossary::KEEP words docs/GLOSSARY.md does not name');
    }

    /** the views of Settings > Third Party Settings (every tab the base draws) */
    private const THIRD_PARTY_VIEWS = [
        'resources/views/admin/settings/third_party.blade.php', 'resources/views/admin/settings/pusher.blade.php',
        'resources/views/admin/mail/settings.blade.php', 'resources/views/admin/notification_settings.blade.php',
        'resources/views/admin/push_provider.blade.php',
    ];

    /** @return array<string, string> the label of every field of those views (the English text) => the file */
    private function thirdPartyLabels(): array
    {
        $labels = [];
        foreach (self::THIRD_PARTY_VIEWS as $file) {
            $source = (string) file_get_contents(base_path($file));
            preg_match_all('/:label="__\(\'((?:[^\'\\\\]|\\\\.)*)\'\)/', $source, $a);
            preg_match_all('/\[__\(\'((?:[^\'\\\\]|\\\\.)*)\'\), \'/', $source, $b);
            foreach (array_merge($a[1], $b[1]) as $label) {
                if (! str_starts_with($label, 'admin.')) {
                    $labels[stripslashes($label)] = $file;
                }
            }
        }

        return $labels;
    }

    public function test_every_third_party_field_name_is_either_the_providers_own_name_or_the_apps_own_wording(): void
    {
        $unclassified = [];
        foreach ($this->thirdPartyLabels() as $label => $file) {
            if (! Glossary::isFieldName($label) && ! in_array($label, Glossary::THIRD_PARTY_OWN_LABELS, true) && ! in_array($label, Glossary::KEEP, true)) {
                $unclassified[] = "$label ($file)";
            }
        }

        $this->assertGreaterThan(20, count($this->thirdPartyLabels()), 'the scan read the labels');
        $this->assertSame([], $unclassified, "A third-party settings field was added without saying whose name it is. If a person copies the value from a provider's\n"
            . "dashboard (App ID, Secret, Server Key...) add the label to Glossary::KEEP_FIELD_NAMES (written exactly as the provider writes it, the same in every\n"
            . "language); otherwise add it to Glossary::THIRD_PARTY_OWN_LABELS:\n" . implode("\n", $unclassified));
    }

    public function test_the_arabic_panel_writes_every_provider_field_name_exactly_as_the_english_one(): void
    {
        $ar = (array) json_decode((string) file_get_contents(base_path('resources/lang/ar.json')), true);
        $en = (array) json_decode((string) file_get_contents(base_path('resources/lang/en.json')), true);
        $shown = array_filter(array_keys($this->thirdPartyLabels()), fn ($l) => Glossary::isFieldName($l));

        $this->assertContains('App ID', $shown);
        $this->assertContains('Secret', $shown);
        foreach ($shown as $label) {
            $this->assertSame($label, $ar[$label] ?? null, "the Arabic name of {$label} is not {$label}");
            $this->assertSame($label, $en[$label] ?? null);
        }
        $admin = (array) include base_path('resources/lang/ar/admin.php');
        $this->assertSame('Android', $admin['android'] ?? null, 'the platform heading of the Firebase card');
    }

    public function test_the_third_party_help_texts_are_translated_and_keep_their_provider_names(): void
    {
        $ar = (array) json_decode((string) file_get_contents(base_path('resources/lang/ar.json')), true);
        $missing = [];
        foreach (self::THIRD_PARTY_VIEWS as $file) {
            preg_match_all('/__\(\'((?:[^\'\\\\]|\\\\.)*)\'\)/', (string) file_get_contents(base_path($file)), $m);
            foreach (array_unique($m[1]) as $text) {
                $text = stripslashes($text);
                if (preg_match('/^[a-z_]+\.[a-z_]+$/', $text) === 1 || Glossary::isFieldName($text) || in_array($text, Glossary::KEEP, true)) {
                    continue;   // a group key, a name that is written the same everywhere
                }
                if (! isset($ar[$text]) || $ar[$text] === $text) {
                    $missing[] = $text;
                }
            }
        }

        $this->assertSame([], $missing, "These texts of the third-party settings reach the Arabic panel in English:\n" . implode("\n", $missing));
        $pusher = (string) $ar['The hosted realtime service the app listens on for account events and the public ticker. Copy the values from your Pusher Channels app (App Keys).'];
        $this->assertStringContainsString('Pusher Channels', $pusher);
        $this->assertStringContainsString('App Keys', $pusher);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $pusher);
    }

    public function test_the_translation_guard_refuses_a_translated_kept_word_and_a_translated_field_name(): void
    {
        $this->assertContains(TranslationGuard::KEPT, TranslationGuard::violations('App ID', 'ID التطبيق'), 'the name of a provider field is the source itself');
        $this->assertContains(TranslationGuard::KEPT, TranslationGuard::violations('Copy the API token', 'انسخ مفتاح API'));
        $this->assertContains(TranslationGuard::KEPT, TranslationGuard::violations('Sign in with Google', 'سجّل الدخول عبر جوجل'));
        $this->assertSame([], TranslationGuard::violations('App ID', 'App ID'));
        $this->assertSame([], TranslationGuard::violations('Copy the API token', 'انسخ Token الـ API'));
        $this->assertSame([], TranslationGuard::violations('Paid and valid', 'مدفوع وصالح'));
        $this->assertSame([], TranslationGuard::violations('App ID', 'ID التطبيق', null, false), 'a lang file is checked by the glossary test, not by the importer');
    }

    public function test_the_group_files_keep_the_kept_words_too(): void
    {
        $en = Glossary::textsOf(base_path('resources/lang'), 'en');
        $ar = Glossary::textsOf(base_path('resources/lang'), 'ar');
        $lost = [];
        foreach ($en as $key => $source) {
            if (str_contains($key, '.json:') || ! array_key_exists($key, $ar)) {
                continue;
            }
            foreach (Glossary::termsLost($source, (string) ($ar[$key] ?? '')) as $term) {
                $lost[] = "$key [$term]";
            }
        }

        $this->assertSame([], $lost, "A group text lost a kept word:\n" . implode("\n", $lost));
    }

    public function test_the_shared_user_id_label_is_the_plain_label(): void
    {
        $ar = (array) json_decode((string) file_get_contents(base_path('resources/lang/ar.json')), true);

        $this->assertSame('ID المستخدم', $ar['User id'], 'every page that says "User id" gets the plain label, not the meaning of one page');
    }

    public function test_the_kept_terms_are_found_whole_words_only(): void
    {
        $this->assertSame(['ID', 'URL'], Glossary::keptIn('Copy the ID and the URL'));
        $this->assertSame([], Glossary::keptIn('Paid and valid, no uridium'));
    }

    public function test_special_id_is_written_almoarrif_almumayyiz_and_nothing_else_of_id_is_loosened(): void
    {
        $this->assertSame([], TranslationGuard::violations('Special ID', 'المعرّف المميز'), 'the Arabic name of Special ID');
        $this->assertSame([], TranslationGuard::violations('Search by Special ID', 'ابحث بالمعرّف المميز'));
        $this->assertContains(TranslationGuard::KEPT, TranslationGuard::violations('Special ID and ID', 'المعرّف المميز والمعرّف'), 'the plain ID of the same text is still kept');
        $this->assertContains(TranslationGuard::KEPT, TranslationGuard::violations('User ID', 'المعرّف'));
        $this->assertContains(TranslationGuard::KEPT, TranslationGuard::violations('User ID', 'رقم المستخدم'));
        $this->assertSame([], TranslationGuard::violations('User ID', 'ID المستخدم'));
        $this->assertSame(['ID'], Glossary::termsLost('Special ID', 'الرقم المميز'), 'the exception is the phrase, not the source');

        $this->assertSame([], Glossary::violations(['a' => 'المعرّف المميز', 'b' => 'المعرف المميز'], 'ar'));
        $this->assertSame(['a', 'b'], array_column(Glossary::violations(['a' => 'المعرّف', 'b' => 'ابحث بالمعرف', 'ok' => 'ID'], 'ar'), 'key'));
        $this->assertSame(['a'], array_unique(array_column(Glossary::violations(['a' => 'المعرّف', 'b' => 'المعرّف المميز'], 'ar', true), 'key')));
        $this->assertSame(['a'], array_unique(array_column(Glossary::violations(['a' => 'معرّف المستخدم', 'b' => 'المعرّف المميز'], 'ar', true), 'key')));
    }

    public function test_coins_are_alkoinz_not_metal_coins_and_not_points(): void
    {
        $bad = Glossary::violations([
            'ar.json:Coins' => 'العملات المعدنية',
            'ar.json:create payment coin' => 'إنشاء العملات المعدنية',
            'ar.json:My Coins' => 'عملة معدنية',
            'ar.json:coins' => 'النقاط',
            'ar.json:Total coin' => 'نقطة',
        ], 'ar');
        $this->assertSame(['ar.json:Coins', 'ar.json:create payment coin', 'ar.json:My Coins', 'ar.json:coins', 'ar.json:Total coin'], array_column($bad, 'key'));

        $ok = Glossary::violations([
            'ar.json:Coins' => 'الكوينز',
            'ar.json:Points' => 'النقاط',
            'ar.json:Every 1 coin the user recharges = how many XP points' => 'كل 1 كوين يشحنه المستخدم = كام نقطة خبرة',
            'ar.json:When you charge 1 coin, you gain {exp} charge experience points' => 'عند شحن 1 كوين تكسب {exp} نقاط الخبرة',
            'ar.json::amount coins' => ':amount عملة',
            'ar.json:Each coin charged gives a level step' => 'كل كوين بيدّي نقطة خبرة',
        ], 'ar');
        $this->assertSame([], $ok);
    }
}
