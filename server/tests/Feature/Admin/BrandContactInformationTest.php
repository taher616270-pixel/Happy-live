<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Services\BanGuard;
use App\Support\ContactInfo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Settings > Brand > Contact information: an e-mail, a phone and a WhatsApp number the admin writes, each optional. They are what a banned user is
 * given to reach customer service and what the app website prints; ContactInfo is the one place that reads them.
 */
class BrandContactInformationTest extends TestCase
{
    use DatabaseTransactions, ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        foreach (ContactInfo::KEYS as $key) {
            DB::table('settings')->where('key', $key)->delete();
            Cache::forget($key);
            Cache::forget($key . ':absent');
        }
        Cache::forget('all_settings');
    }

    private function admin(): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-contact-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function save(array $fields): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin(), 'admin')->post('/admin/app-settings/update', ['app_title' => 'QA Brand'] + $fields);
    }

    private function stored(string $key): ?string
    {
        $value = DB::table('settings')->where('key', $key)->value('value');

        return $value === null ? null : (string) $value;
    }

    public function test_the_brand_page_shows_the_three_fields_and_what_is_stored(): void
    {
        DB::table('settings')->insert(['key' => 'support_email', 'value' => 'help@example.com', 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('all_settings');

        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/settings')->assertOk()->getContent();

        foreach (['support_email', 'support_phone', 'support_whatsapp'] as $name) {
            $this->assertStringContainsString('name="' . $name . '"', $html);
        }
        $this->assertStringContainsString('value="help@example.com"', $html);
        $this->assertStringNotContainsString('name="support_link"', $html);
    }

    public function test_the_three_values_are_saved_from_the_brand_page_and_read_by_contact_info(): void
    {
        $this->save(['support_email' => '  help@example.com ', 'support_phone' => '+20 100 123 4567', 'support_whatsapp' => '+201001234567'])->assertRedirect();

        $this->assertSame('help@example.com', $this->stored('support_email'), 'trimmed');
        $this->assertSame(['email' => 'help@example.com', 'phone' => '+20 100 123 4567', 'whatsapp' => '+201001234567'], ContactInfo::all());
    }

    public function test_every_field_is_optional_and_a_blank_reads_as_not_set(): void
    {
        $this->save(['support_email' => '', 'support_phone' => '', 'support_whatsapp' => ''])->assertRedirect();

        $this->assertSame(['email' => null, 'phone' => null, 'whatsapp' => null], ContactInfo::all());
    }

    public function test_a_wrong_email_or_number_is_refused_and_nothing_of_the_post_is_written(): void
    {
        foreach ([
            ['support_email' => 'not-an-email'],
            ['support_email' => 'a?bcc=x@y.com'],
            ['support_phone' => 'call me'],
            ['support_phone' => '12'],
            ['support_whatsapp' => 'https://wa.me/20100'],
            ['support_whatsapp' => ['+201001234567']],
        ] as $bad) {
            $this->save($bad + ['support_phone' => '+201000000009'])->assertRedirect();
        }

        $this->assertNull($this->stored('support_email'));
        $this->assertNull($this->stored('support_whatsapp'));
        $this->assertNull($this->stored('support_phone'), 'a refused post writes none of its fields');
    }

    /** @return array<string, array{0: string}> */
    public static function hostileNumbers(): array
    {
        return [
            'a semicolon (a tel: parameter)' => ['1234567;ext=1,2'],
            'a comma (a pause)' => ['+201001234567,1'],
            'a hash' => ['1234567#1'],
            'javascript:' => ['javascript:alert(1)'],
            'a link' => ['https://wa.me/201001234567'],
            'letters' => ['0100CALLME'],
            'a new line inside' => ["+2010
01234567"],
            'too short' => ['12345'],
            'longer than 25 characters' => [str_repeat('1', 26)],
            'longer than 25 characters with a +' => ['+' . str_repeat('1', 26)],
        ];
    }

    #[DataProvider('hostileNumbers')]
    public function test_a_phone_or_whatsapp_that_is_not_a_plain_number_is_refused_on_write(string $bad): void
    {
        foreach (['support_phone', 'support_whatsapp'] as $key) {
            $this->save([$key => $bad])->assertRedirect();
            $this->assertNull($this->stored($key), "{$key}: " . json_encode($bad) . ' was written');
        }
    }

    #[DataProvider('hostileNumbers')]
    public function test_a_phone_or_whatsapp_that_is_not_a_plain_number_is_never_read_even_when_it_sits_in_settings(string $bad): void
    {
        foreach (['support_phone', 'support_whatsapp'] as $key) {
            DB::table('settings')->where('key', $key)->delete();
            DB::table('settings')->insert(['key' => $key, 'value' => $bad, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::flush();

        $this->assertNull(ContactInfo::phone());
        $this->assertNull(ContactInfo::whatsapp());
        $support = BanGuard::payload(['type' => 'normal', 'expires_at_iso' => null, 'description' => ['en' => 'x']])['support'];
        $this->assertNull($support['phone']);
        $this->assertNull($support['whatsapp']);
    }

    public function test_an_email_that_is_not_a_plain_address_is_never_read_even_when_it_sits_in_settings(): void
    {
        foreach (['a?bcc=x@evil.com', 'a@b.co?subject=x', 'not an email', "a@b.com
Bcc: x@y.com", 'a%40b.com'] as $bad) {
            DB::table('settings')->where('key', 'support_email')->delete();
            DB::table('settings')->insert(['key' => 'support_email', 'value' => $bad, 'created_at' => now(), 'updated_at' => now()]);
            Cache::flush();

            $this->assertNull(ContactInfo::email(), json_encode($bad));
            $this->assertNull(BanGuard::payload(['type' => 'normal', 'expires_at_iso' => null, 'description' => ['en' => 'x']])['support']['email']);
        }
    }

    public function test_the_other_generic_writer_judges_the_same_fields(): void
    {
        $this->actingAs($this->admin(), 'admin')->post('/admin/app-config/update', ['support_email' => 'bad'])->assertRedirect();
        $this->assertNull($this->stored('support_email'));

        $this->actingAs($this->admin(), 'admin')->post('/admin/app-config/update', ['support_email' => 'ok@example.com'])->assertRedirect();
        $this->assertSame('ok@example.com', $this->stored('support_email'));
    }

    public function test_a_ban_answer_carries_the_three_ways_and_no_link(): void
    {
        DB::table('settings')->insert([
            ['key' => 'support_email', 'value' => 'help@example.com', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'support_phone', 'value' => '+20 100 123 4567', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'support_whatsapp', 'value' => '+201001234567', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'support_link', 'value' => 'https://example.com/help', 'created_at' => now(), 'updated_at' => now()],
        ]);
        Cache::flush();

        $support = BanGuard::payload(['type' => 'normal', 'expires_at_iso' => null, 'description' => ['en' => 'x']])['support'];

        $this->assertSame('help@example.com', $support['email']);
        $this->assertSame('+20 100 123 4567', $support['phone']);
        $this->assertSame('+201001234567', $support['whatsapp']);
        $this->assertArrayNotHasKey('link', $support);
    }

    public function test_no_text_of_the_base_tells_a_person_to_submit_a_complaint(): void
    {
        $root = base_path();
        $files = [
            'resources/lang/en/api.php', 'resources/lang/ar/api.php', 'resources/lang/en.json', 'resources/lang/ar.json',
            'app/Services/Notifications/NotificationCatalog.php', 'app/Services/Notifications/Notifier.php', 'app/Services/BanGuard.php',
        ];
        foreach ($files as $file) {
            $this->assertDoesNotMatchRegularExpression('/submit a complaint|through a complaint|complaint from the app|شكوى من التطبيق|عبر شكوى/iu', (string) file_get_contents($root . '/' . $file), $file);
        }
        $this->assertSame('Please contact customer service.', trans('api.ban_contact_support', [], 'en'));
        $this->assertSame('يرجى التواصل مع خدمة العملاء.', trans('api.ban_contact_support', [], 'ar'));
    }
}
