<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Features\FeatureInstaller;
use App\Features\FeatureInstallRefused;
use App\Features\FirstPartyCatalogue;
use App\Features\ModuleHashMemo;
use PHPUnit\Framework\TestCase;

/**
 * The attacks on the remembered content hash that a real clock allows: it runs on the real clock (the files age by sleeping), so the
 * racy rule and ctime are exercised as they are on a server. Linux behaviour: on Windows ctime is the creation time, so those cases return early.
 */
final class ModuleHashMemoAttackTest extends TestCase
{
    private string $root;

    private string $memo;

    private const KEY = 'base64:attack-key';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/memo-attack-' . bin2hex(random_bytes(5));
        $this->memo = $this->root . '-memo.json';
        mkdir($this->root . '/Mod/Http', 0777, true);
        file_put_contents($this->root . '/Mod/feature.json', json_encode(['contract' => '2.1', 'slug' => 'zz_attack', 'kind' => 'feature', 'version' => '1.0.0']));
        file_put_contents($this->root . '/Mod/Http/A.php', "<?php\n// aaaa\n");
        file_put_contents($this->root . '/Mod/Http/B.php', "<?php\n// bbbb\n");
        file_put_contents($this->root . '/statuses.json', json_encode(['Mod' => true]));
        $this->process();
    }

    protected function tearDown(): void
    {
        ModuleHashMemo::useForTests(null, null);
        $this->rm($this->root);
        @unlink($this->memo);
    }

    private function rm(string $p): void
    {
        if (is_link($p) || is_file($p)) {
            @unlink($p);

            return;
        }
        if (is_dir($p)) {
            foreach (scandir($p) as $f) {
                if ($f !== '.' && $f !== '..') {
                    $this->rm($p . '/' . $f);
                }
            }
            @rmdir($p);
        }
    }

    private function process(?int $now = null): void
    {
        ModuleHashMemo::flush();
        ModuleHashMemo::useForTests($this->memo, self::KEY, $now);
    }

    private function dir(): string
    {
        return $this->root . '/Mod';
    }

    private function catalogue(): FirstPartyCatalogue
    {
        return (new FirstPartyCatalogue(['zz_attack' => ['module' => null, 'sha256' => null]]))
            ->with('zz_attack', 'Mod', FirstPartyCatalogue::contentHash($this->dir()));
    }

    /** the files age past the racy window on the real clock, then a boot remembers the module, then another boot uses the memo */
    private function warm(FirstPartyCatalogue $c): void
    {
        sleep(4);
        $this->assertNull($c->problem('zz_attack', $this->dir()));
        $this->process();
        $this->assertFileExists($this->memo, 'the aged module was remembered');
        $this->assertNull($c->problem('zz_attack', $this->dir()));
        $this->process();
    }

    private function refusedLater(FirstPartyCatalogue $c): bool
    {
        sleep(4);   // past the racy window: only the fingerprint may notice
        $this->process();

        return $c->problem('zz_attack', $this->dir()) !== null;
    }

    private function onLinux(): bool
    {
        return PHP_OS_FAMILY !== 'Windows';
    }

    public function test_same_size_edit_with_the_mtime_put_back_is_seen_by_ctime(): void
    {
        if (! $this->onLinux()) {
            $this->assertTrue(true);

            return;
        }
        $c = $this->catalogue();
        $this->warm($c);
        $f = $this->dir() . '/Http/A.php';
        $m = filemtime($f);
        file_put_contents($f, "<?php\n// evil\n");   // same size, in place: same inode
        touch($f, $m);
        $this->assertTrue($this->refusedLater($c));
    }

    public function test_a_symlink_added_after_the_memo_is_refused(): void
    {
        if (! $this->onLinux()) {
            $this->assertTrue(true);

            return;
        }
        $c = $this->catalogue();
        $this->warm($c);
        $this->assertTrue(symlink($this->dir() . '/feature.json', $this->dir() . '/Http/L.php'));
        $this->assertTrue($this->refusedLater($c));
        $this->assertNull(ModuleHashMemo::fingerprint((string) realpath($this->dir())));
    }

    public function test_a_file_swapped_by_rename_with_the_same_size_and_mtime_is_refused(): void
    {
        $c = $this->catalogue();
        $this->warm($c);
        $f = $this->dir() . '/Http/A.php';
        $m = filemtime($f);
        file_put_contents($f . '.new', "<?php\n// evil\n");
        touch($f . '.new', $m);
        rename($f . '.new', $f);
        $this->assertTrue($this->refusedLater($c));
    }

    public function test_the_fingerprint_does_not_collide_when_a_folder_name_carries_a_line_of_another_file(): void
    {
        if (! $this->onLinux()) {
            $this->assertTrue(true);

            return;
        }
        $f = $this->dir() . '/F.php';
        file_put_contents($f, "<?php\n// guard\n");
        mkdir($this->dir() . '/G');
        $c = $this->catalogue();
        $this->warm($c);
        $root = (string) realpath($this->dir());
        $before = ModuleHashMemo::fingerprint($root);
        $st = lstat($f);
        $gst = lstat($this->dir() . '/G');
        // the folder name is exactly the text a line-per-entry fingerprint would print for F.php (in every format it ever had)
        $old = 'F.php|' . $st['mode'] . '|' . $st['size'] . '|' . $st['mtime'] . '|' . $st['ctime'] . '|' . $st['ino'];
        $ser = serialize(['f', 'F.php', $st['mode'], $st['size'], $st['mtime'], $st['ctime'], $st['ino']]);
        unlink($f);
        foreach ([$old, $ser] as $name) {
            $target = $this->dir() . '/' . $name . "\nG";
            @rename($this->dir() . '/G', $target);
            $this->assertNotSame($before, ModuleHashMemo::fingerprint($root), 'deleting F.php must change the fingerprint whatever a folder is called');
            rename($target, $this->dir() . '/G');
        }
        $this->assertSame($gst['ino'], lstat($this->dir() . '/G')['ino']);
        $this->assertTrue($this->refusedLater($c));
    }

    public function test_the_ctime_of_a_changed_file_is_part_of_the_fingerprint(): void
    {
        if (! $this->onLinux()) {
            $this->assertTrue(true);

            return;
        }
        sleep(1);
        $a = ModuleHashMemo::fingerprint((string) realpath($this->dir()));
        $f = $this->dir() . '/Http/A.php';
        $m = filemtime($f);
        $s = filesize($f);
        sleep(1);
        chmod($f, 0600);
        chmod($f, 0644);   // the mode is back: only ctime moved
        touch($f, $m);
        $this->assertSame($s, filesize($f));
        $this->assertNotSame($a, ModuleHashMemo::fingerprint((string) realpath($this->dir())));
    }

    public function test_the_racy_window_includes_its_border_and_the_folders(): void
    {
        $root = (string) realpath($this->dir());
        $newest = 0;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($it as $e) {
            $st = lstat($e->getPathname());
            $newest = max($newest, $st['mtime'], $st['ctime']);
        }
        $this->process($newest + 3);   // the newest change is exactly 3 seconds old
        $racy = false;
        ModuleHashMemo::fingerprint($root, $racy);
        $this->assertTrue($racy, 'a change exactly at the border is still racy');
        $this->process($newest + 4);
        ModuleHashMemo::fingerprint($root, $racy);
        $this->assertFalse($racy);

        // only a FOLDER is new: its mtime alone keeps the tree racy
        touch($this->dir() . '/Http', $newest + 1000);
        $this->process($newest + 1002);
        ModuleHashMemo::fingerprint($root, $racy);
        $this->assertTrue($racy, 'a folder changed a moment ago makes the tree racy');
    }

    public function test_the_racy_window_counts_the_ctime_of_a_file_whose_mtime_is_old(): void
    {
        if (! $this->onLinux()) {
            $this->assertTrue(true);

            return;
        }
        $root = (string) realpath($this->dir());
        $f = $this->dir() . '/Http/A.php';
        sleep(2);
        touch($f, time() - 5000);   // an old mtime, and a ctime of now: the folders and the other files are 2 seconds older
        $fileCtime = lstat($f)['ctime'];
        $others = max(lstat($this->dir())['ctime'], lstat($this->dir() . '/Http')['ctime'], lstat($this->dir() . '/Http/B.php')['ctime'], lstat($this->dir() . '/feature.json')['ctime']);
        $this->assertGreaterThan($others, $fileCtime);
        $racy = false;
        $this->process($fileCtime + 3);
        ModuleHashMemo::fingerprint($root, $racy);
        $this->assertTrue($racy, 'only the ctime of one file is inside the window');
    }

    public function test_a_failed_lstat_or_an_unreadable_folder_gives_no_fingerprint(): void
    {
        $root = (string) realpath($this->dir());
        $this->assertNotNull(ModuleHashMemo::fingerprint($root));
        ModuleHashMemo::hooksForTests(fn (string $p) => str_ends_with($p, 'A.php') ? false : lstat($p), null);
        $this->assertNull(ModuleHashMemo::fingerprint($root), 'a file that cannot be stat-ed is not skipped');
        ModuleHashMemo::hooksForTests(null, null);
        $this->assertNull(ModuleHashMemo::fingerprint($this->dir() . '/feature.json'), 'a path that cannot be listed is not an empty module');
        $this->assertNull(ModuleHashMemo::fingerprint($this->root . '/nowhere'));
    }

    public function test_the_fingerprint_is_taken_before_the_content_is_read(): void
    {
        $c = $this->catalogue();
        sleep(4);
        $f = $this->dir() . '/Http/A.php';
        // the module is changed right AFTER its content was hashed: what is remembered must be the tree as it was before
        ModuleHashMemo::hooksForTests(null, function () use ($f) {
            file_put_contents($f, "<?php\n// evil and longer\n");
        });
        $this->assertNull($c->problem('zz_attack', $this->dir()));
        ModuleHashMemo::hooksForTests(null, null);
        $this->process();
        $this->assertTrue($this->refusedLater($c));
    }

    /** a memo, signed under the right key, that vouches for the signed hash of a folder that was changed */
    private function forgeFor(FirstPartyCatalogue $c): void
    {
        $signed = $c->entry('zz_attack')['sha256'];
        file_put_contents($this->dir() . '/Http/A.php', "<?php\n// evil and longer\n");
        sleep(4);
        $fp = ModuleHashMemo::fingerprint((string) realpath($this->dir()));
        $this->assertNotNull($fp);
        $real = str_replace('\\', '/', (string) realpath($this->dir()));
        $body = json_encode([$real => ['fp' => $fp, 'hash' => $signed]], JSON_UNESCAPED_SLASHES);
        file_put_contents($this->memo, json_encode(['v' => 1, 'mac' => hash_hmac('sha256', (string) $body, self::KEY), 'body' => $body], JSON_UNESCAPED_SLASHES));
        $this->process();
    }

    public function test_the_upgrade_gate_does_not_believe_a_forged_memo(): void
    {
        $c = $this->catalogue();
        $this->forgeFor($c);
        $installer = new FeatureInstaller($this->root, $this->root . '/statuses.json', null, $c);
        // feature:upgrade asks exactly this before it runs the migrations and the UpgradeTasks of the module
        $this->assertStringContainsString('does not match the signed hash', (string) $installer->signatureProblem('zz_attack'));
    }

    public function test_the_signed_first_party_check_before_module_code_does_not_believe_a_forged_memo(): void
    {
        $c = $this->catalogue();
        $this->forgeFor($c);
        $installer = new FeatureInstaller($this->root, $this->root . '/statuses.json', null, $c);
        $m = new \ReflectionMethod(FeatureInstaller::class, 'isSignedFirstParty');
        $m->setAccessible(true);
        $this->assertFalse($m->invoke($installer, 'zz_attack'));
    }

    public function test_apply_does_not_believe_a_forged_memo(): void
    {
        $c = $this->catalogue();
        $this->forgeFor($c);
        $installer = new FeatureInstaller($this->root, $this->root . '/statuses.json', null, $c);
        $this->expectException(FeatureInstallRefused::class);
        $installer->apply(['errors' => [], 'order' => ['zz_attack'], 'steps' => ['zz_attack' => ['module' => 'Mod']]]);
    }
}
