<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use PHPUnit\Framework\TestCase;

/** The identity-attribute plumbing of the base is neutral: it names no room, no stream project and no feature. A feature plugs in through the two interfaces. */
final class IdentityAttributesBaseNamesNoFeatureTest extends TestCase
{
    private const FILES = [
        'app/Contracts/IdentityAttributeSource.php',
        'app/Contracts/IdentityAttributeSink.php',
        'app/Support/IdentityAttributes.php',
        'app/Jobs/PushIdentityAttributesJob.php',
    ];

    public function test_no_file_names_a_room_a_live_stream_a_module_or_a_feature(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (self::FILES as $file) {
            $code = (string) file_get_contents($root . '/' . $file);
            // the words are matched in code and docblocks alike: a comment that names a feature is how the next line comes to
            $this->assertSame(0, preg_match('/\b(room|rooms|live|voiceroom|vip|badge|levels?|frame|mall|bag|agency)\b|Module[s]\\\\/i', $this->withoutTheEngineAnswerKey($code), $m), $file . ' names ' . ($m[0] ?? ''));
        }
    }

    public function test_the_send_switch_is_on_the_settings_page_posts_off_and_is_translated(): void
    {
        $root = dirname(__DIR__, 3);
        $view = (string) file_get_contents($root . '/resources/views/admin/settings/app_versions.blade.php');
        $this->assertStringContainsString('<input type="hidden" name="identity_attributes_send" value="0">', $view);
        $this->assertStringContainsString('name="identity_attributes_send"', $view);
        foreach (['en', 'ar'] as $lang) {
            $json = json_decode((string) file_get_contents($root . "/resources/lang/{$lang}.json"), true, 512, JSON_THROW_ON_ERROR);
            foreach (['Identity in the stream token', 'Send the identity of each user to the stream'] as $text) {
                $this->assertArrayHasKey($text, $json, "{$lang}.json lacks '{$text}'");
            }
        }
    }

    /** `rooms` is the field the engine answers with (sessions reached), not a feature */
    private function withoutTheEngineAnswerKey(string $code): string
    {
        return str_replace(["'rooms'", '"rooms"', "('rooms' =>", '"reached 0 sessions"'], '', $code);
    }
}
