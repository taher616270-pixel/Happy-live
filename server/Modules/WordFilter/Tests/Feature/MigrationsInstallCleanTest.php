<?php

declare(strict_types=1);

namespace Modules\WordFilter\Tests\Feature;

use App\Features\MigrationScanner;
use Tests\TestCase;

/**
 * The installer refuses a migration that changes structure (a `->change()`, a drop, a rename) on any server: the word filter's own
 * migrations only add to its table, so a clean install and an upgrade both go through. The original table's migration is the one listed
 * in legacy_migrations (it came from the base).
 */
final class MigrationsInstallCleanTest extends TestCase
{
    public function test_no_migration_of_the_feature_is_read_as_destructive(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/WordFilter/feature.json')), true);
        $legacy = array_map(fn ($n) => preg_replace('/\.php$/', '', (string) $n), (array) ($manifest['slots']['data']['legacy_migrations'] ?? []));
        $files = glob(base_path('Modules/WordFilter/Database/Migrations/*.php')) ?: [];
        $this->assertNotSame([], $files);

        $hits = [];
        foreach ($files as $file) {
            if (in_array(basename($file, '.php'), $legacy, true)) {
                continue;
            }
            $hit = MigrationScanner::destructive(MigrationScanner::upSource((string) file_get_contents($file)));
            if ($hit !== null) {
                $hits[] = basename($file) . ": {$hit}";
            }
        }

        $this->assertSame([], $hits);
    }
}
