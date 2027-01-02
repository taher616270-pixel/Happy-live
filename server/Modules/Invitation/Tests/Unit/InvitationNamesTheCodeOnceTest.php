<?php

namespace Modules\Invitation\Tests\Unit;

use App\Support\I18n\Glossary;
use PHPUnit\Framework\TestCase;

/**
 * One name per concept (docs/GLOSSARY.md). The owner calls it «كود الدعوة», and so do the sentences the server sends. The app's own bundle
 * (Resources/i18n/app) and a few texts of the panel called the same thing «رمز الدعوة», «أدخل الرمز»: a person met two names for one thing
 * on one screen. The glossary has no entry that says otherwise, so the feature's Arabic uses the owner's word everywhere it is read: the
 * panel's texts (Resources/lang) and the app's (Resources/i18n/app).
 *
 * @group i18n
 */
class InvitationNamesTheCodeOnceTest extends TestCase
{
    private static function resources(): string
    {
        return dirname(__DIR__, 2) . '/Resources';
    }

    /** @return array<string, string> every Arabic text the feature owns, by where it lives */
    private static function arabic(): array
    {
        $texts = Glossary::textsOf(self::resources() . '/lang', 'ar');
        foreach ((array) json_decode((string) file_get_contents(self::resources() . '/i18n/app/ar.json'), true) as $key => $text) {
            is_string($text) && $texts["app:{$key}"] = $text;
        }

        return $texts;
    }

    public function test_no_arabic_text_of_the_feature_calls_the_code_ramz(): void
    {
        $texts = self::arabic();
        $says = array_keys(array_filter($texts, fn (string $text) => str_contains($text, 'رمز')));

        $this->assertGreaterThan(80, count($texts), 'the panel texts and the app bundle were read');
        $this->assertSame([], $says, 'texts that call the code «رمز» (the word is «كود»): ' . implode(', ', $says));
    }

    public function test_the_feature_and_its_sentences_name_it_the_same_way(): void
    {
        $texts = self::arabic();

        $this->assertSame('كود الدعوة', $texts['feature.name']);
        $this->assertSame('كود الدعوة', $texts['app:Invitation Code']);
        $this->assertSame('كود الدعوة', $texts['ar.json:Invitation Code']);
        $this->assertStringContainsString('كود الدعوة', $texts['invitation.success']);
        $this->assertStringContainsString('كود الدعوة', $texts['dashboard.confirm_enable_invite_code']);
    }
}
