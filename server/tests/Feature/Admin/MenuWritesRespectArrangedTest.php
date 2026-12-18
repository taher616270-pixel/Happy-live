<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use PHPUnit\Framework\TestCase;

/**
 * The menu order the admin sets survives every update. `admin_menu.arranged` (added 2026_11_05_000000) marks a row the admin
 * moved, renamed or hid. A migration, replay, upgrade task or seeder dated from then on that MOVES existing rows (writes `order` or `parent_id` in
 * an update, or shifts `order` with increment/decrement) must filter on `arranged`. Older migrations ran before the column and before any admin
 * could arrange, so they are out of scope; a file with no date (upgrade tasks, seeders) is always in.
 *
 * Ratchet: tests/baselines/menu-writes-arranged-ratchet.json lists the files that still break the rule. A new offender fails here; a listed
 * file that was fixed must be removed from the list (so it cannot regress).
 */
final class MenuWritesRespectArrangedTest extends TestCase
{
    private const FIRST = '2026_11_05_000000';

    /** @return bool true when the source moves existing admin_menu rows and never mentions arranged */
    public static function breaksTheRule(string $basename, string $source): bool
    {
        if (preg_match('/admin_menu|menu_table/', $source) !== 1) {
            return false;
        }
        if (preg_match('/^(\d{4}_\d{2}_\d{2}_\d{6})_/', $basename, $m) === 1 && strcmp($m[1], self::FIRST) < 0) {
            return false;
        }
        $moves = preg_match('/->update\(\s*\[[^;]*?[\'"](?:order|parent_id)[\'"]\s*=>/s', $source) === 1
            || preg_match('/->(?:increment|decrement)\(\s*[\'"]order[\'"]/', $source) === 1;

        return $moves && ! str_contains($source, 'arranged');
    }

    /** @return list<string> repo-relative paths */
    private static function files(): array
    {
        $root = str_replace(chr(92), '/', dirname(__DIR__, 3));
        $dirs = array_merge(
            [$root . '/database/migrations', $root . '/database/seeders'],
            glob($root . '/Modules/*/Database/{Migrations,Replays,UpgradeTasks,Seeders}', GLOB_BRACE | GLOB_ONLYDIR) ?: [],
        );
        $out = [];
        foreach ($dirs as $d) {
            if (! is_dir($d)) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($d, \FilesystemIterator::SKIP_DOTS)) as $f) {
                if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
                    $out[] = ltrim(substr(str_replace(chr(92), '/', $f->getPathname()), strlen($root)), '/');
                }
            }
        }
        sort($out);

        return $out;
    }

    public function test_the_detector_sees_the_broken_shapes_and_lets_the_right_ones_pass(): void
    {
        $update = "<?php DB::table('admin_menu')->where('id', \$id)->update([\n 'parent_id' => \$s,\n 'order' => 3,\n]);";
        $shift = "<?php DB::table('admin_menu')->where('parent_id', 0)->increment('order');";
        $this->assertTrue(self::breaksTheRule('2026_11_10_000000_x.php', $update), 'a move by update');
        $this->assertTrue(self::breaksTheRule('2026_11_10_000000_x.php', $shift), 'a shift by increment');
        $this->assertTrue(self::breaksTheRule('RetireTheThing.php', $update), 'an upgrade task has no date: always in');
        $this->assertFalse(self::breaksTheRule('2026_11_10_000000_x.php', $update . "\n// ->where('arranged', 0)"), 'it filters on arranged');
        $this->assertFalse(self::breaksTheRule('2026_10_29_000000_x.php', $update), 'older than the column');
        $this->assertFalse(self::breaksTheRule('2026_11_10_000000_x.php', "<?php DB::table('admin_menu')->where('id', 1)->update(['title' => 'a']);"), 'a title is not a move');
        $this->assertFalse(self::breaksTheRule('2026_11_10_000000_x.php', "<?php DB::table('other')->update(['order' => 1]);"), 'another table');
    }

    public function test_no_new_migration_or_task_moves_menu_rows_without_looking_at_arranged_and_the_baseline_only_shrinks(): void
    {
        $base = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/baselines/menu-writes-arranged-ratchet.json'), true);
        $listed = \Tests\Concerns\RecordedFilesOfThisTree::paths((array) ($base['files'] ?? []), dirname(__DIR__, 3));

        $found = [];
        foreach (self::files() as $rel) {
            if (self::breaksTheRule(basename($rel), (string) file_get_contents(dirname(__DIR__, 3) . '/' . $rel))) {
                $found[] = $rel;
            }
        }

        $this->assertSame([], array_values(array_diff($found, $listed)), 'moves menu rows without a filter on admin_menu.arranged: skip the rows the admin arranged (where arranged = 0), then run');
        $this->assertSame([], array_values(array_diff($listed, $found)), 'fixed (or gone): remove it from tests/baselines/menu-writes-arranged-ratchet.json');
    }
}
