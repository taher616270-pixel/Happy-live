<?php

declare(strict_types=1);

namespace Tests\Unit\Migrations;

use PHPUnit\Framework\TestCase;

/**
 * Modules/<X>/Database/Replays/<base migration>.php runs inside a wrapper migration of X (BaseMigrationReplay), so an edit to it is an
 * edit to a migration that ran, and the inventory never saw those files (155 replays in 39 modules). They are
 * recorded in a `replays` map of the module's own inventory, opt-in per module, so the migration hashes of the 39 modules stay as they
 * are and no signed module goes stale until its owner records its replays with `--write --module=<X>`. Each test builds one shape.
 */
final class MigrationInventoryReplaysTest extends TestCase
{
    private string $root;

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/tools/migrations/inventory.php';
    }

    protected function setUp(): void
    {
        $this->root = str_replace('\\', '/', sys_get_temp_dir()) . '/inventory-replays-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/database/migrations', 0777, true);
        mkdir($this->root . '/tools/migrations', 0777, true);
        file_put_contents($this->root . '/tools/migrations/inventory.json', json_encode(['normalization' => 'n', 'known_duplicates' => [], 'migrations' => []]));
    }

    protected function tearDown(): void
    {
        $this->rm($this->root);
    }

    private function rm(string $p): void
    {
        if (is_dir($p)) {
            foreach (scandir($p) as $f) {
                if ($f !== '.' && $f !== '..') {
                    $this->rm("{$p}/{$f}");
                }
            }
            @rmdir($p);
        } elseif (is_file($p)) {
            @unlink($p);
        }
    }

    private function put(string $rel, string $body): string
    {
        is_dir(dirname("{$this->root}/{$rel}")) || mkdir(dirname("{$this->root}/{$rel}"), 0777, true);
        file_put_contents("{$this->root}/{$rel}", $body);

        return hash('sha256', str_replace("\r\n", "\n", $body));
    }

    private function inventoryOf(string $module, array $doc): void
    {
        file_put_contents("{$this->root}/Modules/{$module}/Database/migrations.inventory.json", json_encode($doc));
    }

    /** @return array{0:string,1:string} the wrapper's hash and the replay's hash */
    private function withReplay(string $module, string $replayBody = "<?php\n// the base migration, replayed\n"): array
    {
        $wrapper = $this->put("Modules/{$module}/Database/Migrations/2026_01_01_000001_wrapper_of_{$module}.php", "<?php\n// wrapper of {$module}\n");
        $replay = $this->put("Modules/{$module}/Database/Replays/2025_05_06_134100_add_indexes.php", $replayBody);

        return [$wrapper, $replay];
    }

    private function problems(): array
    {
        return \MigrationInventory::compare($this->root, \MigrationInventory::load($this->root));
    }

    public function test_a_recorded_replay_that_did_not_change_is_clean(): void
    {
        [$w, $r] = $this->withReplay('Alpha');
        $this->inventoryOf('Alpha', ['normalization' => 'n', 'migrations' => ['2026_01_01_000001_wrapper_of_Alpha' => $w], 'replays' => ['2025_05_06_134100_add_indexes' => $r]]);

        $this->assertSame([], $this->problems());
        $this->assertSame([], \MigrationInventory::uncheckedReplays($this->root, \MigrationInventory::load($this->root)));
    }

    public function test_a_replay_missing_from_an_opted_in_map_is_new(): void
    {
        [$w] = $this->withReplay('Alpha');
        $this->inventoryOf('Alpha', ['normalization' => 'n', 'migrations' => ['2026_01_01_000001_wrapper_of_Alpha' => $w], 'replays' => []]);

        $this->assertSame(["NEW: replay Modules/Alpha/Database/Replays/2025_05_06_134100_add_indexes.php is not in the replays of Modules/Alpha/Database/migrations.inventory.json - run `php tools/migrations/inventory.php --write --module=Alpha` on purpose"], $this->problems());
    }

    public function test_an_edited_replay_is_changed(): void
    {
        [$w] = $this->withReplay('Alpha', "<?php\n// edited after it ran\n");
        $this->inventoryOf('Alpha', ['normalization' => 'n', 'migrations' => ['2026_01_01_000001_wrapper_of_Alpha' => $w], 'replays' => ['2025_05_06_134100_add_indexes' => hash('sha256', "<?php\n// as it ran\n")]]);

        $this->assertSame(['CHANGED: replay Modules/Alpha/Database/Replays/2025_05_06_134100_add_indexes.php has different content than the replays of Modules/Alpha/Database/migrations.inventory.json (a replay runs inside a migration that already ran: never edit it)'], $this->problems());
    }

    public function test_a_recorded_replay_that_is_gone_is_missing(): void
    {
        [$w, $r] = $this->withReplay('Alpha');
        $this->inventoryOf('Alpha', ['normalization' => 'n', 'migrations' => ['2026_01_01_000001_wrapper_of_Alpha' => $w], 'replays' => ['2025_05_06_134100_add_indexes' => $r, '2026_09_14_181000_drop_indexes' => $r]]);

        $this->assertSame(["MISSING: replay '2026_09_14_181000_drop_indexes' is in the replays of Modules/Alpha/Database/migrations.inventory.json but Modules/Alpha/Database/Replays/2026_09_14_181000_drop_indexes.php no longer exists"], $this->problems());
    }

    public function test_a_replays_entry_that_is_not_a_map_is_unreadable(): void
    {
        [$w] = $this->withReplay('Alpha');
        $this->inventoryOf('Alpha', ['normalization' => 'n', 'migrations' => ['2026_01_01_000001_wrapper_of_Alpha' => $w], 'replays' => 'all of them']);

        $this->assertSame(['UNREADABLE: the `replays` entry of Modules/Alpha/Database/migrations.inventory.json is not a map of replay name => sha256'], $this->problems());
    }

    public function test_a_module_without_a_replays_map_is_not_checked_yet_and_is_named(): void
    {
        [$w] = $this->withReplay('Beta', "<?php\n// edited, and nobody recorded it\n");
        $this->inventoryOf('Beta', ['normalization' => 'n', 'migrations' => ['2026_01_01_000001_wrapper_of_Beta' => $w]]);

        $this->assertSame([], $this->problems(), 'the 39 modules that hold replays today keep their check green until their owner opts in');
        $this->assertSame(['Beta'], \MigrationInventory::uncheckedReplays($this->root, \MigrationInventory::load($this->root)));
    }

    public function test_a_full_write_keeps_each_modules_choice_and_adds_the_map_to_none(): void
    {
        // Alpha opted in before its replay existed (an empty map): the write adds it; an edited recorded replay is refused (the tests below)
        [$wa, $ra] = $this->withReplay('Alpha');
        $this->inventoryOf('Alpha', ['normalization' => 'n', 'migrations' => ['2026_01_01_000001_wrapper_of_Alpha' => $wa], 'replays' => []]);
        [$wb] = $this->withReplay('Beta');
        $this->inventoryOf('Beta', ['normalization' => 'n', 'migrations' => ['2026_01_01_000001_wrapper_of_Beta' => $wb]]);

        \MigrationInventory::write($this->root, \MigrationInventory::build($this->root));

        $alpha = json_decode((string) file_get_contents("{$this->root}/Modules/Alpha/Database/migrations.inventory.json"), true);
        $this->assertSame(['2025_05_06_134100_add_indexes' => $ra], $alpha['replays'], 'the opted-in module gets its new replay');
        $beta = (string) file_get_contents("{$this->root}/Modules/Beta/Database/migrations.inventory.json");
        $this->assertSame(
            json_encode(['normalization' => \MigrationInventory::build($this->root)['normalization'], 'migrations' => ['2026_01_01_000001_wrapper_of_Beta' => $wb]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
            $beta,
            'a module that did not opt in is written exactly as before this change (no `replays` key): its signature stays valid',
        );
        $this->assertSame([], $this->problems());
    }

    private function writeModuleRefusal(string $module): string
    {
        try {
            \MigrationInventory::writeModule($this->root, \MigrationInventory::build($this->root), $module);
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }
        $this->fail('--write --module recorded over an edited file');
    }

    public function test_writing_one_module_refuses_a_recorded_migration_that_was_edited_and_leaves_the_file_as_it_was(): void
    {
        // the games_utd shape: 2.2.0 folded columns into two recorded migrations; recording their new hashes would let the release sign
        [$w] = $this->withReplay('Gamma');
        $this->put('Modules/Gamma/Database/Migrations/2026_12_03_100000_create_the_sessions_table.php', "<?php\n// with the folded column\n");
        $this->inventoryOf('Gamma', ['normalization' => 'n', 'migrations' => ['2026_01_01_000001_wrapper_of_Gamma' => $w, '2026_12_03_100000_create_the_sessions_table' => hash('sha256', "<?php\n// before the fold\n")]]);
        $before = (string) file_get_contents("{$this->root}/Modules/Gamma/Database/migrations.inventory.json");

        $why = $this->writeModuleRefusal('Gamma');

        $this->assertStringContainsString('Modules/Gamma/Database/Migrations/2026_12_03_100000_create_the_sessions_table.php differs from its recorded hash', $why);
        $this->assertStringNotContainsString('wrapper_of_Gamma', $why, 'an unchanged migration is not named');
        $this->assertSame($before, (string) file_get_contents("{$this->root}/Modules/Gamma/Database/migrations.inventory.json"), 'nothing is written');
    }

    public function test_writing_one_module_refuses_a_recorded_replay_that_was_edited(): void
    {
        [$w] = $this->withReplay('Gamma', "<?php\n// edited after it ran\n");
        $this->inventoryOf('Gamma', ['normalization' => 'n', 'migrations' => ['2026_01_01_000001_wrapper_of_Gamma' => $w], 'replays' => ['2025_05_06_134100_add_indexes' => hash('sha256', "<?php\n// as it ran\n")]]);

        $this->assertStringContainsString('Modules/Gamma/Database/Replays/2025_05_06_134100_add_indexes.php differs from its recorded hash', $this->writeModuleRefusal('Gamma'));
    }

    public function test_writing_one_module_adds_a_new_migration_next_to_the_recorded_ones(): void
    {
        [$w, $r] = $this->withReplay('Gamma');
        $this->inventoryOf('Gamma', ['normalization' => 'n', 'migrations' => ['2026_01_01_000001_wrapper_of_Gamma' => $w], 'replays' => ['2025_05_06_134100_add_indexes' => $r]]);
        $new = $this->put('Modules/Gamma/Database/Migrations/2026_12_07_100000_a_new_table.php', "<?php\n// new\n");

        \MigrationInventory::writeModule($this->root, \MigrationInventory::build($this->root), 'Gamma');

        $doc = json_decode((string) file_get_contents("{$this->root}/Modules/Gamma/Database/migrations.inventory.json"), true);
        $this->assertSame(['2026_01_01_000001_wrapper_of_Gamma' => $w, '2026_12_07_100000_a_new_table' => $new], $doc['migrations']);
        $this->assertSame(['2025_05_06_134100_add_indexes' => $r], $doc['replays']);
    }

    private function writeRefusal(): string
    {
        try {
            \MigrationInventory::write($this->root, \MigrationInventory::build($this->root));
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }
        $this->fail('the full --write recorded over an edited file');
    }

    public function test_the_full_write_refuses_a_recorded_migration_that_was_edited_and_writes_nothing(): void
    {
        [$w] = $this->withReplay('Gamma');
        $this->put('Modules/Gamma/Database/Migrations/2026_12_03_100000_create_the_sessions_table.php', "<?php\n// with the folded column\n");
        $this->inventoryOf('Gamma', ['normalization' => 'n', 'migrations' => ['2026_01_01_000001_wrapper_of_Gamma' => $w, '2026_12_03_100000_create_the_sessions_table' => hash('sha256', "<?php\n// before the fold\n")]]);
        $this->put('database/migrations/2026_12_07_000000_a_new_base_migration.php', "<?php\n// new\n");
        $module = (string) file_get_contents("{$this->root}/Modules/Gamma/Database/migrations.inventory.json");
        $base = (string) file_get_contents("{$this->root}/tools/migrations/inventory.json");

        $why = $this->writeRefusal();

        $this->assertStringContainsString('Modules/Gamma/Database/Migrations/2026_12_03_100000_create_the_sessions_table.php differs from its recorded hash', $why);
        $this->assertStringContainsString('--accept-edit=<path>', $why);
        $this->assertSame($module, (string) file_get_contents("{$this->root}/Modules/Gamma/Database/migrations.inventory.json"), 'no module file is written');
        $this->assertSame($base, (string) file_get_contents("{$this->root}/tools/migrations/inventory.json"), 'not even the new base migration is recorded: nothing is written');
    }

    public function test_the_full_write_refuses_a_recorded_replay_that_was_edited(): void
    {
        [$w] = $this->withReplay('Gamma', "<?php\n// edited after it ran\n");
        $this->inventoryOf('Gamma', ['normalization' => 'n', 'migrations' => ['2026_01_01_000001_wrapper_of_Gamma' => $w], 'replays' => ['2025_05_06_134100_add_indexes' => hash('sha256', "<?php\n// as it ran\n")]]);

        $this->assertStringContainsString('Modules/Gamma/Database/Replays/2025_05_06_134100_add_indexes.php differs from its recorded hash', $this->writeRefusal());
    }

    public function test_an_edit_named_with_accept_edit_is_recorded_and_returned(): void
    {
        [$w] = $this->withReplay('Gamma');
        $now = $this->put('Modules/Gamma/Database/Migrations/2026_12_03_100000_create_the_sessions_table.php', "<?php\n// with the folded column\n");
        $this->inventoryOf('Gamma', ['normalization' => 'n', 'migrations' => ['2026_01_01_000001_wrapper_of_Gamma' => $w, '2026_12_03_100000_create_the_sessions_table' => hash('sha256', "<?php\n// before the fold\n")]]);

        $counts = \MigrationInventory::writeModule($this->root, \MigrationInventory::build($this->root), 'Gamma', ['Modules/Gamma/Database/Migrations/2026_12_03_100000_create_the_sessions_table.php']);

        $this->assertSame(['Modules/Gamma/Database/Migrations/2026_12_03_100000_create_the_sessions_table.php'], $counts['accepted']);
        $doc = json_decode((string) file_get_contents("{$this->root}/Modules/Gamma/Database/migrations.inventory.json"), true);
        $this->assertSame($now, $doc['migrations']['2026_12_03_100000_create_the_sessions_table']);
    }

    public function test_accepting_one_edit_leaves_another_edit_refused(): void
    {
        [$w] = $this->withReplay('Gamma', "<?php\n// edited after it ran\n");
        $this->put('Modules/Gamma/Database/Replays/2026_09_14_181000_drop_indexes.php', "<?php\n// also edited\n");
        $this->inventoryOf('Gamma', ['normalization' => 'n', 'migrations' => ['2026_01_01_000001_wrapper_of_Gamma' => $w], 'replays' => [
            '2025_05_06_134100_add_indexes' => hash('sha256', "<?php\n// as it ran\n"),
            '2026_09_14_181000_drop_indexes' => hash('sha256', "<?php\n// as it ran too\n"),
        ]]);
        $before = (string) file_get_contents("{$this->root}/Modules/Gamma/Database/migrations.inventory.json");

        try {
            \MigrationInventory::writeModule($this->root, \MigrationInventory::build($this->root), 'Gamma', ['Modules/Gamma/Database/Replays/2025_05_06_134100_add_indexes.php']);
            $this->fail('one accepted name accepted every edit');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Modules/Gamma/Database/Replays/2026_09_14_181000_drop_indexes.php differs from its recorded hash', $e->getMessage());
            $this->assertStringNotContainsString('2025_05_06_134100_add_indexes', $e->getMessage(), 'the accepted edit is not refused');
        }
        $this->assertSame($before, (string) file_get_contents("{$this->root}/Modules/Gamma/Database/migrations.inventory.json"));
    }

    public function test_accepting_a_replay_of_one_module_leaves_the_same_name_in_another_module_refused(): void
    {
        // 32 replay names sit in several modules; an acceptance names one file, not a name
        foreach (['Alpha', 'Beta'] as $m) {
            [$w] = $this->withReplay($m, "<?php\n// {$m} replay, edited after it ran\n");
            $this->inventoryOf($m, ['normalization' => 'n', 'migrations' => ["2026_01_01_000001_wrapper_of_{$m}" => $w], 'replays' => ['2025_05_06_134100_add_indexes' => hash('sha256', "<?php\n// as it ran\n")]]);
        }
        $alpha = (string) file_get_contents("{$this->root}/Modules/Alpha/Database/migrations.inventory.json");

        try {
            \MigrationInventory::write($this->root, \MigrationInventory::build($this->root), ['Modules/Alpha/Database/Replays/2025_05_06_134100_add_indexes.php']);
            $this->fail('accepting Alpha\'s replay accepted Beta\'s copy of the same name');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Modules/Beta/Database/Replays/2025_05_06_134100_add_indexes.php differs from its recorded hash', $e->getMessage());
            $this->assertStringNotContainsString('Modules/Alpha/Database/Replays/', $e->getMessage(), 'the accepted file is not refused');
        }
        $this->assertSame($alpha, (string) file_get_contents("{$this->root}/Modules/Alpha/Database/migrations.inventory.json"), 'nothing is written');

        $counts = \MigrationInventory::write($this->root, \MigrationInventory::build($this->root), ['Modules/Alpha/Database/Replays/2025_05_06_134100_add_indexes.php', 'Modules/Beta/Database/Replays/2025_05_06_134100_add_indexes.php']);
        $this->assertSame(['Modules/Alpha/Database/Replays/2025_05_06_134100_add_indexes.php', 'Modules/Beta/Database/Replays/2025_05_06_134100_add_indexes.php'], $counts['accepted'], 'each accepted file is returned by its path');
    }

    public function test_writing_one_module_records_its_replays_and_writes_no_other_file(): void
    {
        [$wa] = $this->withReplay('Alpha');
        $this->inventoryOf('Alpha', ['normalization' => 'n', 'migrations' => ['2026_01_01_000001_wrapper_of_Alpha' => $wa]]);
        [$wb, $rb] = $this->withReplay('Beta');
        $this->inventoryOf('Beta', ['normalization' => 'n', 'migrations' => ['2026_01_01_000001_wrapper_of_Beta' => $wb]]);
        $this->put('database/migrations/2026_01_01_000000_a_base_migration_nobody_recorded.php', "<?php\n// base\n");
        $alphaBefore = (string) file_get_contents("{$this->root}/Modules/Alpha/Database/migrations.inventory.json");
        $baseBefore = (string) file_get_contents("{$this->root}/tools/migrations/inventory.json");

        $counts = \MigrationInventory::writeModule($this->root, \MigrationInventory::build($this->root), 'Beta');

        $this->assertSame(['migrations' => 1, 'replays' => 1, 'accepted' => []], $counts);
        $beta = json_decode((string) file_get_contents("{$this->root}/Modules/Beta/Database/migrations.inventory.json"), true);
        $this->assertSame(['2026_01_01_000001_wrapper_of_Beta' => $wb], $beta['migrations']);
        $this->assertSame(['2025_05_06_134100_add_indexes' => $rb], $beta['replays']);
        $this->assertSame($alphaBefore, (string) file_get_contents("{$this->root}/Modules/Alpha/Database/migrations.inventory.json"), 'another module is not rewritten');
        $this->assertSame($baseBefore, (string) file_get_contents("{$this->root}/tools/migrations/inventory.json"), 'the base inventory is not rewritten');
    }
}
