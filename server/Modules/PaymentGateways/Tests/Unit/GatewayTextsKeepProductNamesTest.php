<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Unit;

use App\Support\I18n\Glossary;
use PHPUnit\Framework\TestCase;

/**
 * The owner's decision (11-02): the names of products and the technical terms are written in English in every language. Nobody writes
 * "باي بال" for PayPal, "جوجل" for Google, "أندرويد" for Android, "معرف" for ID, "رابط" for URL or "ويب هوك" for Webhook, and the label of a field
 * a person copies from a provider's dashboard (Server Secret, IPN URL, Webhook ID) is the provider's own text, the same in every language.
 *
 * The gateway modules (the parent and its seven add-ons) held 48 such texts in their language files and 9 lines in FEATURE.md and market/listing.json.
 * This class reads those files only (no application, no database) and holds them to the rule:
 *
 * 1. a text whose English source holds a kept term or a product name holds it too in the Arabic (Glossary::termsLost; the names the base's
 *    list does not hold yet are passed as the extra terms, so the test does not wait for the list to grow);
 * 2. no Arabic text, FEATURE.md line or listing line spells a product name or a kept term in Arabic letters;
 * 3. the label of a provider field is the English text, letter for letter.
 *
 * PAYMENT_MODULES_SRC points at another `Modules` folder (the red-on-the-parent runs read the files of the parent commit).
 */
final class GatewayTextsKeepProductNamesTest extends TestCase
{
    private const MODULES = [
        'PaymentGateways', 'PaymentGooglePlay', 'PaymentStripe', 'PaymentPayPal', 'PaymentCodapay',
        'PaymentOpay', 'PaymentCashFree', 'PaymentNowPayments',
    ];

    /** the names the base's KEEP list does not hold yet, and the gateways' own terms */
    private const EXTRA_TERMS = ['Apple', 'Huawei', 'PayPal', 'Stripe', 'OPay', 'NowPayments', 'Cashfree', 'CashFree', 'Codapay', 'CodaPay', 'IPN', 'Google Pay', 'Google Play'];

    /** @var array<string, string> the term => how it is spelled in Arabic letters (a regex without delimiters) */
    private const SPELLED = [
        'PayPal' => 'باي ?بال|بايبال|بيبال',
        'Stripe' => 'سترايب|ستريب|ستراب',
        'Google' => 'جوجل|غوغل|قوقل|جوغل',
        'OPay' => 'أو ?باي|اوباي|أوباي',
        'Cashfree' => 'كاش ?فري',
        'Codapay' => 'كودا ?باي',
        'NowPayments' => 'ناو ?بيمنتس',
        'Apple' => '(?<![\p{Arabic}])(?:آبل|أبل)(?![\p{Arabic}])',
        'Huawei' => 'هواوي',
        'Android' => 'أندرويد|اندرويد',
        'Webhook' => 'ويب ?هوك',
        'Token' => 'توكن',
        'ID' => 'آيدي|ايدي|معرّ?ف(?![\p{L}])',
        'API' => 'واجهة برمجة',
    ];

    private static function modulesDir(): string
    {
        $src = getenv('PAYMENT_MODULES_SRC');

        return rtrim(str_replace('\\', '/', is_string($src) && $src !== '' ? $src : dirname(__DIR__, 3)), '/');
    }

    /** @return list<string> the gateway modules that are in the folder */
    private static function present(): array
    {
        return array_values(array_filter(self::MODULES, fn (string $m): bool => is_dir(self::modulesDir() . "/{$m}/Resources/lang")));
    }

    /** @param array<string, mixed> $tree @param array<string, string> $out */
    private static function flat(array $tree, string $prefix, array &$out): void
    {
        foreach ($tree as $k => $v) {
            is_array($v) ? self::flat($v, $prefix . $k . '.', $out) : (is_string($v) && $out[$prefix . $k] = $v);
        }
    }

    /** @return array<string, string> "json:<key>" / "php:<group>.<key>" => text of one language of one lang folder */
    private static function texts(string $langDir, string $lang): array
    {
        $out = [];
        if (is_file("{$langDir}/{$lang}.json")) {
            foreach ((array) json_decode((string) file_get_contents("{$langDir}/{$lang}.json"), true, 512, JSON_THROW_ON_ERROR) as $k => $v) {
                is_string($v) && $out["json:{$k}"] = $v;
            }
        }
        foreach (glob("{$langDir}/{$lang}/*.php") ?: [] as $file) {
            $tree = [];
            self::flat((array) include $file, basename($file, '.php') . '.', $tree);
            foreach ($tree as $k => $v) {
                $out["php:{$k}"] = $v;
            }
        }

        return $out;
    }

    /** @return list<array{id:string, key:string, en:?string, ar:string}> every Arabic text of the gateway modules with its English one */
    private static function pairs(): array
    {
        $out = [];
        foreach (self::present() as $module) {
            $dir = self::modulesDir() . "/{$module}/Resources/lang";
            $en = self::texts($dir, 'en');
            foreach (self::texts($dir, 'ar') as $id => $ar) {
                $out[] = ['id' => "{$module}:{$id}", 'key' => substr($id, (int) strpos($id, ':') + 1), 'en' => $en[$id] ?? null, 'ar' => $ar];
            }
            $app = "{$dir}/../i18n/app/ar.json";
            if (is_file($app)) {
                foreach ((array) json_decode((string) file_get_contents($app), true, 512, JSON_THROW_ON_ERROR) as $source => $ar) {
                    is_string($ar) && $out[] = ['id' => "{$module}:app:{$source}", 'key' => (string) $source, 'en' => (string) $source, 'ar' => $ar];
                }
            }
        }

        return $out;
    }

    /**
     * Rule 1. The English sources of a text are its English text and, for a JSON file, its key when the key is a sentence.
     *
     * @param list<array{id:string, key:string, en:?string, ar:string}> $pairs
     * @return list<string> "id (term)"
     */
    public static function termsLost(array $pairs): array
    {
        $found = [];
        foreach ($pairs as $p) {
            $sources = array_filter([$p['en'], str_contains($p['key'], ' ') && str_contains($p['id'], ':json:') ? $p['key'] : null], 'is_string');
            foreach ($sources as $source) {
                foreach (Glossary::termsLost($source, $p['ar'], self::EXTRA_TERMS) as $term) {
                    $found["{$p['id']} ({$term})"] = "{$p['id']} ({$term})";
                }
            }
        }

        return array_values($found);
    }

    /** Rule 2. @return list<string> the terms a text spells in Arabic letters */
    public static function spelled(string $text): array
    {
        $found = [];
        foreach (self::SPELLED as $term => $re) {
            preg_match('/' . $re . '/u', $text) === 1 && $found[] = $term;
        }

        return $found;
    }

    /**
     * Rule 3: the label of a provider field (a short admin label that says URL, ID, API, Webhook, Secret, Key or IPN) is the English text.
     *
     * @param list<array{id:string, key:string, en:?string, ar:string}> $pairs
     * @return list<string>
     */
    public static function fieldLabels(array $pairs): array
    {
        $found = [];
        foreach ($pairs as $p) {
            // the refunds table columns and the key-renew button of the Google Pay add-on are plain panel texts, not fields copied from a provider's dashboard
            if (preg_match('/:php:admin\.(refunds\.|rtdn_renew)/', $p['id']) === 1) {
                continue;
            }
            $isLabel = str_contains($p['id'], ':php:admin.') || (str_contains($p['id'], ':json:') && preg_match('/secret|webhook|ipn/i', $p['key']) === 1);
            if (! $isLabel || $p['en'] === null || count(preg_split('/\s+/', trim($p['en'])) ?: []) > 4) {
                continue;
            }
            if (preg_match('/\b(url|id|api|webhook|secret|key|ipn)\b/i', str_contains($p['id'], ':json:') ? $p['key'] . ' ' . $p['en'] : $p['en']) === 1 && $p['ar'] !== $p['en']) {
                $found[] = "{$p['id']} ('{$p['ar']}' is not '{$p['en']}')";
            }
        }

        return $found;
    }

    /** @return list<string> "file:line (term)" of the lines of FEATURE.md and market/listing.json that spell a term in Arabic letters (the ID is a word of the prose there) */
    private static function docLines(): array
    {
        $found = [];
        foreach (self::present() as $module) {
            foreach (['FEATURE.md', 'market/listing.json'] as $rel) {
                $path = self::modulesDir() . "/{$module}/{$rel}";
                foreach (is_file($path) ? file($path, FILE_IGNORE_NEW_LINES) : [] as $i => $line) {
                    foreach (array_diff(self::spelled($line), ['ID']) as $term) {
                        $found[] = "{$module}/{$rel}:" . ($i + 1) . " ({$term})";
                    }
                }
            }
        }

        return $found;
    }

    public function test_a_translation_keeps_the_kept_terms_and_the_product_names_of_its_english_text(): void
    {
        $this->assertSame([], self::termsLost(self::pairs()), 'a term that stays English (ID, UID, URL, Token, Webhook, Google, PayPal...) was translated');
    }

    public function test_no_arabic_text_spells_a_product_name_or_a_kept_term_in_arabic_letters(): void
    {
        $found = [];
        foreach (self::pairs() as $p) {
            foreach (self::spelled($p['ar']) as $term) {
                $found[] = "{$p['id']} ({$term})";
            }
        }

        $this->assertSame([], $found);
    }

    public function test_the_label_of_a_provider_field_is_the_english_text(): void
    {
        $this->assertSame([], self::fieldLabels(self::pairs()));
    }

    public function test_the_docs_and_the_market_listings_do_not_spell_them_either(): void
    {
        $this->assertSame([], self::docLines());
    }

    public function test_the_scan_sees_the_texts(): void
    {
        $this->assertContains('PaymentGateways', self::present());
        $pairs = self::pairs();
        $this->assertGreaterThanOrEqual(100, count($pairs), 'a scan that reads nothing proves nothing');
        $this->assertNotEmpty(array_filter($pairs, fn (array $p): bool => $p['id'] === 'PaymentGateways:php:admin.paypal' && $p['en'] === 'PayPal'));
        $this->assertNotEmpty(array_filter($pairs, fn (array $p): bool => str_contains($p['id'], ':json:') && $p['key'] === 'Agent ID'));
    }

    public function test_the_scan_catches_the_shapes_that_were_in_the_files_and_lets_the_fixed_ones_through(): void
    {
        $pair = fn (string $id, string $key, ?string $en, string $ar): array => ['id' => $id, 'key' => $key, 'en' => $en, 'ar' => $ar];

        // rule 1: the English text holds the term and the Arabic does not (the shapes of the lang files)
        $broken = [
            $pair('M:php:admin.paypal', 'admin.paypal', 'PayPal', 'باي بال'),
            $pair('M:php:admin.google_pay', 'admin.google_pay', 'Google Pay', 'جوجل باي'),
            $pair('M:json:opay', 'opay', 'OPay', 'أو باي'),
            $pair('M:json:Agent ID', 'Agent ID', 'Agent ID', 'معرّف الوكيل'),
            $pair('M:json:Sender UID or Shipping Agency ID', 'Sender UID or Shipping Agency ID', 'Sender UID or Shipping Agency ID', 'ID المرسل أو ID وكالة الشحن'),
            $pair('M:php:admin.success_url', 'admin.success_url', 'Success URL', 'رابط النجاح'),
            $pair('M:php:feature.description', 'feature.description', 'Users buy coins on Android.', 'المستخدم بيشتري كوين على أندرويد.'),
            $pair('M:php:admin.apple', 'admin.apple', 'Apple Pay', 'آبل باي'),
            $pair('M:php:admin.huawei', 'admin.huawei', 'Huawei', 'هواوي'),
        ];
        foreach ($broken as $p) {
            $this->assertNotSame([], self::termsLost([$p]), "rule 1 lets through {$p['id']}");
        }
        $fixed = [
            $pair('M:php:admin.paypal', 'admin.paypal', 'PayPal', 'PayPal'),
            $pair('M:json:Agent ID', 'Agent ID', 'Agent ID', 'ID الوكيل'),
            $pair('M:json:Sender UID or Shipping Agency ID', 'Sender UID or Shipping Agency ID', 'Sender UID or Shipping Agency ID', 'UID المرسل أو ID وكالة الشحن'),
            $pair('M:php:admin.success_url', 'admin.success_url', 'Success URL', 'Success URL'),
            $pair('M:php:feature.description', 'feature.description', 'Users buy coins with a webhook.', 'المستخدم بيشتري كوين بـwebhook موقّع.'),
            $pair('M:json:Coins given for this amount', 'Coins given for this amount', 'Coins given for this amount', 'الكوينز المقابلة لهذا العدد'),
            $pair('M:json:The invoice link was not created.', 'The invoice link was not created.', 'The invoice link was not created.', 'لم يتم إنشاء رابط الفاتورة.'),
        ];
        $this->assertSame([], self::termsLost($fixed));

        // rule 2: the spellings, and the words that only contain the letters
        foreach (['باي بال' => 'PayPal', 'سترايب' => 'Stripe', 'جوجل باي' => 'Google', 'أو باي' => 'OPay', 'كاش فري' => 'Cashfree', 'كودا باي' => 'Codapay', 'أندرويد' => 'Android', 'ويب هوك' => 'Webhook', 'السيرفر بيبعت التوكن' => 'Token', 'معرف المالك' => 'ID', 'معرّف الدفع' => 'ID', 'آبل' => 'Apple', 'هواوي' => 'Huawei'] as $text => $term) {
            $this->assertContains($term, self::spelled($text), "rule 2 lets through {$text}");
        }
        foreach (['الكوينز المقابلة لهذا العدد', 'لم يتم إنشاء رابط الفاتورة', 'PayPal', 'Google Play', 'معرفة الغرفة', 'ID المستلم'] as $text) {
            $this->assertSame([], self::spelled($text), "rule 2 stops {$text}");
        }

        // rule 3: a field label that is translated, and the ones that are not
        $this->assertNotSame([], self::fieldLabels([$pair('M:php:admin.ipn_url', 'admin.ipn_url', 'IPN URL', 'رابط الـIPN')]));
        $this->assertNotSame([], self::fieldLabels([$pair('M:php:admin.api_key', 'admin.api_key', 'API Key', 'مفتاح الـAPI')]));
        $this->assertNotSame([], self::fieldLabels([$pair('M:json:server_secret', 'server_secret', 'Server Secret', 'سر الخادم')]));
        $this->assertSame([], self::fieldLabels([$pair('M:php:admin.api_key', 'admin.api_key', 'API Key', 'API Key')]));
        $this->assertSame([], self::fieldLabels([$pair('M:php:admin.currency', 'admin.currency', 'Currency', 'العملة')]));
        $this->assertSame([], self::fieldLabels([$pair('M:php:admin.stripe_test_key_rejected', 'admin.stripe_test_key_rejected', 'A Stripe test key (sk_test_) is refused on production. Use the live key.', 'مفتاح Stripe التجريبي (sk_test_) مرفوض على الإنتاج. استخدم المفتاح الحي.')]));
    }
}
