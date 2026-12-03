<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use App\Support\ContactInfo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 2026_11_11_001000: the contact values that sat in `configs` (which no screen wrote) reach `settings` (what the Brand page writes) without
 * overwriting what is there; support_link is copied to a backup table and removed; the ban texts that said "submit a complaint from the app" and the two file
 * texts that said it are moved while they still hold the old default, and a text an admin wrote is left alone.
 */
class ContactInformationMovesToBrandSettingsTest extends TestCase
{
    use DatabaseTransactions;

    private const OLD_EN = "You can't sign in to {app} for another {hours} hours. To object or complain, submit a complaint from the app.";

    private const NEW_EN = "You can't sign in to {app} for another {hours} hours. To object, contact customer service.";

    private const OLD_AR = 'لن تستطيع الدخول إلى {app} إلا بعد {hours} ساعة. للاعتراض أو الشكوى قدّم شكوى من التطبيق.';

    private const NEW_AR = 'لن تستطيع الدخول إلى {app} إلا بعد {hours} ساعة. للاعتراض تواصل مع خدمة العملاء.';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['support_email', 'support_phone', 'support_whatsapp', 'support_link'] as $key) {
            DB::table('settings')->where('key', $key)->delete();
            DB::table('configs')->where('name', $key)->delete();
        }
        Cache::flush();
    }

    private function migration(): object
    {
        return require base_path('database/migrations/2026_11_11_001000_contact_information_moves_to_brand_settings.php');
    }

    private function config(string $name, string $value): void
    {
        DB::table('configs')->insert(['name' => $name, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function setting(string $key, string $value): void
    {
        DB::table('settings')->insert(['key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_value_that_sat_in_configs_reaches_settings_and_one_already_in_settings_is_kept(): void
    {
        $this->config('support_email', 'old@example.com');
        $this->config('support_whatsapp', '+201000000001');
        $this->setting('support_whatsapp', '+201999999999');

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame('old@example.com', DB::table('settings')->where('key', 'support_email')->value('value'));
        $this->assertSame(1, DB::table('settings')->where('key', 'support_email')->count(), 'a second run adds nothing');
        $this->assertSame('+201999999999', DB::table('settings')->where('key', 'support_whatsapp')->value('value'), 'what the admin saved wins');
        $this->assertSame('old@example.com', DB::table('configs')->where('name', 'support_email')->value('value'), 'configs is not touched');
    }

    public function test_a_value_of_configs_that_is_not_an_email_or_a_number_is_not_copied_and_is_kept_in_the_backup(): void
    {
        $this->config('support_email', 'a?bcc=x@evil.com');
        $this->config('support_whatsapp', 'javascript:alert(1)');

        $this->migration()->up();

        $this->assertSame(0, DB::table('settings')->where('key', 'support_email')->count());
        $this->assertSame(0, DB::table('settings')->where('key', 'support_whatsapp')->count());
        $saved = DB::table('removed_support_link_backup')->where('source', 'configs-rejected')->get(['name', 'value'])->map(fn ($r) => $r->name . '=' . $r->value)->all();
        $this->assertContains('support_email=a?bcc=x@evil.com', $saved);
        $this->assertContains('support_whatsapp=javascript:alert(1)', $saved);
        DB::table('removed_support_link_backup')->delete();
    }

    /** @return array<string, array{0: string, 1: string}> key, value */
    public static function valuesToJudge(): array
    {
        $values = [
            'a plain email' => ['support_email', 'help@example.com'],
            'an email with a plus tag' => ['support_email', 'help+vip@example.co.uk'],
            'an email with ?' => ['support_email', 'a?bcc=x@evil.com'],
            'an email with %' => ['support_email', 'a%40b.com'],
            'an email with a space' => ['support_email', 'a b@example.com'],
            'an email without a dot in the domain' => ['support_email', 'a@localhost'],
            'an email local part of 65 characters' => ['support_email', str_repeat('a', 65) . '@example.com'],
        ];
        foreach (['support_phone', 'support_whatsapp'] as $key) {
            foreach ([
                'a number with +' => '+201001234567',
                'a number without +' => '201001234567',
                'a number with spaces, brackets and dashes' => '+20 (100) 123-4567',
                'the shortest number (6)' => '123456',
                'a number of 5' => '12345',
                'a number of 4' => '1234',
                'the longest number (25)' => str_repeat('1', 25),
                'a number of 26' => str_repeat('1', 26),
                'a + of 26' => '+' . str_repeat('1', 26),
                'a semicolon' => '1234567;ext=1',
                'a comma' => '+201001234567,1',
                'a hash' => '1234567#1',
                'javascript:' => 'javascript:alert(1)',
                'a link' => 'https://wa.me/201001234567',
                'a + in the middle' => '2010+01234567',
                'two +' => '++201001234567',
                'a new line inside' => "+2010\n01234567",
            ] as $label => $value) {
                $values[$key . ': ' . $label] = [$key, $value];
            }
        }

        return $values;
    }

    /** the migration writes the rules of ContactInfo out (it may not call application code): the two must never drift apart */
    #[DataProvider('valuesToJudge')]
    public function test_the_rule_written_in_the_migration_is_the_rule_of_contact_info(string $key, string $value): void
    {
        $migration = $this->migration();
        $method = new \ReflectionMethod($migration, 'valid');
        $method->setAccessible(true);

        $this->assertSame(ContactInfo::valid($key, $value), $method->invoke($migration, $key, $value), $key . ' ' . json_encode($value));
    }

    public function test_the_values_the_two_rules_are_compared_on_hold_both_answers(): void
    {
        $answers = [];
        foreach (self::valuesToJudge() as [$key, $value]) {
            $answers[ContactInfo::valid($key, $value) ? 'valid' : 'refused'] = true;
        }

        $this->assertSame(['refused', 'valid'], collect($answers)->keys()->sort()->values()->all());
    }

    public function test_a_blank_setting_takes_the_value_of_configs(): void
    {
        $this->config('support_email', 'old@example.com');
        $this->setting('support_email', '  ');

        $this->migration()->up();

        $this->assertSame('old@example.com', DB::table('settings')->where('key', 'support_email')->value('value'));
    }

    public function test_support_link_is_backed_up_from_both_tables_and_then_removed(): void
    {
        $this->config('support_link', 'https://example.com/from-configs');
        $this->setting('support_link', 'https://example.com/from-settings');

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame(0, DB::table('settings')->where('key', 'support_link')->count());
        $this->assertSame(0, DB::table('configs')->where('name', 'support_link')->count());
        $saved = DB::table('removed_support_link_backup')->orderBy('id')->get(['source', 'value'])->map(fn ($r) => $r->source . '=' . $r->value)->all();
        $this->assertContains('settings=https://example.com/from-settings', $saved);
        $this->assertContains('configs=https://example.com/from-configs', $saved);
        DB::table('removed_support_link_backup')->delete();
    }

    public function test_the_ban_templates_take_the_new_text_only_while_they_hold_the_old_default(): void
    {
        if (! Schema::hasColumn('notification_templates', 'email_body')) {
            $this->markTestSkipped('this database has no e-mail text on the templates');
        }
        $row = fn (string $key, string $body, string $emailBody) => DB::table('notification_templates')->insertGetId([
            'key' => $key, 'audience' => 'user', 'channels' => 'in_app', 'title' => 'T', 'body' => $body, 'email_body' => $emailBody, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('notification_templates')->whereIn('key', ['account_banned', 'account_banned_permanent'])->delete();
        $untouched = $row('account_banned', self::OLD_EN, self::OLD_EN);
        $edited = $row('account_banned_permanent', 'Written by the admin', 'Written by the admin too');

        $this->migration()->up();

        $this->assertSame(self::NEW_EN, DB::table('notification_templates')->where('id', $untouched)->value('body'));
        $this->assertSame(self::NEW_EN, DB::table('notification_templates')->where('id', $untouched)->value('email_body'));
        $this->assertSame('Written by the admin', DB::table('notification_templates')->where('id', $edited)->value('body'));
        $this->assertSame('Written by the admin too', DB::table('notification_templates')->where('id', $edited)->value('email_body'));
    }

    public function test_the_arabic_translation_of_a_ban_template_follows_and_an_edited_one_does_not(): void
    {
        if (! Schema::hasColumn('notification_templates', 'email_body')) {
            $this->markTestSkipped('this database has no e-mail text on the templates');
        }
        DB::table('notification_templates')->whereIn('key', ['account_banned', 'account_banned_permanent'])->delete();
        $id = DB::table('notification_templates')->insertGetId([
            'key' => 'account_banned', 'audience' => 'user', 'channels' => 'in_app', 'title' => 'T', 'body' => self::OLD_EN, 'email_body' => self::OLD_EN, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $keyIds = [];
        foreach (['body', 'email_body'] as $field) {
            $text = 'content.notification_templates.' . $id . '.' . $field;
            $keyIds[$field] = DB::table('translation_keys')->insertGetId([
                'kind' => 2, 'source' => 4, 'key_text' => $text, 'key_hash' => sha1('||' . $text), 'ref_table' => 'notification_templates', 'ref_id' => $id, 'ref_field' => $field,
                'source_text' => self::OLD_EN, 'source_hash' => sha1(self::OLD_EN), 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $value = fn (int $keyId, string $text) => DB::table('translation_values')->insert([
            'key_id' => $keyId, 'language_code' => 'ar', 'text' => $text, 'origin' => 1, 'reviewed' => 1, 'quarantined' => 0, 'source_hash' => sha1(self::OLD_EN), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $value($keyIds['body'], self::OLD_AR);
        $value($keyIds['email_body'], 'نص كتبه المدير');

        $this->migration()->up();

        $this->assertSame(self::NEW_AR, DB::table('translation_values')->where('key_id', $keyIds['body'])->where('language_code', 'ar')->value('text'));
        $this->assertSame('نص كتبه المدير', DB::table('translation_values')->where('key_id', $keyIds['email_body'])->where('language_code', 'ar')->value('text'));
        $this->assertSame(self::NEW_EN, DB::table('translation_keys')->where('id', $keyIds['body'])->value('source_text'), 'the key follows the column');
    }

    public function test_the_two_file_texts_follow_their_files_and_an_admin_text_does_not(): void
    {
        $ids = [];
        foreach ([['api', 'ban_contact_support'], [null, 'notification_sample.support']] as [$group, $key]) {
            $found = DB::table('translation_keys')->where('kind', 1)->whereNull('namespace')->where('key_text', $key)
                ->where(fn ($q) => $group === null ? $q->whereNull('group_name') : $q->where('group_name', $group))->value('id');
            $ids[$key] = $found ?? DB::table('translation_keys')->insertGetId([
                'kind' => 1, 'source' => 1, 'namespace' => null, 'group_name' => $group, 'key_text' => $key, 'key_hash' => sha1(($group ?? '') . '|' . $key . uniqid()),
                'status' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $set = function (int $keyId, string $language, string $text) {
            DB::table('translation_values')->where('key_id', $keyId)->where('language_code', $language)->delete();
            DB::table('translation_values')->insert(['key_id' => $keyId, 'language_code' => $language, 'text' => $text, 'origin' => 1, 'reviewed' => 1, 'quarantined' => 0, 'created_at' => now(), 'updated_at' => now()]);
        };
        $set($ids['ban_contact_support'], 'en', 'Please submit a complaint from the app.');
        $set($ids['ban_contact_support'], 'ar', 'نص كتبه المدير');
        $set($ids['notification_sample.support'], 'en', 'us through a complaint from the app');

        $this->migration()->up();

        $text = fn (string $key, string $language) => DB::table('translation_values')->where('key_id', $ids[$key])->where('language_code', $language)->value('text');
        $this->assertSame('Please contact customer service.', $text('ban_contact_support', 'en'));
        $this->assertSame('نص كتبه المدير', $text('ban_contact_support', 'ar'), 'an edited text is left');
        $this->assertSame('customer service', $text('notification_sample.support', 'en'));
    }
}
