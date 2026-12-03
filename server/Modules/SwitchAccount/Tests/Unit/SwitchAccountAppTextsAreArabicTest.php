<?php

declare(strict_types=1);

namespace Modules\SwitchAccount\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The app asks the server for its Arabic texts: the Switch Account screen reads these English keys (AccountSwitchStrings in the app),
 * and a key with no Arabic here shows English in an Arabic app (owner, 2026-11-29, app 1.0.87).
 */
final class SwitchAccountAppTextsAreArabicTest extends TestCase
{
    private const SCREEN_KEYS = [
        'Switch Account',
        'Add another account',
        'Current account',
        'Switch',
        'No other accounts linked to this device yet',
        'Sign in to another account to link it here. Accounts are linked only when you add them yourself.',
        'If this account is signed in on another device, it will be signed out there once you add it. An account works on one device at a time.',
        'Account added',
        'Wrong email or password, or this is the account you are already using.',
        'Or sign in with',
        'Linked Accounts',
        'Sign in',
    ];

    public function test_every_screen_key_has_an_arabic_value(): void
    {
        $file = dirname(__DIR__, 2) . '/Resources/i18n/app/ar.json';
        $this->assertFileExists($file);
        $texts = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

        foreach (self::SCREEN_KEYS as $key) {
            $this->assertArrayHasKey($key, $texts, "no Arabic for: {$key}");
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', (string) $texts[$key], "not Arabic: {$key}");
        }
        $this->assertSame([], array_values(array_diff(array_keys($texts), self::SCREEN_KEYS)), 'a text the screen does not read is dead weight');
    }
}
