<?php

declare(strict_types=1);

namespace Tests\Unit\Migrations;

use App\Features\MigrationCode;
use PHPUnit\Framework\TestCase;

/**
 * The comments of a released migration may be reworded; its code may not. The inventory keeps the hash of the released bytes, and the file passes by
 * its `comment_edits` entry only while its code is the released one, token by token.
 */
final class MigrationCommentEditsTest extends TestCase
{
    private const OLD = "<?php\n\n/** why it was made, and for whom */\nreturn new class\n{\n    public function up(): void\n    {\n        \$a = 'x // y'; // a note\n        DB::table('t')->update(['n' => 1]);\n    }\n};\n";

    private const REWORDED = "<?php\n\n/** why it was made */\nreturn new class\n{\n    public function up(): void\n    {\n        \$a = 'x // y';\n        DB::table('t')->update(['n' => 1]);\n    }\n};\n";

    private const BASE = 'database/migrations/2026_01_01_000001_change_the_t_table.php';

    private const MODULE = 'Modules/Alpha/Database/Migrations/2026_01_02_000001_change_the_u_table.php';

    private const REPLAY = 'Modules/Alpha/Database/Replays/2025_05_06_134100_add_indexes.php';

    private string $root;

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/tools/migrations/inventory.php';
    }

    protected function setUp(): void
    {
        $this->root = str_replace('\\', '/', sys_get_temp_dir()) . '/inventory-comments-' . bin2hex(random_bytes(5));
        $this->put('tools/migrations/inventory.json', json_encode(['normalization' => 'n', 'known_duplicates' => [], 'migrations' => []]));
        foreach ([self::BASE, self::MODULE, self::REPLAY, 'was.php'] as $rel) {
            $this->put($rel, self::OLD);
        }
        \MigrationInventory::write($this->root, \MigrationInventory::build($this->root));
        \MigrationInventory::writeModule($this->root, \MigrationInventory::build($this->root), 'Alpha');
        $this->assertSame([], $this->problems());
    }

    protected function tearDown(): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($this->root);
    }

    private function put(string $rel, string $body): void
    {
        is_dir(dirname("{$this->root}/{$rel}")) || mkdir(dirname("{$this->root}/{$rel}"), 0777, true);
        file_put_contents("{$this->root}/{$rel}", $body);
    }

    private function problems(): array
    {
        return \MigrationInventory::compare($this->root, \MigrationInventory::load($this->root));
    }

    private function record(string $rel, string $was = 'was.php'): string
    {
        try {
            \MigrationInventory::recordCommentEdit($this->root, $rel, "{$this->root}/{$was}");
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }

        return '';
    }

    public function test_reworded_comments_pass_after_they_are_recorded_and_the_released_hash_stays(): void
    {
        foreach ([self::BASE, self::MODULE, self::REPLAY] as $rel) {
            $before = \MigrationInventory::load($this->root);
            $this->put($rel, self::REWORDED);
            $this->assertCount(1, $this->problems(), "$rel: not recorded yet, so it is CHANGED");

            $this->assertSame('', $this->record($rel));

            $this->assertSame([], $this->problems(), $rel);
            $after = \MigrationInventory::load($this->root);
            $this->assertSame([$before['migrations'], $before['replays']], [$after['migrations'], $after['replays']], "$rel: the released hash is kept");
        }
    }

    public function test_a_change_of_the_code_is_refused_with_or_without_an_entry(): void
    {
        $code = str_replace("'n' => 1", "'n' => 2", self::REWORDED);
        $this->put(self::BASE, $code);
        $this->assertStringContainsString('only its comments may change', $this->record(self::BASE));

        $this->put(self::BASE, self::REWORDED);
        $this->assertSame('', $this->record(self::BASE));
        foreach ([$code, str_replace("'x // y'", "'x // z'", self::REWORDED), str_replace("DB::table", "// DB::table", self::REWORDED)] as $body) {
            $this->put(self::BASE, $body);
            $this->assertCount(1, $this->problems());
            $this->assertStringStartsWith("CHANGED: migration '2026_01_01_000001_change_the_t_table'", $this->problems()[0]);
        }
    }

    public function test_the_old_file_must_be_the_released_one(): void
    {
        $this->put(self::BASE, str_replace("'n' => 1", "'n' => 2", self::OLD));
        $this->put('other.php', str_replace("'n' => 1", "'n' => 2", self::REWORDED));

        $this->assertStringContainsString('--was is not the released file', $this->record(self::BASE, 'other.php'));
        $this->assertCount(1, $this->problems());
    }

    public function test_a_write_keeps_the_entries_and_the_released_hashes(): void
    {
        foreach ([self::BASE, self::MODULE, self::REPLAY] as $rel) {
            $this->put($rel, self::REWORDED);
            $this->assertSame('', $this->record($rel));
        }
        $before = \MigrationInventory::load($this->root);

        \MigrationInventory::write($this->root, \MigrationInventory::build($this->root));
        \MigrationInventory::writeModule($this->root, \MigrationInventory::build($this->root), 'Alpha');

        $this->assertEquals($before, \MigrationInventory::load($this->root));
        $this->assertSame([], $this->problems());
    }

    public function test_a_module_cannot_speak_for_a_file_of_the_base(): void
    {
        $this->put(self::BASE, self::REWORDED);
        $file = \MigrationInventory::moduleInventoryPath($this->root, 'Alpha');
        $doc = json_decode((string) file_get_contents($file), true);
        $doc['comment_edits'] = [self::BASE => MigrationCode::hash(self::REWORDED)];
        file_put_contents($file, json_encode($doc));

        $this->assertCount(1, $this->problems());
    }

    public function test_the_code_hash_ignores_comments_and_white_space_only(): void
    {
        $h = fn (string $s): ?string => MigrationCode::hash("<?php\n$s");

        $this->assertSame($h('$a = 1; // x'), $h("/** y */ \$a\n=1; # z"));
        $this->assertSame($h("\$a = 1;\n"), MigrationCode::hash("<?php\r\n\$a = 1;\r\n"));
        foreach ([['$a = "a b";', '$a = "a  b";'], ['#[A] class B {}', 'class B {}'], ['f(1, 2);', 'f(1 /*, 2*/);'], ['return 1 . 2;', 'return 12;'], ["\$a = <<<X\n a // b\n X;", "\$a = <<<X\n a // c\n X;"]] as [$a, $b]) {
            $this->assertNotNull($h($a));
            $this->assertNotSame($h($a), $h($b), $b);
        }
        $this->assertNull($h('$a = __LINE__;'), 'a comment can move a line');
        $this->assertNull($h('$a = ;'), 'a file that does not parse');
    }
}
