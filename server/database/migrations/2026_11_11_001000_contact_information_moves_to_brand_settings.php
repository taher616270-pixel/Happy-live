<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Settings > Brand > Contact information (an e-mail, a phone, a WhatsApp number) is where customer service is reached from now on, and "submit a
     * complaint from the app" is gone from every text. Three things on a server that already runs:
     *  1. support_email and support_whatsapp were read from the `configs` table, which no screen wrote, while a post of the settings page wrote the
     *     `settings` table. A value that was set in `configs` is copied to `settings` when `settings` holds nothing for the key, and only when it is an
     *     email address / a number by the same rules the Brand page judges a post by; one that is not is not copied and is written to the backup table
     *     (source `configs-rejected`). `configs` is not touched.
     *  2. support_link has no screen and the ban answer no longer carries it. Its value (in either table) is first copied to `removed_support_link_backup`,
     *     then its rows are removed.
     *  3. The two ban notifications and their e-mails said to complain from the app. A row takes the new text only while it still holds the OLD DEFAULT exactly
     *     (byte for byte: the collation would call two spellings of an Arabic word the same), so a text an administrator wrote is not touched.
     *  4. The same rule for the two file texts that said it: api.ban_contact_support (the line added to a refusal of a banned user) and the sample value of
     *     {support} in the notification editor. The importer keeps what the database holds, so they are moved here while they hold the old default of the file.
     */
    private const BACKUP = 'removed_support_link_backup';

    private const OLD_EN_1 = "You can't sign in to {app} for another {hours} hours. To object or complain, submit a complaint from the app.";

    private const NEW_EN_1 = "You can't sign in to {app} for another {hours} hours. To object, contact customer service.";

    private const OLD_EN_2 = 'You can no longer sign in to {app}. To object or complain, submit a complaint from the app.';

    private const NEW_EN_2 = 'You can no longer sign in to {app}. To object, contact customer service.';

    private const OLD_AR_1 = 'لن تستطيع الدخول إلى {app} إلا بعد {hours} ساعة. للاعتراض أو الشكوى قدّم شكوى من التطبيق.';

    private const NEW_AR_1 = 'لن تستطيع الدخول إلى {app} إلا بعد {hours} ساعة. للاعتراض تواصل مع خدمة العملاء.';

    private const OLD_AR_2 = 'لن تستطيع الدخول إلى {app} بعد الآن. للاعتراض أو الشكوى قدّم شكوى من التطبيق.';

    private const NEW_AR_2 = 'لن تستطيع الدخول إلى {app} بعد الآن. للاعتراض تواصل مع خدمة العملاء.';

    public function up(): void
    {
        $this->ensureBackupTable();
        $this->copyContactValues();
        $this->removeSupportLink();
        $this->rewriteBanTexts();
        $this->followTheFiles();
    }

    public function down(): void
    {
        // a value that moved or went is restored by hand from the backup table; the texts are the admin's to change back
    }

    private function copyContactValues(): void
    {
        if (! Schema::hasTable('configs') || ! Schema::hasTable('settings')) {
            return;
        }
        foreach (['support_email', 'support_whatsapp'] as $key) {
            $value = trim((string) DB::table('configs')->where('name', $key)->value('value'));
            if ($value === '') {
                continue;
            }
            if (! $this->valid($key, $value)) {
                DB::table(self::BACKUP)->insert(['source' => 'configs-rejected', 'name' => $key, 'value' => $value, 'created_at' => now()]);

                continue;
            }
            $held = DB::table('settings')->where('key', $key)->first();
            if ($held === null) {
                DB::table('settings')->insert(['key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
            } elseif (trim((string) $held->value) === '') {
                DB::table('settings')->where('id', $held->id)->update(['value' => $value, 'updated_at' => now()]);
            } else {
                continue;
            }
            $this->forgetSetting($key);
        }
    }

    /** the table exists on every server once this ran (empty when there was nothing to save), so what is in it never depends on the order of the data */
    private function ensureBackupTable(): void
    {
        if (! Schema::hasTable(self::BACKUP)) {
            Schema::create(self::BACKUP, function (Blueprint $table) {
                $table->id();
                $table->string('source', 20);
                $table->string('name', 100);
                $table->text('value');
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    /** the rules of App\Support\ContactInfo, written out here (a migration runs with nothing but the database) */
    private function valid(string $key, string $value): bool
    {
        if ($key === 'support_email') {
            return preg_match('/^[A-Za-z0-9._+-]{1,64}@[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)+$/D', $value) === 1
                && filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
        }

        return preg_match('/^\+?[0-9][0-9 ()\-]{5,24}$/D', $value) === 1;
    }

    private function removeSupportLink(): void
    {
        $rows = [];
        if (Schema::hasTable('settings')) {
            foreach (DB::table('settings')->where('key', 'support_link')->get() as $row) {
                $rows[] = ['source' => 'settings', 'name' => 'support_link', 'value' => (string) $row->value];
            }
        }
        if (Schema::hasTable('configs')) {
            foreach (DB::table('configs')->where('name', 'support_link')->get() as $row) {
                $rows[] = ['source' => 'configs', 'name' => 'support_link', 'value' => (string) $row->value];
            }
        }
        if ($rows === []) {
            return;
        }
        foreach ($rows as $row) {
            DB::table(self::BACKUP)->insert($row + ['created_at' => now()]);
        }
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('key', 'support_link')->delete();
            $this->forgetSetting('support_link');
        }
        if (Schema::hasTable('configs')) {
            DB::table('configs')->where('name', 'support_link')->delete();
            Cache::forget('all_configs');
        }
    }

    private function forgetSetting(string $key): void
    {
        Cache::forget($key);
        Cache::forget($key . ':absent');
        Cache::forget('all_settings');
    }

    private function rewriteBanTexts(): void
    {
        if (! Schema::hasTable('notification_templates')) {
            return;
        }
        $changes = [
            'account_banned' => [self::OLD_EN_1 => self::NEW_EN_1, self::OLD_AR_1 => self::NEW_AR_1],
            'account_banned_permanent' => [self::OLD_EN_2 => self::NEW_EN_2, self::OLD_AR_2 => self::NEW_AR_2],
        ];
        $hasKeys = Schema::hasTable('translation_keys') && Schema::hasTable('translation_values');
        foreach ($changes as $templateKey => $map) {
            $row = DB::table('notification_templates')->where('key', $templateKey)->first();
            if ($row === null) {
                continue;
            }
            foreach (['body', 'email_body'] as $field) {
                if (! Schema::hasColumn('notification_templates', $field)) {
                    continue;
                }
                foreach ($map as $old => $new) {
                    // the column holds the text of the default language
                    $done = DB::table('notification_templates')->where('id', $row->id)->whereRaw('BINARY `' . $field . '` = ?', [$old])->update([$field => $new, 'updated_at' => now()]);
                    if ($done > 0 && $hasKeys) {
                        $this->followSource((int) $row->id, $field, $new);
                    }
                    // the other languages are translations of that row
                    if ($hasKeys) {
                        $this->replaceTranslation((int) $row->id, $field, $old, $new);
                    }
                }
            }
        }
    }

    /** [group (null = the json file), key, language, the old default, the new text] */
    private const FILE_TEXTS = [
        ['api', 'ban_contact_support', 'en', 'Please submit a complaint from the app.', 'Please contact customer service.'],
        ['api', 'ban_contact_support', 'ar', 'يرجى تقديم شكوى من التطبيق.', 'يرجى التواصل مع خدمة العملاء.'],
        [null, 'notification_sample.support', 'en', 'us through a complaint from the app', 'customer service'],
        [null, 'notification_sample.support', 'ar', 'تواصل معنا عبر شكوى من التطبيق', 'خدمة العملاء'],
    ];

    private function followTheFiles(): void
    {
        if (! Schema::hasTable('translation_keys') || ! Schema::hasTable('translation_values')) {
            return;
        }
        foreach (self::FILE_TEXTS as [$group, $key, $language, $old, $new]) {
            $ids = DB::table('translation_keys')->where('kind', 1)->whereNull('namespace')
                ->where(fn ($q) => $group === null ? $q->whereNull('group_name') : $q->where('group_name', $group))
                ->whereRaw('BINARY key_text = ?', [$key])->pluck('id')->all();
            if ($ids !== []) {
                DB::table('translation_values')->whereIn('key_id', $ids)->where('language_code', $language)->where('origin', 1)
                    ->whereRaw('BINARY `text` = ?', [$old])->update(['text' => $new, 'updated_at' => now()]);
            }
        }
    }

    /** the key of a content field carries the text its translations were made from: it follows the column */
    private function followSource(int $id, string $field, string $text): void
    {
        $hash = sha1('||content.notification_templates.' . $id . '.' . $field);
        DB::table('translation_keys')->where('kind', 2)->where('key_hash', $hash)
            ->update(['source_text' => $text, 'source_hash' => sha1($this->normalize($text)), 'updated_at' => now()]);
    }

    private function replaceTranslation(int $id, string $field, string $old, string $new): void
    {
        $key = DB::table('translation_keys')->where('kind', 2)->where('key_hash', sha1('||content.notification_templates.' . $id . '.' . $field))->first();
        if ($key === null) {
            return;
        }
        DB::table('translation_values')->where('key_id', $key->id)->where('origin', 1)->whereRaw('BINARY `text` = ?', [$old])
            ->update(['text' => $new, 'source_hash' => $key->source_hash, 'updated_at' => now()]);
    }

    /** line breaks to LF, trimmed, Unicode NFC (how the translation tables hash a text) */
    private function normalize(string $text): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));

        return class_exists(\Normalizer::class) ? (\Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text) : $text;
    }
};
