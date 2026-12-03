<?php

namespace Tests\Feature\Api;

use Tests\TestCase;

/**
 * resources/lang/ar/validation.php had an empty 'attributes', so every API validation message named its field the way the app sends
 * it: "حقل password مطلوب." The message is shown as it comes, so the sentence was half Arabic and half a field name.
 */
class ValidationMessagesNameTheirFieldInArabicTest extends TestCase
{
    private function refusedSignUp(string $locale): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders(['X-localization' => $locale, 'X-Device-Token' => 'dev-qa-validation'])
            ->postJson('/api/auth/email/register', []);
    }

    public function test_an_arabic_sign_up_that_forgot_both_fields_names_them_in_arabic(): void
    {
        $res = $this->refusedSignUp('ar');

        $res->assertStatus(422);
        $this->assertStringContainsString('البريد الإلكتروني', (string) $res->json('message'));
        // the sentences, not the field names that key them
        $sentences = collect($res->json('fields'))->flatten()->implode(' ');
        $this->assertStringContainsString('كلمة المرور', $sentences);
        $this->assertDoesNotMatchRegularExpression('/\b(email|password)\b/', $sentences . ' ' . $res->json('message'), 'a field name was left in the Arabic sentence: ' . $sentences);
    }

    public function test_the_english_sentence_is_unchanged(): void
    {
        $res = $this->refusedSignUp('en');

        $res->assertStatus(422);
        $this->assertStringContainsString('email', (string) $res->json('message'));
    }

    public function test_the_arabic_names_cover_the_fields_the_app_sends_at_sign_up_and_in_the_first_info_screen(): void
    {
        $attributes = (array) (include resource_path('lang/ar/validation.php'))['attributes'];

        foreach (['email', 'password', 'password_confirmation', 'name', 'avatar', 'birthday', 'gender', 'country', 'country_id', 'phone', 'code'] as $field) {
            $this->assertNotSame('', trim((string) ($attributes[$field] ?? '')), "no Arabic name for '{$field}'");
            $this->assertDoesNotMatchRegularExpression('/[A-Za-z]/', (string) $attributes[$field], "'{$field}' is named with Latin letters");
        }
    }
}
