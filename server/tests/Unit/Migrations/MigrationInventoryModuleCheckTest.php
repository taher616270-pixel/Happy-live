<?php

declare(strict_types=1);

namespace Tests\Unit\Migrations;

use PHPUnit\Framework\TestCase;

/**
 * A feature was refused at signing (5 replays not in its inventory) after a green feature run, because the inventory
 * check is a base test a feature run never ran. ci-feature.sh now runs `php tools/migrations/inventory.php --module=<X>` on what it
 * installed: the module under test fails on its own problems only; a required feature's (or the base's) are printed as findings.
 */
final class MigrationInventoryModuleCheckTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = str_replace('\\', '/', sys_get_temp_dir()) . '/inventory-module-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/database/migrations', 0777, true);
        mkdir($this->root . '/tools/migrations', 0777, true);
        copy(dirname(__DIR__, 3) . '/tools/migrations/inventory.php', $this->root . '/tools/migrations/inventory.php');
        file_put_contents($this->root . '/tools/migrations/inventory.json', json_encode(['normalization' => 'n', 'known_duplicates' => [], 'migrations' => []]));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    private function put(string $rel, string $body): string
    {
        is_dir(dirname("{$this->root}/{$rel}")) || mkdir(dirname("{$this->root}/{$rel}"), 0777, true);
        file_put_contents("{$this->root}/{$rel}", $body);

        return hash('sha256', str_replace("\r\n", "\n", $body));
    }

    /** a module with one recorded migration, and (optionally) one replay, recorded in a `replays` map or not */
    private function module(string $name, ?bool $replayRecorded = null): void
    {
        $m = $this->put("Modules/{$name}/Database/Migrations/2026_01_01_000001_create_{$name}.php", "<?php\n// {$name}\n");
        $doc = ['normalization' => 'n', 'migrations' => ["2026_01_01_000001_create_{$name}" => $m]];
        if ($replayRecorded !== null) {
            $r = $this->put("Modules/{$name}/Database/Replays/2025_05_06_134100_add_indexes.php", "<?php\n// replay of {$name}\n");
            if ($replayRecorded) {
                $doc['replays'] = ['2025_05_06_134100_add_indexes' => $r];
            } else {
                $doc['replays'] = [];
            }
        }
        file_put_contents("{$this->root}/Modules/{$name}/Database/migrations.inventory.json", json_encode($doc));
    }

    /** @return array{int, string, string} exit code, stdout, stderr */
    private function check(string ...$args): array
    {
        $p = proc_open(array_merge([PHP_BINARY, $this->root . '/tools/migrations/inventory.php'], $args), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $this->root);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);

        return [proc_close($p), $out, $err];
    }

    public function test_a_clean_module_next_to_a_clean_one_is_ok(): void
    {
        $this->module('Alpha', true);
        $this->module('Beta');
        [$rc, $out, $err] = $this->check('--module=Beta');
        $this->assertSame(0, $rc, $out . $err);
        $this->assertStringContainsString('inventory of Modules/Beta OK', $out);
        $this->assertSame('', $err);
    }

    public function test_the_module_under_test_fails_on_its_own_unrecorded_replay(): void
    {
        $this->module('Alpha', false);   // games_utd's shape: a `replays` map that misses a replay on disk
        $this->module('Beta');
        [$rc, $out, $err] = $this->check('--module=Alpha');
        $this->assertSame(1, $rc, $out . $err);
        $this->assertStringContainsString('NEW: replay Modules/Alpha/Database/Replays/2025_05_06_134100_add_indexes.php is not in the replays of Modules/Alpha/Database/migrations.inventory.json', $err);
        $this->assertStringContainsString('1 problem(s) of Modules/Alpha', $out);
    }

    public function test_a_required_module_s_problem_is_a_finding_not_a_failure(): void
    {
        $this->module('Alpha', false);
        $this->module('Beta');
        [$rc, $out, $err] = $this->check('--module=Beta');
        $this->assertSame(0, $rc, $out . $err);
        $this->assertStringContainsString('DEPENDENCY FINDING (not Modules/Beta): NEW: replay Modules/Alpha/Database/Replays/2025_05_06_134100_add_indexes.php', $out);
        $this->assertStringContainsString('inventory of Modules/Beta OK', $out);
        $this->assertSame('', $err);
        // the check of the whole tree still fails on it
        $this->assertSame(1, $this->check()[0]);
    }

    public function test_the_module_s_own_unrecorded_or_edited_migration_and_a_missing_one_it_records_fail_it(): void
    {
        $this->module('Alpha');
        $this->module('Beta');
        $this->put('Modules/Alpha/Database/Migrations/2026_01_02_000001_new_one.php', "<?php\n// never recorded\n");
        $this->put('Modules/Alpha/Database/Migrations/2026_01_01_000001_create_Alpha.php', "<?php\n// edited after it ran\n");
        $this->put('Modules/Beta/Database/Migrations/2026_01_02_000002_beta_new.php', "<?php\n// Beta's own\n");
        $doc = json_decode((string) file_get_contents("{$this->root}/Modules/Alpha/Database/migrations.inventory.json"), true);
        $doc['migrations']['2026_01_03_000001_gone'] = str_repeat('a', 64);
        file_put_contents("{$this->root}/Modules/Alpha/Database/migrations.inventory.json", json_encode($doc));

        [$rc, $out, $err] = $this->check('--module=Alpha');
        $this->assertSame(1, $rc, $out . $err);
        $this->assertStringContainsString("NEW: migration '2026_01_02_000001_new_one' (Modules/Alpha/", $err);
        $this->assertStringContainsString("CHANGED: migration '2026_01_01_000001_create_Alpha' at Modules/Alpha/", $err);
        $this->assertStringContainsString("MISSING: migration '2026_01_03_000001_gone'", $err);
        $this->assertStringContainsString('3 problem(s) of Modules/Alpha', $out);
        $this->assertStringNotContainsString('beta_new', $err, "Beta's migration is not Alpha's");
        $this->assertStringContainsString("DEPENDENCY FINDING (not Modules/Alpha): NEW: migration '2026_01_02_000002_beta_new'", $out);
    }

    /** The strict rule of the signer (replays and no `replays` map) comes later, after the owners record theirs: a line, not red */
    public function test_replays_without_a_map_are_a_line_for_now(): void
    {
        $this->module('Alpha');
        $this->put('Modules/Alpha/Database/Replays/2025_05_06_134100_add_indexes.php', "<?php\n// replay\n");
        [$rc, $out, $err] = $this->check('--module=Alpha');
        $this->assertSame(0, $rc, $out . $err);
        $this->assertStringContainsString('replays of Modules/Alpha not checked yet (no `replays` map in its inventory): the release signer refuses this', $out);
    }

    /** The check of one module reads only; every inventory file stays byte-identical, with the same mtime */
    public function test_the_check_of_one_module_writes_nothing(): void
    {
        $this->module('Alpha', false);
        $this->module('Beta');
        $this->put('Modules/Beta/Database/Migrations/2026_01_02_000002_beta_new.php', "<?php\n// Beta's own, never recorded\n");
        $files = ['tools/migrations/inventory.json', 'Modules/Alpha/Database/migrations.inventory.json', 'Modules/Beta/Database/migrations.inventory.json'];
        $before = [];
        foreach ($files as $f) {
            touch("{$this->root}/{$f}", 1_700_000_000);
            $before[$f] = [(string) file_get_contents("{$this->root}/{$f}"), 1_700_000_000];
        }

        $this->assertSame(1, $this->check('--module=Beta')[0]);
        $this->assertSame(1, $this->check('--module=Alpha')[0]);

        clearstatcache();
        foreach ($files as $f) {
            $this->assertSame($before[$f][0], (string) file_get_contents("{$this->root}/{$f}"), "{$f} changed");
            $this->assertSame($before[$f][1], filemtime("{$this->root}/{$f}"), "{$f} was written");
        }
        $this->assertSame(['tools/migrations/inventory.json'], array_map(
            fn (string $p): string => substr($p, strlen($this->root) + 1),
            glob("{$this->root}/tools/migrations/*.json") ?: []
        ), 'no new inventory file');
    }

    /** Modules/Games/ must not catch Modules/GamesUtd/ (the trailing `/` of the match) */
    public function test_a_module_is_not_blamed_for_one_whose_name_starts_with_its_own(): void
    {
        $this->module('Games');
        $this->module('GamesUtd', false);
        [$rc, $out, $err] = $this->check('--module=Games');
        $this->assertSame(0, $rc, $out . $err);
        $this->assertSame('', $err);
        $this->assertStringContainsString('DEPENDENCY FINDING (not Modules/Games): NEW: replay Modules/GamesUtd/Database/Replays/2025_05_06_134100_add_indexes.php', $out);
        $this->assertStringContainsString('inventory of Modules/Games OK', $out);
        $this->assertSame(1, $this->check('--module=GamesUtd')[0]);
    }

    public function test_a_module_that_is_not_a_folder_is_refused(): void
    {
        [$rc, , $err] = $this->check('--module=Nope');
        $this->assertSame(2, $rc);
        $this->assertStringContainsString('--module=Nope is not a folder of Modules/', $err);
    }

    public function test_the_feature_run_checks_the_module_it_installed_before_its_tests(): void
    {
        $sh = (string) file_get_contents(dirname(__DIR__, 3) . '/ci/jeddah/ci-feature.sh');
        $install = strpos($sh, '[ "$SELF_DONE" = 1 ] || own_install');
        $check = strpos($sh, 'php tools/migrations/inventory.php "--module=$NAME"');
        $tests = strpos($sh, 'step "the feature\'s own tests: Modules/$NAME/Tests"');
        $this->assertNotFalse($install);
        $this->assertNotFalse($check, 'ci-feature.sh must run the inventory check of the module under test');
        $this->assertGreaterThan($install, $check);
        $this->assertLessThan($tests, $check);
        $this->assertStringContainsString('mark inventory "$irc"', $sh);
    }

    /** A module without a `replays` map gets a warning by its name in the run (red later); the grep must match the tool's own line */
    public function test_the_feature_run_warns_by_name_when_the_module_has_no_replays_map(): void
    {
        $this->module('Alpha');
        $this->put('Modules/Alpha/Database/Replays/2025_05_06_134100_add_indexes.php', "<?php\n// replay\n");
        [, $out] = $this->check('--module=Alpha');
        $sh = (string) file_get_contents(dirname(__DIR__, 3) . '/ci/jeddah/ci-feature.sh');
        $this->assertSame(1, preg_match('/^grep -q "(\^replays of Modules\/\$NAME not checked yet)" "\$W\/inventory\.out" && echo "::warning::Modules\/\$NAME has replays/m', $sh, $m), 'ci-feature.sh must warn by name');
        $this->assertMatchesRegularExpression('/' . str_replace('/', '\/', str_replace('$NAME', 'Alpha', $m[1])) . '/m', $out);
    }
}
