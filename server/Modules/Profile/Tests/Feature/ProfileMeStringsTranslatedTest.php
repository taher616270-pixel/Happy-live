<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use PHPUnit\Framework\TestCase;

/**
 * The app reads its texts from each feature's Resources/i18n/app (the @app namespace), not from Resources/lang (the panel's). The looks of the "me" page
 * (lib/src/features/profile/me_looks/me_strings.dart) use the English text as the key: the profile has to carry the Arabic of every one of them itself, not
 * lean on another feature that happens to be installed, and no other feature may give the same key another meaning ("Check" is the check-in of the daily prize:
 * the wallet button read it).
 */
final class ProfileMeStringsTranslatedTest extends TestCase
{
    /** what me_strings.dart holds, written here so the test judges the files even when the app checkout is not at hand */
    private const KEYS = [
        'Followers', 'Friends', 'Following', 'Visitors', 'My Coins', 'Invite friends', 'Agency', 'Wealth', 'Tasks', 'My Wallet', 'View wallet',
        'Become', 'Diamonds', 'Recharge coins', 'Become VIP', 'Activate', 'New', 'Recharge', 'Withdraw',
    ];

    private function ar(string $module): array
    {
        $file = dirname(__DIR__, 3) . "/{$module}/Resources/i18n/app/ar.json";

        return is_file($file) ? json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) : [];
    }

    public function test_the_profile_gives_every_text_of_the_me_page_looks_its_own_arabic_in_the_app_namespace(): void
    {
        $ar = $this->ar('Profile');
        foreach (self::KEYS as $key) {
            $this->assertIsString($ar[$key] ?? null, "Profile's @app ar has {$key}");
            $this->assertNotSame('', trim($ar[$key]), "{$key} is not empty");
            $this->assertDoesNotMatchRegularExpression('/[A-Za-z]/', str_replace('VIP', '', $ar[$key]), "{$key} is Arabic (only the product name VIP may stay Latin)");
        }
    }

    public function test_no_other_feature_gives_a_key_of_the_me_page_another_meaning(): void
    {
        $mine = $this->ar('Profile');
        foreach (glob(dirname(__DIR__, 3) . '/*', GLOB_ONLYDIR) as $dir) {
            $module = basename($dir);
            if ($module === 'Profile') {
                continue;
            }
            foreach ($this->ar($module) as $key => $value) {
                if (in_array($key, self::KEYS, true)) {
                    $this->assertSame($mine[$key], $value, "{$module} gives \"{$key}\" another Arabic than the profile does: the key is shared by every installed feature");
                }
            }
        }
    }

    public function test_every_constant_of_me_strings_dart_is_in_the_list_and_in_the_profile(): void
    {
        $repo = (string) getenv('I18N_APP_REPO');
        $file = $repo . '/lib/src/features/profile/me_looks/me_strings.dart';
        if ($repo === '' || ! is_file($file)) {
            $this->markTestSkipped('set I18N_APP_REPO to the app checkout to read me_strings.dart');
        }
        preg_match_all('/static const String \w+ = ["\']([^"\']+)["\']/', (string) file_get_contents($file), $m);
        $this->assertNotEmpty($m[1]);
        $ar = $this->ar('Profile');
        foreach ($m[1] as $key) {
            $this->assertContains($key, self::KEYS, "{$key} is in me_strings.dart: add it to KEYS and to the profile's i18n/app/ar.json");
            $this->assertArrayHasKey($key, $ar, "{$key} has Arabic in the profile's own @app file");
        }
    }
}
