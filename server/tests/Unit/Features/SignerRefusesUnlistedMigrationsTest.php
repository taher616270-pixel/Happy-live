<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Features\FirstPartyCatalogue;
use App\Features\MigrationCode;
use App\Features\ReleaseRefused;
use App\Features\ReleaseSigner;
use PHPUnit\Framework\TestCase;

/**
 * A release is signed only when every migration the module ships is recorded in its Database/migrations.inventory.json with the hash of its
 * bytes (CRLF -> LF, the rule of tools/migrations/inventory.php). On 12-07 seven migrations reached int/final-srv signed and unrecorded (five
 * never listed, two edited after their line was written), because the inventory check is a base test that a module branch does not run.
 * Each test builds that shape in a module of its own.
 */
final class SignerRefusesUnlistedMigrationsTest extends TestCase
{
    private string $root;

    private string $dir;

    /** the hash of the wrapper migration replay() wrote */
    private string $wrapper = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/signer-migrations-' . bin2hex(random_bytes(5));
        $this->dir = $this->root . '/Modules/Demo';
        mkdir($this->dir . '/Database/Migrations', 0777, true);
        mkdir($this->root . '/app/tools', 0777, true);
        file_put_contents($this->root . '/app/tools/ui_kit_guard.py', '# stub');
        foreach (['en', 'ar'] as $l) {
            mkdir("{$this->dir}/Resources/lang/{$l}", 0777, true);
            file_put_contents("{$this->dir}/Resources/lang/{$l}/feature.php", "<?php\nreturn ['name' => 'Demo', 'description' => 'd'];\n");
        }
        mkdir("{$this->dir}/Tests", 0777, true);
        file_put_contents("{$this->dir}/Tests/DemoTest.php", "<?php\nclass DemoTest { public function test_it() {} }\n");
        file_put_contents("{$this->dir}/feature.json", json_encode(['contract' => '2.1', 'slug' => 'demo', 'kind' => 'feature', 'version' => '1.0.1', 'name' => ['key' => 'demo::feature.name'], 'description' => ['key' => 'demo::feature.description']]));
        file_put_contents("{$this->dir}/CHANGELOG.md", "# Changelog: demo\n\n## [1.0.1] - 2026-12-07\n- a fix\n\n## [1.0.0] - 2026-11-01\n- the first release\n");
        ReleaseSigner::$handoverFile = $this->root . '/handover-versions.json';
        file_put_contents(ReleaseSigner::$handoverFile, json_encode(['note' => 'test', 'versions' => []]));
    }

    protected function tearDown(): void
    {
        ReleaseSigner::$handoverFile = null;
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

    private function sign(): array
    {
        $clean = fn (string $repo, string $slug): array => [0, json_encode(['covered' => true, 'commit' => 'abc', 'dirty' => false, 'violations' => []])];

        return ReleaseSigner::sign(FirstPartyCatalogue::none(), $this->root . '/Modules', 'demo', $this->root . '/app', $clean);
    }

    private function migration(string $name, string $body, string $sub = ''): string
    {
        $folder = $this->dir . '/Database/Migrations' . ($sub === '' ? '' : "/{$sub}");
        is_dir($folder) || mkdir($folder, 0777, true);
        file_put_contents("{$folder}/{$name}.php", $body);

        return hash('sha256', str_replace("\r\n", "\n", $body));
    }

    /** @param array<string,string> $migrations */
    private function inventory(array $migrations): void
    {
        file_put_contents($this->dir . '/Database/migrations.inventory.json', json_encode(['normalization' => 'sha256 of file content after CRLF -> LF; key = file name without .php', 'migrations' => $migrations], JSON_PRETTY_PRINT));
    }

    private function refusal(): string
    {
        try {
            $this->sign();
        } catch (ReleaseRefused $e) {
            return $e->getMessage();
        }
        $this->fail('the release was signed');
    }

    public function test_a_module_whose_migrations_are_all_recorded_is_signed(): void
    {
        $a = $this->migration('2026_12_01_100000_create_the_demo_table', "<?php\n// create\n");
        $b = $this->migration('2026_12_02_100000_add_a_column', "<?php\n// add\n");
        $this->inventory(['2026_12_01_100000_create_the_demo_table' => $a, '2026_12_02_100000_add_a_column' => $b]);

        $this->assertSame('1.0.1', $this->sign()['version']);
    }

    public function test_a_module_without_migrations_needs_no_inventory(): void
    {
        $this->assertSame('1.0.1', $this->sign()['version']);
    }

    public function test_a_migration_missing_from_the_inventory_refuses_the_release_and_names_the_file(): void
    {
        $a = $this->migration('2026_12_01_100000_create_the_demo_table', "<?php\n// create\n");
        $this->migration('2026_12_06_120000_keep_the_ledger_row', "<?php\n// new\n");
        $this->inventory(['2026_12_01_100000_create_the_demo_table' => $a]);

        $why = $this->refusal();
        $this->assertStringContainsString('Modules/Demo/Database/Migrations/2026_12_06_120000_keep_the_ledger_row.php is not recorded', $why);
        $this->assertStringNotContainsString('2026_12_01_100000_create_the_demo_table', $why, 'a recorded migration is not named');
    }

    public function test_a_migration_edited_after_its_line_was_written_refuses_the_release_and_names_the_file(): void
    {
        $this->migration('2026_12_03_100000_create_the_sessions_table', "<?php\n// create\n");
        $this->inventory(['2026_12_03_100000_create_the_sessions_table' => hash('sha256', "<?php\n// the bytes before the fold\n")]);

        $why = $this->refusal();
        $this->assertStringContainsString('Modules/Demo/Database/Migrations/2026_12_03_100000_create_the_sessions_table.php differs from the hash recorded', $why);
        $this->assertStringContainsString('a change is a new migration', $why);
        $this->assertStringNotContainsString('--write', $why, 'an edited migration is never fixed by recording its new hash');
    }

    public function test_reworded_comments_are_signed_with_their_entry_and_changed_code_is_not(): void
    {
        $name = '2026_12_03_100000_create_the_sessions_table';
        $released = hash('sha256', "<?php\n// for one customer\nreturn 1;\n");
        $inventory = fn (array $edits) => file_put_contents($this->dir . '/Database/migrations.inventory.json', json_encode(['migrations' => [$name => $released], 'comment_edits' => $edits]));
        $entry = ["Modules/Demo/Database/Migrations/{$name}.php" => MigrationCode::hash("<?php\nreturn 1;\n")];
        $this->migration($name, "<?php\n// why\nreturn 1;\n");

        $inventory([]);
        $this->assertStringContainsString("{$name}.php differs from the hash recorded", $this->refusal());

        $inventory($entry);
        $this->assertSame('1.0.1', $this->sign()['version']);

        $this->migration($name, "<?php\n// why\nreturn 2;\n");
        $this->assertStringContainsString("{$name}.php differs from the hash recorded", $this->refusal());
    }

    public function test_an_edited_migration_older_than_a_clean_one_beside_it_is_refused(): void
    {
        // the shape of games_utd 2.2.0: 100000 was edited (folded), 110000 next to it still matches its line, and the edited file sorts first
        $this->migration('2026_12_03_100000_create_the_studios_and_wave_sessions_tables', "<?php\n// with the folded column\n");
        $clean = $this->migration('2026_12_03_110000_create_the_wave_flows_table', "<?php\n// flows\n");
        $this->inventory([
            '2026_12_03_100000_create_the_studios_and_wave_sessions_tables' => hash('sha256', "<?php\n// before the fold\n"),
            '2026_12_03_110000_create_the_wave_flows_table' => $clean,
        ]);

        $why = $this->refusal();
        $this->assertStringContainsString('Modules/Demo/Database/Migrations/2026_12_03_100000_create_the_studios_and_wave_sessions_tables.php differs from the hash recorded', $why);
        $this->assertStringNotContainsString('2026_12_03_110000_create_the_wave_flows_table', $why, 'the clean migration is not named');
    }

    public function test_a_migration_in_a_sub_folder_is_checked_too(): void
    {
        $a = $this->migration('2026_12_01_100000_create_the_demo_table', "<?php\n// create\n");
        $this->migration('2026_12_04_100000_tucked_away', "<?php\n// sub\n", 'archive');
        $this->inventory(['2026_12_01_100000_create_the_demo_table' => $a]);

        $this->assertStringContainsString('Modules/Demo/Database/Migrations/archive/2026_12_04_100000_tucked_away.php is not recorded', $this->refusal());
    }

    public function test_migrations_without_an_inventory_file_or_with_an_unreadable_one_refuse_the_release(): void
    {
        $this->migration('2026_12_01_100000_create_the_demo_table', "<?php\n// create\n");
        $this->assertStringContainsString('Modules/Demo/Database/migrations.inventory.json is missing or unreadable', $this->refusal());

        file_put_contents($this->dir . '/Database/migrations.inventory.json', '{not json');
        $this->assertStringContainsString('Modules/Demo/Database/migrations.inventory.json is missing or unreadable', $this->refusal());
    }

    /** a wrapper migration (recorded) and its replay; returns the replay's hash */
    private function replay(string $body = "<?php\n// the base migration, replayed\n"): string
    {
        $wrapper = $this->migration('2025_05_06_134101_demo_replays_add_indexes', "<?php\n// wrapper\n");
        is_dir($this->dir . '/Database/Replays') || mkdir($this->dir . '/Database/Replays', 0777, true);
        file_put_contents($this->dir . '/Database/Replays/2025_05_06_134100_add_indexes.php', $body);
        $this->wrapper = $wrapper;

        return hash('sha256', str_replace("\r\n", "\n", $body));
    }

    public function test_a_recorded_replay_is_signed(): void
    {
        $r = $this->replay();
        file_put_contents($this->dir . '/Database/migrations.inventory.json', json_encode(['migrations' => ['2025_05_06_134101_demo_replays_add_indexes' => $this->wrapper], 'replays' => ['2025_05_06_134100_add_indexes' => $r]]));

        $this->assertSame('1.0.1', $this->sign()['version']);
    }

    public function test_a_replay_missing_from_the_replays_map_refuses_the_release_and_names_the_file(): void
    {
        $this->replay();
        file_put_contents($this->dir . '/Database/migrations.inventory.json', json_encode(['migrations' => ['2025_05_06_134101_demo_replays_add_indexes' => $this->wrapper], 'replays' => (object) []]));

        $this->assertStringContainsString('Modules/Demo/Database/Replays/2025_05_06_134100_add_indexes.php is not recorded in the replays of', $this->refusal());
    }

    public function test_an_edited_replay_refuses_the_release_and_names_the_file(): void
    {
        $this->replay("<?php\n// edited after it ran\n");
        file_put_contents($this->dir . '/Database/migrations.inventory.json', json_encode(['migrations' => ['2025_05_06_134101_demo_replays_add_indexes' => $this->wrapper], 'replays' => ['2025_05_06_134100_add_indexes' => hash('sha256', "<?php\n// as it ran\n")]]));

        $why = $this->refusal();
        $this->assertStringContainsString('Modules/Demo/Database/Replays/2025_05_06_134100_add_indexes.php differs from the hash recorded in the replays of', $why);
        $this->assertStringContainsString('(a migration that already ran is never edited: a change is a new migration)', $why);
        $this->assertStringNotContainsString('--write', $why, 'an edited replay is never fixed by recording its new hash');
    }

    public function test_a_replays_entry_that_is_not_a_map_refuses_the_release(): void
    {
        $this->replay();
        file_put_contents($this->dir . '/Database/migrations.inventory.json', json_encode(['migrations' => ['2025_05_06_134101_demo_replays_add_indexes' => $this->wrapper], 'replays' => 'all of them']));

        $this->assertStringContainsString('the `replays` entry of Modules/Demo/Database/migrations.inventory.json is not a map', $this->refusal());
    }

    public function test_a_module_with_replays_and_no_replays_map_is_refused(): void
    {
        // an opt-in check in the signer is switched off by deleting the key; the release requires the map (the base check stays opt-in)
        $this->replay("<?php\n// nobody recorded this replay yet\n");
        file_put_contents($this->dir . '/Database/migrations.inventory.json', json_encode(['migrations' => ['2025_05_06_134101_demo_replays_add_indexes' => $this->wrapper]]));

        $why = $this->refusal();
        $this->assertStringContainsString('Modules/Demo/Database/Replays holds 1 replay(s) and Modules/Demo/Database/migrations.inventory.json has no `replays` map', $why);
        $this->assertStringContainsString('--write --module=Demo', $why);
    }

    public function test_a_module_with_replays_only_and_no_inventory_is_refused(): void
    {
        mkdir($this->dir . '/Database/Replays', 0777, true);
        file_put_contents($this->dir . '/Database/Replays/2025_05_06_134100_add_indexes.php', "<?php\n// a replay with no wrapper here\n");

        $this->assertStringContainsString('Modules/Demo/Database/migrations.inventory.json is missing or unreadable', $this->refusal());
    }

    public function test_a_checkout_with_crlf_line_ends_matches_the_hash_the_inventory_tool_wrote(): void
    {
        $this->migration('2026_12_01_100000_create_the_demo_table', "<?php\r\n// create\r\n");
        $this->inventory(['2026_12_01_100000_create_the_demo_table' => hash('sha256', "<?php\n// create\n")]);

        $this->assertSame('1.0.1', $this->sign()['version']);
    }
}
