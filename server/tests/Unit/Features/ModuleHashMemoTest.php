<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Features\FirstPartyCatalogue;
use App\Features\ModuleHashMemo;
use PHPUnit\Framework\TestCase;

/**
 * The boot remembers the content hash of a signed module between processes. The remembered hash may never let a changed module in:
 * every change is a different fingerprint, and a memo file nobody with the key wrote is not read.
 */
final class ModuleHashMemoTest extends TestCase
{
    private string $root;

    private string $memo;

    private const KEY = 'base64:test-key-for-the-memo';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/hash-memo-' . bin2hex(random_bytes(5));
        $this->memo = $this->root . '-memo.json';
        mkdir($this->root . '/ExampleFeature/Http', 0777, true);
        file_put_contents($this->root . '/ExampleFeature/feature.json', "{\n\"slug\": \"example_feature\"\n}\n");
        file_put_contents($this->root . '/ExampleFeature/Http/A.php', "<?php\n// aaaa\n");
        file_put_contents($this->root . '/ExampleFeature/Http/B.php', "<?php\n// bbbb\n");
        ModuleHashMemo::useForTests($this->memo, self::KEY, time() + 3600);
    }

    protected function tearDown(): void
    {
        ModuleHashMemo::useForTests(null, null);
        $this->rm($this->root);
        @unlink($this->memo);
    }

    private function rm(string $p): void
    {
        if (is_dir($p)) {
            foreach (scandir($p) as $f) {
                if ($f !== '.' && $f !== '..') {
                    $this->rm($p . '/' . $f);
                }
            }
            @rmdir($p);
        } elseif (is_file($p)) {
            @unlink($p);
        }
    }

    private function dir(): string
    {
        return $this->root . '/ExampleFeature';
    }

    private function signed(): FirstPartyCatalogue
    {
        return (new FirstPartyCatalogue(['example_feature' => ['module' => null, 'sha256' => null]]))
            ->with('example_feature', 'ExampleFeature', FirstPartyCatalogue::contentHash($this->dir()));
    }

    /** a boot of a new process: the memo is read from the file again */
    private function newProcess(): void
    {
        ModuleHashMemo::flush();
        ModuleHashMemo::useForTests($this->memo, self::KEY, time() + 3600);
    }

    /** the memo that a boot wrote, then a changed module, in a later process */
    private function warmThenChange(callable $change): ?string
    {
        $c = $this->signed();
        $this->assertNull($c->problem('example_feature', $this->dir()));
        $this->newProcess();
        $this->assertFileExists($this->memo);
        $this->assertNull($c->problem('example_feature', $this->dir()), 'the untouched module passes from the memo');
        $change();
        $this->newProcess();

        return $c->problem('example_feature', $this->dir());
    }

    public function test_the_memo_is_what_answers_the_second_process(): void
    {
        $real = FirstPartyCatalogue::contentHash($this->dir());
        $this->assertSame($real, ModuleHashMemo::hashOf($this->dir()));
        $this->newProcess();
        // a memo written under the key for another hash is believed: proof that the second process never read the files
        $doc = $this->forge(['fp' => ModuleHashMemo::fingerprint((string) realpath($this->dir())), 'hash' => str_repeat('a', 64)], self::KEY);
        file_put_contents($this->memo, $doc);
        $this->newProcess();
        $this->assertSame(str_repeat('a', 64), ModuleHashMemo::hashOf($this->dir()));
    }

    public function test_a_file_changed_in_content_and_size_is_refused(): void
    {
        $why = $this->warmThenChange(fn () => file_put_contents($this->dir() . '/Http/A.php', "<?php\n// evil code appended\n"));
        $this->assertStringContainsString('does not match the signed hash', (string) $why);
    }

    public function test_a_file_changed_in_content_only_with_a_new_mtime_is_refused(): void
    {
        $why = $this->warmThenChange(function () {
            file_put_contents($this->dir() . '/Http/A.php', "<?php\n// zzzz\n");   // same size
            touch($this->dir() . '/Http/A.php', time() + 120);
        });
        $this->assertStringContainsString('does not match the signed hash', (string) $why);
    }

    public function test_a_file_added_is_refused(): void
    {
        $why = $this->warmThenChange(fn () => file_put_contents($this->dir() . '/Http/C.php', "<?php\n"));
        $this->assertStringContainsString('does not match the signed hash', (string) $why);
    }

    public function test_a_file_removed_is_refused(): void
    {
        $why = $this->warmThenChange(fn () => unlink($this->dir() . '/Http/B.php'));
        $this->assertStringContainsString('does not match the signed hash', (string) $why);
    }

    public function test_a_file_added_in_a_new_folder_is_refused(): void
    {
        $why = $this->warmThenChange(function () {
            mkdir($this->dir() . '/Sneaky');
            file_put_contents($this->dir() . '/Sneaky/x.php', "<?php\n");
        });
        $this->assertStringContainsString('does not match the signed hash', (string) $why);
    }

    public function test_a_file_that_is_not_shipped_still_changes_the_fingerprint_but_not_the_hash(): void
    {
        $c = $this->signed();
        $this->assertNull($c->problem('example_feature', $this->dir()));
        $this->newProcess();
        mkdir($this->dir() . '/tests');
        file_put_contents($this->dir() . '/tests/x.php', "<?php\n");
        $this->assertNull($c->problem('example_feature', $this->dir()), 'the full hash ignores tests/: the module is still the signed one');
    }

    public function test_a_planted_memo_with_no_valid_mac_is_ignored(): void
    {
        $c = $this->signed();
        $signedHash = FirstPartyCatalogue::contentHash($this->dir());
        file_put_contents($this->dir() . '/Http/A.php', "<?php\n// evil\n");
        $fp = ModuleHashMemo::fingerprint((string) realpath($this->dir()));
        $this->assertNotNull($fp);
        $real = str_replace('\\', '/', (string) realpath($this->dir()));
        $entry = ['fp' => $fp, 'hash' => $signedHash];
        $body = json_encode([$real => $entry], JSON_UNESCAPED_SLASHES);

        $planted = [
            'forged mac' => json_encode(['v' => 1, 'mac' => str_repeat('0', 64), 'body' => $body]),
            'mac under another key' => $this->forge($entry, 'another-key'),
            'no mac' => json_encode(['v' => 1, 'body' => $body]),
            'not json' => '<?php die("x");',
            'empty' => '',
        ];
        foreach ($planted as $label => $content) {
            file_put_contents($this->memo, $content);
            $this->newProcess();
            $this->assertStringContainsString('does not match the signed hash', (string) $c->problem('example_feature', $this->dir()), $label);
        }
    }

    public function test_an_old_valid_memo_put_back_does_not_describe_the_changed_folder(): void
    {
        $c = $this->signed();
        $this->assertNull($c->problem('example_feature', $this->dir()));
        $this->newProcess();
        $memoOfTheGoodTree = (string) file_get_contents($this->memo);
        file_put_contents($this->dir() . '/Http/A.php', "<?php\n// evil and longer\n");
        // the old (valid) memo of the good tree is put back: its fingerprint no longer describes the folder
        file_put_contents($this->memo, $memoOfTheGoodTree);
        $this->newProcess();
        $this->assertStringContainsString('does not match the signed hash', (string) $c->problem('example_feature', $this->dir()));
    }

    public function test_a_tree_written_in_the_last_seconds_is_hashed_in_full_and_not_remembered(): void
    {
        ModuleHashMemo::useForTests($this->memo, self::KEY);   // the real clock: the files above were written a moment ago
        $c = $this->signed();
        $this->assertNull($c->problem('example_feature', $this->dir()));
        ModuleHashMemo::flush();
        $this->assertFileDoesNotExist($this->memo);
        // the same-size rewrite in the same second that a stat-only memo could not see
        file_put_contents($this->dir() . '/Http/A.php', "<?php\n// evil\n");
        $this->assertStringContainsString('does not match the signed hash', (string) $c->problem('example_feature', $this->dir()));
    }

    public function test_no_memo_file_means_a_full_hash(): void
    {
        $c = $this->signed();
        @unlink($this->memo);
        $this->newProcess();
        $this->assertNull($c->problem('example_feature', $this->dir()));
        file_put_contents($this->dir() . '/Http/A.php', "<?php\n// evil!\n");
        @unlink($this->memo);
        $this->newProcess();
        $this->assertStringContainsString('does not match the signed hash', (string) $c->problem('example_feature', $this->dir()));
    }

    public function test_without_a_key_nothing_is_remembered_or_read(): void
    {
        ModuleHashMemo::useForTests($this->memo, '', time() + 3600);
        $c = $this->signed();
        $this->assertNull($c->problem('example_feature', $this->dir()));
        ModuleHashMemo::flush();
        $this->assertFileDoesNotExist($this->memo);
        // a memo anybody could sign with the empty key is not believed either
        file_put_contents($this->memo, $this->forge(['fp' => ModuleHashMemo::fingerprint((string) realpath($this->dir())), 'hash' => str_repeat('c', 64)], ''));
        ModuleHashMemo::useForTests($this->memo, '', time() + 3600);
        $this->assertSame(FirstPartyCatalogue::contentHash($this->dir()), ModuleHashMemo::hashOf($this->dir()));
    }

    public function test_a_full_pass_does_not_read_the_memo(): void
    {
        $this->assertNotNull(ModuleHashMemo::hashOf($this->dir()));
        $this->newProcess();
        file_put_contents($this->memo, $this->forge(['fp' => ModuleHashMemo::fingerprint((string) realpath($this->dir())), 'hash' => str_repeat('b', 64)], self::KEY));
        $this->newProcess();
        $real = FirstPartyCatalogue::contentHash($this->dir());
        $this->assertSame($real, ModuleHashMemo::withoutMemo(fn () => ModuleHashMemo::hashOf($this->dir())));
        // and it rewrote what the memo says about the folder
        $this->newProcess();
        $this->assertSame($real, ModuleHashMemo::hashOf($this->dir()));
    }

    /** a memo file for the folder of this test with one entry, signed under $key */
    private function forge(array $entry, string $key): string
    {
        $real = str_replace('\\', '/', (string) realpath($this->dir()));
        $body = json_encode([$real => $entry], JSON_UNESCAPED_SLASHES);

        return json_encode(['v' => 1, 'mac' => hash_hmac('sha256', (string) $body, $key), 'body' => $body], JSON_UNESCAPED_SLASHES);
    }
}
