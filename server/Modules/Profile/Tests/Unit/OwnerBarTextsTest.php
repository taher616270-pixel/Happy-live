<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Unit;

use Illuminate\Support\Facades\App;
use Tests\TestCase;

/**
 * Wording a person or an admin reads that the first audit let pass because "the phone never shows it": the under-18 and the missing-birthday
 * refusals reach the birthday field as a 422 (the app shows the field's message), the animated-picture refusal named the old VIP name, and the
 * role editor lists the permissions of the profile in Arabic only when each carries its Arabic name.
 */
final class OwnerBarTextsTest extends TestCase
{
    private function profileFile(string $path): string
    {
        return dirname(__DIR__, 2).'/'.$path;
    }

    public function test_the_birthday_refusals_of_the_server_have_their_arabic_in_the_feature_lang_file(): void
    {
        $ar = json_decode((string) file_get_contents($this->profileFile('Resources/lang/ar.json')), true, 512, JSON_THROW_ON_ERROR);
        $en = json_decode((string) file_get_contents($this->profileFile('Resources/lang/en.json')), true, 512, JSON_THROW_ON_ERROR);

        foreach (['Please select your date of birth', "sorry you can't use this app because you are Under 18"] as $key) {
            $this->assertArrayHasKey($key, $ar, "no Arabic for: $key");
            $this->assertNotSame($key, $ar[$key], "the Arabic of '$key' is the key itself");
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $ar[$key]);
            $this->assertArrayHasKey($key, $en, "no English line for: $key");
        }
    }

    public function test_the_refusal_of_an_animated_picture_names_vip_and_not_the_old_name(): void
    {
        foreach (['ar', 'en'] as $lang) {
            $text = (include $this->profileFile("Resources/lang/$lang/api_responses.php"))['gifImage'];
            $this->assertStringContainsString('VIP', $text, "$lang: the refusal names the paid feature");
            $this->assertStringNotContainsString('Aristocracy', $text);
            $this->assertStringNotContainsString('ارستقراط', $text);
            $this->assertSame(trim($text), $text, "$lang: no stray space around the sentence");
        }
    }

    public function test_every_permission_the_profile_declares_has_its_arabic_name(): void
    {
        $feature = json_decode((string) file_get_contents($this->profileFile('feature.json')), true, 512, JSON_THROW_ON_ERROR);
        $permissions = $feature['slots']['panel_permissions'] ?? $feature['panel_permissions'] ?? [];
        $this->assertNotEmpty($permissions);

        $missing = [];
        foreach ($permissions as $permission) {
            if (trim((string) ($permission['name_ar'] ?? '')) === '') {
                $missing[] = $permission['key'] ?? '?';
            }
        }

        $this->assertSame([], $missing, 'permissions with no Arabic name in the role editor');
    }

    public function test_the_arabic_of_the_feature_calls_an_id_an_id(): void
    {
        $ar = (string) file_get_contents($this->profileFile('Resources/lang/ar.json'));

        $this->assertDoesNotMatchRegularExpression('/الآيدي|الايدي|آيدي|ايدي|المعرّف|المعرف|معرّف|معرف/u', $ar, 'one term: ID, as the glossary retires the others');
    }

    public function test_the_arabic_locale_returns_the_arabic_of_the_birthday_refusal(): void
    {
        $previous = App::getLocale();
        App::setLocale('ar');
        try {
            $this->assertSame('لا يمكن استخدام التطبيق لمن هم دون 18 عامًا.', __("sorry you can't use this app because you are Under 18"));
            $this->assertSame('الرجاء تحديد تاريخ ميلادك', __('Please select your date of birth'));
        } finally {
            App::setLocale($previous);
        }
    }
}
