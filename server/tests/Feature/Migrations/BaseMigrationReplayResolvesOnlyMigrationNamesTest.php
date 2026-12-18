<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use Database\Migrations\Support\BaseMigrationReplay;
use Tests\TestCase;

/**
 * BaseMigrationReplay::resolve builds a file path from the name a wrapper migration passes. A name with a slash or dots (`sub/x`, `../x`)
 * reached a file outside the migration folders, so a file the inventory never hashed would run as a migration.
 * Only a migration name is resolved.
 */
final class BaseMigrationReplayResolvesOnlyMigrationNamesTest extends TestCase
{
    private function resolve(string $name): object
    {
        require_once base_path('database/migrations/support/BaseMigrationReplay.php');
        $m = new \ReflectionMethod(BaseMigrationReplay::class, 'resolve');
        $m->setAccessible(true);

        return $m->invoke(null, $name);
    }

    private function refusal(string $name): string
    {
        try {
            $this->resolve($name);
        } catch (\InvalidArgumentException $e) {
            return $e->getMessage();
        }
        $this->fail("'{$name}' was resolved");
    }

    public function test_a_name_that_leaves_the_migration_folders_is_refused_before_any_file_is_read(): void
    {
        // config/app.php exists: resolved, it would be required as a migration
        $this->assertStringContainsString("'../../config/app' is not a migration name", $this->refusal('../../config/app'));
        $this->assertStringContainsString("'sub/x' is not a migration name", $this->refusal('sub/x'));
        $this->assertStringContainsString('is not a migration name', $this->refusal('2025_05_06_134100_add/../../x'));
        $this->assertStringContainsString('is not a migration name', $this->refusal('add_indexes'));
    }

    public function test_a_migration_name_followed_by_a_newline_is_refused(): void
    {
        // `$` matches before a final newline; the name must end where the string ends (\z)
        require_once base_path('database/migrations/support/BaseMigrationReplay.php');
        $m = new \ReflectionMethod(BaseMigrationReplay::class, 'migrationName');
        $m->setAccessible(true);

        $this->assertSame('2026_10_29_100000_add_gender_to_users_table', $m->invoke(null, '2026_10_29_100000_add_gender_to_users_table'));
        $this->expectException(\InvalidArgumentException::class);
        $m->invoke(null, "2026_10_29_100000_add_gender_to_users_table\n");
    }

    public function test_a_migration_name_is_resolved(): void
    {
        $this->assertIsObject($this->resolve('2026_10_29_100000_add_gender_to_users_table'));
    }
}
