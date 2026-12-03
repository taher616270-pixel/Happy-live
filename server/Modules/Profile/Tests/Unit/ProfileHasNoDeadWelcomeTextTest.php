<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Unit;

use Tests\TestCase;

/**
 * profile::api.welcome belonged to the welcome notice that 2026_11_16_100000 removed; nothing calls it, and its Arabic carried :name that
 * the English never had (the translation importer refuses such a pair). It must not come back in any language file or in the move list.
 */
final class ProfileHasNoDeadWelcomeTextTest extends TestCase
{
    public function test_no_language_file_of_the_profile_holds_api_welcome(): void
    {
        $root = dirname(__DIR__, 2).'/Resources/lang';
        foreach (glob($root.'/*/api.php') ?: [] as $file) {
            $this->assertArrayNotHasKey('welcome', (array) include $file, "$file still holds api.welcome");
        }
        $moves = json_decode((string) file_get_contents(dirname($root).'/lang-moves.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertNotContains('welcome', $moves['api'] ?? [], 'lang-moves.json still moves api.welcome');
    }
}
