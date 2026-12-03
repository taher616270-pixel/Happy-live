<?php

declare(strict_types=1);

namespace Tests\Unit\I18n;

use PHPUnit\Framework\TestCase;

/**
 * The owner-bar audit (2026-11-04) found StringManager.pickImage ("sorry you have to pick image") read by no screen of the app, and its text shipped in the
 * app's key list and Arabic file for every buyer. The app deletes the constant; the text goes from the server files here. Its two neighbours the audit
 * named with it (the phone-validator and report-details texts) are read by live screens and stay.
 */
final class DeadAppTextIsNotShippedTest extends TestCase
{
    private const DEAD = 'sorry you have to pick image';

    public function test_the_dead_text_is_in_no_shipped_app_text_file(): void
    {
        $dir = dirname(__DIR__, 3) . '/database/i18n/app';

        foreach (['keys.json', 'ar.json'] as $file) {
            $this->assertFileExists("{$dir}/{$file}");
            $this->assertStringNotContainsString('"' . self::DEAD . '"', (string) file_get_contents("{$dir}/{$file}"), $file);
        }
    }

    public function test_the_files_still_ship_the_texts_the_live_screens_read(): void
    {
        $dir = dirname(__DIR__, 3) . '/database/i18n/app';
        $keys = json_decode((string) file_get_contents("{$dir}/keys.json"), true);

        $this->assertNotEmpty($keys, 'the key list is read: the absence above is not an empty file');
        $this->assertStringContainsString('"date"', (string) file_get_contents("{$dir}/ar.json"));
    }
}
