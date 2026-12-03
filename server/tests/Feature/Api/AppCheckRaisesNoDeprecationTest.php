<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Tests\TestCase;

/**
 * A phone that has not signed in yet sends app-check with no Authorization header. VersionController cut the "Bearer " off that header with
 * substr() before it asked the guard who the caller is (the guard reads the request itself, the cut value was never used), so every such call
 * raised "substr(): Passing null to parameter #1 ($string) of type string is deprecated" - one deprecation per app start.
 */
final class AppCheckRaisesNoDeprecationTest extends TestCase
{
    public function test_app_check_with_no_authorization_header_raises_no_php_deprecation_of_its_own(): void
    {
        $raised = [];
        $previous = null;
        $previous = set_error_handler(static function (int $level, string $message, string $file, int $line) use (&$raised, &$previous): bool {
            $own = str_ends_with(str_replace('\\', '/', $file), 'app/Http/Controllers/VersionController.php');
            if ($own && ($level & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0) {
                $raised[] = $message . ' (VersionController.php:' . $line . ')';

                return true;
            }

            // every other error goes where it went before this test looked
            return is_callable($previous) ? (bool) $previous($level, $message, $file, $line) : false;
        });

        try {
            $this->postJson('api/config/app-check', ['OS' => 'Android', 'version' => 50, 'version_name' => '1.0.50'])->assertOk();
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $raised, 'a caller with no Authorization header must not reach substr() with null');
    }
}
