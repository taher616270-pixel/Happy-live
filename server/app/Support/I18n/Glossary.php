<?php

namespace App\Support\I18n;

/**
 * The glossary guard (docs/GLOSSARY.md): one name per concept, in every text a developer or an admin reads. A word the glossary
 * retired may not appear in a translation; the entry says which word replaces it. The base's own texts are held to it by
 * tests/Feature/I18n/GlossaryTest.php; a feature's texts (Modules/<slug>/Resources/lang) are checked by the same method.
 */
final class Glossary
{
    /** @var array<string, list<array{pattern:string, use:string, key?:string, key_skip?:string, strip?:string}>> lang => retired words (a regex without delimiters) and the word to use; a rule with `key` holds only the texts whose key matches it (minus `key_skip`), after `strip` is taken out of the text */
    public const RETIRED = [
        'ar' => [
            ['pattern' => 'الإيميل|الايميل|الأيميل', 'use' => 'البريد الإلكتروني'],
            ['pattern' => 'المعرّف(?! المميز)|المعرف(?! المميز)', 'use' => 'ID (the one exception: المعرّف المميز, the Special ID, owner 11-08)'],
            ['pattern' => '(?:ال)?عمل(?:ات|ة) (?:ال)?معدني(?:ة|ه)', 'use' => 'الكوينز (Coins, owner 11-08)'],
            ['pattern' => '(?:ال)?(?:نقاط|نقطة)', 'use' => 'الكوينز (a Coins text is not points, owner 11-08)', 'key' => 'coin', 'key_skip' => '\b(?:points?|xp|exp|experience)\b', 'strip' => '(?:ال)?(?:نقاط|نقطة)\s+(?:ال)?خبرة'],
            ['pattern' => 'مستخدمي الإدارة|مستخدمو الإدارة|لوحة الإدارة|اللوحة', 'use' => 'لوحة التحكم (مستخدمو لوحة التحكم)'],
            ['pattern' => 'الأدمن|الادمن|المشرف', 'use' => 'مستخدم لوحة التحكم'],
            ['pattern' => 'انشاء|الانشاء', 'use' => 'إنشاء'],
            ['pattern' => 'تذكرة|تذاكر|التذكرة|التذاكر', 'use' => 'شكوى'],
            ['pattern' => 'خاصية|الخاصية', 'use' => 'ميزة'],
            ['pattern' => 'ملحق|الملحق', 'use' => 'إضافة'],
            ['pattern' => 'الموبايل|الجوال|التليفون', 'use' => 'الهاتف'],
            ['pattern' => 'كلمة السر|الرقم السري', 'use' => 'كلمة المرور'],
            ['pattern' => 'ميزه|مقبوله', 'use' => 'ميزة / مقبولة'],
        ],
        'en' => [
            ['pattern' => '\bE-mail\b|\be-mail\b', 'use' => 'Email'],
            ['pattern' => '\bAdmin Users\b|\badmin users\b|\bBackoffice\b|\bAdmin panel\b|\bControl panel\b', 'use' => 'Panel users / Panel'],
            ['pattern' => '\bTickets?\b|\btickets?\b', 'use' => 'Complaint'],
            ['pattern' => '\bPlugins?\b|\bAddons?\b', 'use' => 'Add-on'],
            ['pattern' => '\bSign ?(in|out)\b|\bsign ?(in|out)\b', 'use' => 'Login / Logout'],
            ['pattern' => '\bFeatures? flags?\b', 'use' => 'Feature'],
        ],
    ];

    /**
     * Retired on 10-30 and held against the BASE only: a feature is brought to them in its own turn, so its `terminology` item (and
     * its signature) does not move until then. When a feature has been fixed it is held to these too: move the rule to RETIRED.
     *
     * @var array<string, list<array{pattern:string, use:string}>>
     */
    public const RETIRED_IN_BASE = [
        'ar' => [
            ['pattern' => 'الآيدي|الايدي|آيدي|ايدي|معرّف(?! المميز)|معرف(?! المميز)', 'use' => 'ID (the one exception: المعرّف المميز)'],
            ['pattern' => 'إيقاف (?:ال)?حساب|ايقاف (?:ال)?حساب|حسابك موقوف|إيقاف (?:ال)?جهاز|ايقاف (?:ال)?جهاز|انتهى إيقاف', 'use' => 'حظر الحساب / حظر الجهاز'],
            ['pattern' => 'محتوى الأدمن|محتوى الادمن|محتوى اللوحة', 'use' => 'محتوى لوحة التحكم'],
        ],
        'en' => [
            ['pattern' => 'Admin content|admin content', 'use' => 'Panel content'],
            ['pattern' => '(?:account|device) suspen(?:sion|ded)|Your account is suspended|Your suspension', 'use' => 'Account ban / Device ban'],
        ],
    ];

    /** the one place the Arabic "ID" may be written out (owner 11-08, "اي دي كلمة انجليزية"): the source "Special ID" is translated "المعرّف المميز" */
    public const SPECIAL_ID_SOURCE = '/(?<![A-Za-z0-9])Special IDs?(?![A-Za-z0-9])/u';
    public const SPECIAL_ID_ARABIC = '/المعرّ?ف المميز/u';

    /**
     * Words that are written in English in EVERY language, as the owner decided (10-30, 11-02). One list: the glossary guard, TranslationGuard (so
     * the importer, the sheet, the translate button and the panel editor refuse a text that lost one) and docs/GLOSSARY.md all read it, so none keeps
     * its own. A translator must leave each of these as it is.
     */
    public const KEEP = [
        'ID', 'UID', 'URL', 'URI', 'API', 'OTP', 'PIN', 'QR', 'PDF', 'CSV', 'IP', 'MAC', 'SMS', 'VIP', 'PK',
        'Token', 'Webhook', 'SDK', 'JSON', 'SMTP',
        'Firebase', 'Pusher', 'Google', 'Facebook', 'TikTok', 'Snapchat', 'Cloudflare', 'WhatsApp', 'FCM', 'Crashlytics', 'Android', 'iOS', 'App Keys',
        'Apple', 'Huawei', 'PayPal', 'Stripe', 'OPay', 'NowPayments', 'Twilio',
        'App Go', 'App Go Market', 'UTD', 'UTD Stream', 'UTD Games',
        'BD',   // the business-development role: a product term, English in every language (owner rule), with its plural "BDs"
    'Lv',   // the level chip ("Lv.6"): the owner's rule (11-15) keeps it English in every language, so the Arabic value is "Lv.{level}"
    ];

    /**
     * The technical terms among KEEP (not the product and provider names): the owner's rule (11-01) is that they are written in English in every
     * language, so a text whose English source holds one must hold it too in its translation. The base knows ID only; an add-on that adds its own term (its
     * number) passes it as `$extra` to translatedTerms and the guard holds it too.
     */
    public const KEEP_TECHNICAL = ['ID', 'UID', 'URL', 'URI', 'API', 'OTP', 'PIN', 'QR', 'PDF', 'CSV', 'IP', 'MAC', 'SMS', 'VIP', 'PK', 'Token', 'Webhook', 'SDK', 'JSON', 'SMTP'];

    /** KEEP words that are plain English words, not acronyms: matched in any letter case ("a token", "3 Tokens"); every term may carry a plural s ("IDs", "URLs") */
    private const KEEP_WORDS = ['Token', 'Webhook'];

    /**
     * What a person copies from another company's dashboard into a panel field (11-02, owner: "the user copying it must know what he is copying"):
     * the NAME of the field is written exactly as that company writes it, in every language, as a whole (not translated, not half translated); only the
     * help text under it is translated. A third-party settings label of the base is either here or in THIRD_PARTY_OWN_LABELS (the guard reads both),
     * so a provider field that is added with a translated name fails. Sources are the English texts of the labels.
     */
    public const KEEP_FIELD_NAMES = [
        'App ID', 'App Secret', 'Client ID', 'Client Key', 'Client Secret', 'Key', 'Secret', 'Cluster', 'Server Key', 'Project ID', 'Project Name', 'API Key', 'Sender ID',
        'Service Account JSON', 'Firebase Realtime Database URI',
        'SMTP host', 'SMTP port', 'SMTP username', 'SMTP password', 'Encryption',
        'Web', 'Android', 'iOS',
        'Android — API Key', 'Android — App ID', 'Android — Messaging Sender ID', 'Android — Project ID', 'Android — Storage Bucket',
        'iOS — API Key', 'iOS — App ID', 'iOS — Messaging Sender ID', 'iOS — Project ID', 'iOS — Storage Bucket',
        'Web — API Key', 'Web — App ID', 'Web — Messaging Sender ID', 'Web — Project ID', 'Web — Storage Bucket',
        'Web — Measurement ID', 'Web — Push key (VAPID)',
    ];

    /**
     * The labels of the base's third-party settings that are the app's own wording (not copied from a provider), so they are translated.
     * The guard (GlossaryTest) refuses a label of those views that is in neither list.
     */
    public const THIRD_PARTY_OWN_LABELS = [
        'Third Party Settings', 'Notification Settings', 'Firebase App (Crashlytics)', 'Notification provider', 'User ID', 'Default Notification Image (optional)',
        'Email Settings', 'Mail driver', 'From address', 'From name', 'Send it to',
        'Confirm the email with an OTP code sent to it on sign-up',
        'Set up Pusher', 'Encryption master key',
    ];

    /** @return list<string> the KEEP terms that the source holds (whole words) and the text does not */
    public static function termsLost(string $source, string $text, array $extra = []): array
    {
        $lost = [];
        if (preg_match(self::SPECIAL_ID_ARABIC, $text) === 1) {
            $source = (string) preg_replace(self::SPECIAL_ID_SOURCE, '', $source);
        }
        foreach (array_merge(self::KEEP, $extra) as $term) {
            $re = self::termPattern($term);
            if (preg_match($re, $source) === 1 && preg_match($re, $text) !== 1) {
                $lost[] = $term;
            }
        }

        return $lost;
    }

    private static function termPattern(string $term): string
    {
        $q = preg_quote($term, '/');

        return in_array($term, self::KEEP_WORDS, true)
            ? '/(?<![A-Za-z0-9])' . $q . 's?(?![A-Za-z0-9])/iu'
            : '/(?<![A-Za-z0-9])' . $q . 's?(?![A-Za-z0-9])/u';
    }

    /** true when the English source is the name of a field copied from a provider's dashboard: its translation must be the source itself */
    public static function isFieldName(string $source): bool
    {
        return in_array($source, self::KEEP_FIELD_NAMES, true);
    }

    /**
     * The guard "terms that are not translated": a lang JSON maps an English source text (the key) to its translation (the value); the entries
     * whose source holds a kept term (a whole word) and whose translation does not are returned, and so are the entries that are the name of a
     * provider field (KEEP_FIELD_NAMES) and are not written exactly as the source. Only entries with a source text are read.
     *
     * @param array<string, mixed> $texts source => translation
     * @param list<string> $extra terms an add-on adds to the list for its own texts
     * @return list<array{key:string, term:string, text:string}>
     */
    public static function translatedTerms(array $texts, array $extra = []): array
    {
        $out = [];
        foreach ($texts as $source => $text) {
            if (! is_string($text) || ! is_string($source)) {
                continue;
            }
            foreach (self::termsLost($source, $text, $extra) as $term) {
                $out[] = ['key' => $source, 'term' => $term, 'text' => mb_substr($text, 0, 80)];
            }
            if (self::isFieldName($source) && $text !== $source) {
                $out[] = ['key' => $source, 'term' => 'field name', 'text' => mb_substr($text, 0, 80)];
            }
        }

        return $out;
    }

    /** @return list<string> the KEEP terms a source text contains (whole words), for a translator to protect */
    public static function keptIn(string $source): array
    {
        $found = [];
        foreach (self::KEEP as $term) {
            if (preg_match(self::termPattern($term), $source) === 1) {
                $found[] = $term;
            }
        }

        return $found;
    }

    /**
     * @param array<string, mixed> $texts key => text (only strings are read)
     * @param bool $base true for the base's own texts: also the rules in RETIRED_IN_BASE
     * @return list<array{key:string, word:string, use:string, text:string}>
     */
    public static function violations(array $texts, string $lang, bool $base = false): array
    {
        $out = [];
        $rules = array_merge(self::RETIRED[$lang] ?? [], $base ? (self::RETIRED_IN_BASE[$lang] ?? []) : []);
        foreach ($texts as $key => $text) {
            if (! is_string($text)) {
                continue;
            }
            foreach ($rules as $rule) {
                $subject = $text;
                if (isset($rule['key'])) {
                    $k = (string) $key;
                    if (preg_match('/' . $rule['key'] . '/iu', $k) !== 1 || preg_match('/' . $rule['key_skip'] . '/iu', $k) === 1) {
                        continue;
                    }
                    $subject = (string) preg_replace('/' . $rule['strip'] . '/u', '', $text);
                }
                if (preg_match('/' . $rule['pattern'] . '/u', $subject, $m) === 1) {
                    $out[] = ['key' => (string) $key, 'word' => $m[0], 'use' => $rule['use'], 'text' => mb_substr($text, 0, 80)];
                }
            }
        }

        return $out;
    }

    /**
     * The texts of one lang folder pair as key => text: <dir>/<lang>.json and the flattened <dir>/<lang>/*.php.
     *
     * @return array<string, string>
     */
    public static function textsOf(string $langDir, string $lang): array
    {
        $texts = [];
        $json = $langDir . '/' . $lang . '.json';
        if (is_file($json)) {
            foreach ((array) json_decode((string) file_get_contents($json), true) as $k => $v) {
                is_string($v) && $texts["{$lang}.json:{$k}"] = $v;
            }
        }
        foreach (glob($langDir . '/' . $lang . '/*.php') ?: [] as $file) {
            self::flatten((array) include $file, basename($file, '.php') . '.', $texts);
        }

        return $texts;
    }

    /** @param array<string, string> $out */
    private static function flatten(array $tree, string $prefix, array &$out): void
    {
        foreach ($tree as $k => $v) {
            is_array($v) ? self::flatten($v, $prefix . $k . '.', $out) : (is_string($v) && $out[$prefix . $k] = $v);
        }
    }
}
