<?php

namespace Tests\Feature\Uploads;

use App\Support\Uploads\ActiveContent;
use App\Support\Uploads\UploadRejected;
use App\Support\Uploads\UploadScope;
use App\Support\Uploads\UploadScopes;
use App\Support\Uploads\Uploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * A real video holds the 3-byte open-echo tag by pure chance; that must not turn a genuine upload into a 422, while a PHP
 * payload hidden behind an image/video header is still refused. Both upload doors are driven with the broken shape built for real.
 */
class BinaryMediaPhpProbeTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private const O = '<' . '?';

    protected function setUp(): void
    {
        parent::setUp();
        UploadScopes::flush();
        Storage::fake('public');
        config(['filesystems.disks.public.driver' => 'local']);
    }

    protected function tearDown(): void
    {
        UploadScopes::flush();
        parent::tearDown();
    }

    private function mp4(string $middle): string
    {
        return "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom" . str_repeat("\x01\x02\x03\xA5", 200) . $middle . str_repeat("\x07\x80\xC3", 300);
    }

    private function upload(string $name, string $bytes): \Illuminate\Testing\TestResponse
    {
        \Laravel\Sanctum\Sanctum::actingAs(\App\Models\User::factory()->create());
        UploadScopes::flush();
        $scope = UploadScopes::register(new UploadScope('probe_scope', 1048576, ['video/mp4', 'image/png', 'image/jpeg'], 'probe'));
        $p = Uploads::presign($scope, $name, str_ends_with($name, '.mp4') ? 'video/mp4' : (str_ends_with($name, '.png') ? 'image/png' : 'image/jpeg'));

        return $this->call('PUT', $p->url, [], [], [], ['CONTENT_TYPE' => 'application/octet-stream'], $bytes);
    }

    public function test_real_mp4_with_chance_echo_tag_in_the_middle_is_accepted_by_the_receiver(): void
    {
        $bytes = $this->mp4(self::O . '=' . "\xC3\x91\x02" . self::O . 'php' . "\x00\x91");

        $this->assertTrue(ActiveContent::inBytes($bytes) === true, 'precondition: the plain probe still flags it');
        $this->upload('clip.mp4', $bytes)->assertSuccessful();
    }

    public function test_real_mp4_with_chance_echo_tag_is_accepted_by_store_and_file_probe(): void
    {
        $bytes = $this->mp4(self::O . '=' . "\xC3\x91\x02");
        $tmp = tempnam(sys_get_temp_dir(), 'bmp');
        file_put_contents($tmp, $bytes);

        $this->assertTrue(ActiveContent::inFile($tmp));
        $this->assertFalse(ActiveContent::inFile($tmp, true));
        unlink($tmp);
    }

    public function test_php_behind_a_jpeg_header_is_refused_by_the_receiver(): void
    {
        $this->upload('a.jpg', "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00" . str_repeat("\x11", 40) . "\xFF\xD9" . self::O . 'php system($_GET[0]);')->assertStatus(422);
        $this->upload('b.jpg', "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00" . "\xFF\xD9" . self::O . '=`$_GET[c]`;')->assertStatus(422);
        $jfif = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00";
        // the shape that got through the printable-run rule: every byte after the tag is a name byte for PHP
        $this->upload('d.jpg', $jfif . self::O . '=`id`;' . "\xFF;")->assertStatus(422);
        $this->upload('e.jpg', $jfif . self::O . '=`id`;?>' . random_bytes(300))->assertStatus(422);
        $this->upload('f.jpg', $jfif . self::O . '=1?>' . "\x00\x91\xC3\x02\xFF\xFE")->assertStatus(422);
        $this->upload('g.jpg', $jfif . self::O . " system('id');")->assertStatus(422);
        $this->upload('h.jpg', $jfif . self::O . '=' . str_repeat(' ', 20000) . '`id`;')->assertStatus(422);
        $this->upload('c.mp4', $this->mp4(self::O . "php\n system('id'); ?>"))->assertStatus(422);
    }

    public function test_php_behind_a_png_is_refused_by_store_but_binary_png_passes(): void
    {
        $scope = UploadScopes::register(new UploadScope('shop_image', 1048576, ['image/png'], 'shop'));
        $tmp = tempnam(sys_get_temp_dir(), 'bmp');

        file_put_contents($tmp, base64_decode(self::PNG) . self::O . 'php echo 1;');
        try {
            Uploads::store(new UploadedFile($tmp, 'a.png', null, null, true), $scope);
            $this->fail('PHP behind a PNG was stored');
        } catch (UploadRejected) {
            $this->assertSame([], Storage::disk('public')->allFiles());
        }

        file_put_contents($tmp, base64_decode(self::PNG));
        $this->assertSame('shop_image', Uploads::store(new UploadedFile($tmp, 'a.png', null, null, true), $scope)->scope);
        unlink($tmp);
    }

    public function test_svg_with_script_is_still_refused_and_non_media_keeps_the_plain_probe(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
        $this->assertTrue(ActiveContent::inBytes($svg, true));
        $this->assertTrue(ActiveContent::inBytes('hello ' . self::O . '= x', false));
        $this->assertTrue(ActiveContent::inBytes('<html>' . $this->mp4(''), true), 'markup in the head window is not relaxed');
        $this->assertTrue(ActiveContent::inBytes('<html>x', true));
    }

    public function test_probe_spanning_a_chunk_boundary_in_a_file_is_still_found(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'bmp');
        file_put_contents($tmp, $this->mp4('') . str_repeat("\x05", 1048576 - strlen($this->mp4('')) - 3) . self::O . 'php system("id");');
        $this->assertTrue(ActiveContent::inFile($tmp, true));
        unlink($tmp);
    }

    public function test_echo_tag_program_straddling_the_chunk_boundary_is_found(): void
    {
        $head = $this->mp4('');
        $tmp = tempnam(sys_get_temp_dir(), 'bmp');
        foreach ([1, 2, 3, 4, 7] as $into) {
            file_put_contents($tmp, $head . str_repeat("\x05", 1048576 - strlen($head) - $into) . self::O . '=`id`;' . "\xFF;?>" . "\x00\x91");
            $this->assertTrue(ActiveContent::inFile($tmp, true), "split after $into bytes of the tag");
        }
        unlink($tmp);
    }

    public function test_short_open_tag_with_white_space_is_refused_in_media_and_random_tags_are_not(): void
    {
        $this->assertTrue(ActiveContent::inBytes("\xFF\xD8\xFF" . self::O . " system('id');", true));
        $this->assertFalse(ActiveContent::inBytes("\xFF\xD8\xFF" . self::O . " \x91\xC3\x02\x00" . self::O . "=\xC3\x91 \x07", true));
    }

    public function test_a_php_extension_anywhere_in_the_object_name_is_refused(): void
    {
        $m = new \ReflectionMethod(\App\Http\Controllers\Api\V1\LocalUploadController::class, 'assertSafeName');
        $c = app(\App\Http\Controllers\Api\V1\LocalUploadController::class);
        foreach (['x.php.jpg', 'x.PHP.jpg', 'x.phtml.png', 'x.phar.mp4', 'x.php5.jpg', 'a/b.pht.jpg', 'x.shtml.png', 'x.php/y.jpg', 'a.phps.jpg', 'x.inc.png', 'x.phps'] as $bad) {
            try {
                $m->invoke($c, $bad);
                $this->fail("$bad was accepted");
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(422, $e->getStatusCode());
            }
        }
        $this->assertSame('image', $m->invoke($c, 'phpoto/clip.jpg'));
        $this->assertSame('image', $m->invoke($c, 'my.photo.jpg'));
        $this->assertSame('video', $m->invoke($c, 'inc/phpx.v2.mp4'));
    }

    public function test_a_file_full_of_open_tags_is_refused_within_bounded_time_and_memory(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'bmp');
        $shapes = [
            'echo tag every 3 bytes' => str_repeat(self::O . '=', 350000),
            'tag then a bad byte' => str_repeat(self::O . "=\x01", 260000),
            'clean 100 byte programs' => str_repeat(self::O . '=' . str_repeat('1;', 49) . "\x00", 10000),
            'comments that never end' => str_repeat(self::O . '=/*' . str_repeat('A', 5000), 200),
            'clean 5 KB programs' => str_repeat(self::O . '=' . str_repeat('1;', 2500) . "\x00", 100),
        ];
        foreach ($shapes as $name => $body) {
            file_put_contents($tmp, $this->mp4('') . $body);
            $t = microtime(true);
            $mem = memory_get_peak_usage(true);
            $this->assertTrue(ActiveContent::inFile($tmp, true), $name);
            $this->assertLessThan(5.0, microtime(true) - $t, "$name took too long");
            $this->assertLessThan(48 * 1048576, memory_get_peak_usage(true) - $mem, "$name used too much memory");
        }

        // strings swallow the bad bytes for a while, but what they make is not a program: cheap, and no verdict
        file_put_contents($tmp, $this->mp4('') . str_repeat(self::O . "='" . str_repeat('A', 3000) . "\x00", 500));
        $t = microtime(true);
        $this->assertFalse(ActiveContent::inFile($tmp, true));
        $this->assertLessThan(5.0, microtime(true) - $t);
        unlink($tmp);
    }

    public function test_a_few_clean_looking_candidates_that_end_in_binary_do_not_flag_a_video(): void
    {
        $body = str_repeat(self::O . '=' . str_repeat('1;', 49) . "\x00", 10) . str_repeat(self::O . '=' . str_repeat('1;', 2500) . "\x00", 10);

        $this->assertFalse(ActiveContent::inBytes($this->mp4($body), true));
    }

    public function test_short_tag_without_white_space_is_a_candidate_but_xml_is_not(): void
    {
        $jfif = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00" . str_repeat("\x11", 600);
        $this->assertTrue(ActiveContent::inBytes($jfif . self::O . "system('id');", true));
        $this->assertTrue(ActiveContent::inBytes($jfif . self::O . '$a=`id`;', true));
        $this->assertTrue(ActiveContent::inBytes($jfif . self::O . "\xFF();", true));
        $this->assertFalse(ActiveContent::inBytes($jfif . self::O . 'xml version="1.0" ?>', true));
        $this->assertFalse(ActiveContent::inBytes($jfif . self::O . 'xml ?>', true));
        $this->assertFalse(ActiveContent::inBytes($jfif . self::O . "Q\x91\x02\x07", true));
    }

    public function test_tags_that_never_become_a_program_pass(): void
    {
        $this->assertFalse(ActiveContent::inBytes($this->mp4(self::O . '= hello world 1 2 3 ' . "\x00"), true), 'syntax error without a bad byte');
        $this->assertFalse(ActiveContent::inBytes($this->mp4(self::O . '=' . str_repeat(' ', 100) . '/* c */' . "\x02\x91"), true), 'tag then blanks and comments only');
        $this->assertFalse(ActiveContent::inBytes($this->mp4(self::O . 'php' . str_repeat(' ', 30) . "\x00"), true));
    }

    public function test_text_inside_media_past_the_look_ahead_is_not_mistaken_for_a_program(): void
    {
        $text = str_repeat('The quick brown fox jumps over the lazy dog, while the band plays on. ', 400);
        $this->assertGreaterThan(16384, strlen($text));
        $this->assertFalse(ActiveContent::inBytes($this->mp4(self::O . ' ' . $text), true));
        $this->assertFalse(ActiveContent::inBytes($this->mp4(self::O . '=' . $text), true));
        $this->assertFalse(ActiveContent::inBytes($this->mp4(self::O . 'php ' . $text), true));
    }

    public function test_padding_past_the_look_ahead_does_not_hide_a_program(): void
    {
        $this->assertTrue(ActiveContent::inBytes("\xFF\xD8\xFF" . self::O . '=' . str_repeat('/* x */ ', 5000) . '`id`;', true));
        $this->assertTrue(ActiveContent::inBytes("\xFF\xD8\xFF" . self::O . "='" . str_repeat('A', 20000) . "'.`id`;", true));
    }

    public function test_a_long_block_comment_hides_neither_a_program_nor_makes_random_data_one(): void
    {
        $junk = str_repeat("\x01\xFE\x80A", 25000);
        $this->assertTrue(ActiveContent::inBytes("\xFF\xD8\xFF" . self::O . '=/*' . $junk . '*/`id`;', true), 'comment of 100 KB then code');
        $this->assertTrue(ActiveContent::inBytes("\xFF\xD8\xFF" . self::O . "=/*a*/ /*" . $junk . '*/ /*' . $junk . '*/system("id");', true), 'two comments');
        $this->assertFalse(ActiveContent::inBytes($this->mp4(self::O . "\xDE/*" . $junk . "*/\x01\x02" . random_bytes(100)), true), 'random data after the comment');
        $this->assertFalse(ActiveContent::inBytes($this->mp4(self::O . "\xDE/*" . $junk), true), 'a comment that never ends is no program');

        $tmp = tempnam(sys_get_temp_dir(), 'bmp');
        file_put_contents($tmp, $this->mp4(self::O . "\xDE/*" . str_repeat("\x01\xFE\x80A", 100000) . "*/\x01\x02" . random_bytes(100)));
        $this->assertFalse(ActiveContent::inFile($tmp, true));
        unlink($tmp);
    }

    public function test_warnings_from_the_tokenizer_on_random_bytes_do_not_surface(): void
    {
        $this->assertFalse(ActiveContent::inBytes($this->mp4(self::O . ' "\633 \777" ' . "\x00"), true));
    }

    public function test_a_name_glued_short_tag_needs_code_that_can_run_not_a_bare_constant(): void
    {
        // what a line comment closed by the close tag makes of random data: a lone constant, nothing can run
        $this->assertFalse(ActiveContent::inBytes($this->mp4(self::O . "\x87\xA0\x8D# some bytes ?>" . "\x01\x02"), true));
        $this->assertFalse(ActiveContent::inBytes($this->mp4(self::O . "\x87\xA0\x8D;1 ?>" . "\x01\x02"), true));
        // the explicit forms are judged on any real token
        $this->assertTrue(ActiveContent::inBytes($this->mp4(self::O . "=1 ?>" . "\x01\x02"), true));
        $this->assertTrue(ActiveContent::inBytes($this->mp4(self::O . "\x87\xA0\x8D(1) ?>" . "\x01\x02"), true));
    }

    public function test_each_code_running_token_after_a_glued_short_tag_counts_on_its_own(): void
    {
        $jfif = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00" . str_repeat("\x11", 600);
        foreach (['include' => "include 'x.jpg';", 'require' => "require 'x.jpg';", 'include_once' => "include_once 'x';", 'require_once' => "require_once 'x';", 'new with ;' => 'new X;', 'new without brackets' => 'new X ?>'] as $name => $code) {
            $this->assertTrue(ActiveContent::inBytes($jfif . self::O . $code, true), $name);
        }
        // names glued to the tag that are not code: a label, an xml-looking word, a bare constant
        $this->assertFalse(ActiveContent::inBytes($jfif . self::O . 'xml version="1.0" ?>', true));
        $this->assertFalse(ActiveContent::inBytes($jfif . self::O . 'xmlfoo ?>' . "\x01", true));
        $this->assertTrue(ActiveContent::inBytes($jfif . self::O . "xmlfoo: system('id');", true), 'a name starting with xml is not exempt');
        $this->assertTrue(ActiveContent::inBytes($jfif . self::O . "xml\x80: `id`;", true));
    }

    public function test_tokenizer_warnings_on_random_bytes_are_silenced_and_really_raised_without_the_at(): void
    {
        // the octal-overflow notice is a compile warning: no error handler can see it, only the output shows it
        $code = self::O . '= "\633" ?>';
        $display = ini_set('display_errors', '1');
        $level = error_reporting(E_ALL);
        try {
            ob_start();
            token_get_all($code);
            $raw = ob_get_clean();
            $this->assertStringContainsString('Octal escape', $raw, 'this PHP raises the warning, so the check below proves something');

            ob_start();
            $flagged = ActiveContent::inBytes("\xFF\xD8\xFF" . $code, true);
            $leaked = ob_get_clean();
            $this->assertTrue($flagged);
            $this->assertSame('', $leaked, 'the probe leaked a tokenizer warning');

            ob_start();
            ActiveContent::inBytes($this->mp4(self::O . ' "\633" ' . "\x00"), true);
            $this->assertSame('', ob_get_clean());
        } finally {
            error_reporting($level);
            ini_set('display_errors', (string) $display);
        }
    }

    /** @return array{0: bool, 1: int} */
    private function scanOpen(string $bytes, bool $final): array
    {
        $m = new \ReflectionMethod(ActiveContent::class, 'executablePhp');
        $st = ['cand' => 0, 'surv' => 0, 'looks' => 0, 'comments' => 0];

        return $m->invokeArgs(null, [$bytes, $final, &$st]);
    }

    public function test_a_block_comment_that_runs_past_the_buffer_is_judged_by_what_follows_or_held_back(): void
    {
        $junk = str_repeat("\x01\xFE\x80A", 7500);
        $head = $this->mp4('');

        // never ends in the data: refused by PHP at the end of the file, undecided while more data may come
        $b = $head . self::O . '=/*' . $junk;
        $this->assertFalse($this->scanOpen($b, true)[0], 'final: PHP refuses an unterminated comment');
        $this->assertTrue($this->scanOpen($b, false)[0], 'not final: the end may still arrive');

        // ends inside the last look-ahead of the buffer: the code after it is not all here yet
        $b = $head . self::O . '=/*' . $junk . '*/' . str_repeat('x', 50);
        $this->assertFalse($this->scanOpen($b, true)[0]);
        $this->assertTrue($this->scanOpen($b, false)[0]);

        // ends with a whole look-ahead behind it: the program after it decides
        $pad = str_repeat(' ', 20000);
        $this->assertTrue($this->scanOpen($head . self::O . '=/*' . $junk . '*/`id`;' . $pad, false)[0], 'program after the comment');
        $this->assertFalse($this->scanOpen($head . self::O . '=/*' . $junk . "*/\x01\x02" . random_bytes(20000), false)[0], 'random data after the comment');
        $this->assertTrue($this->scanOpen($head . self::O . '=/*a*/ /*' . $junk . '*/ /*' . $junk . '*/system("id");' . $pad, false)[0], 'two comments');
        $this->assertFalse($this->scanOpen($head . self::O . '=/*a*/ /*' . $junk . '*/ /*' . $junk . "*/\x01\x02" . random_bytes(20000), false)[0], 'two comments, random after');
        // the second comment is found where it starts, not at the first star-slash after the first one (one sits in a string)
        $this->assertTrue($this->scanOpen($head . self::O . '=/*' . $junk . '*/ "*/" . /*' . $junk . '*/system("id");' . $pad, false)[0], 'star-slash inside a string between two comments');
        $this->assertFalse($this->scanOpen($head . self::O . '=/*' . $junk . '*/ "*/" . /*' . $junk . '*/' . str_repeat("\x01", 20000), false)[0], 'same, bad bytes after the second comment');
    }

    public function test_a_comment_across_the_chunk_boundary_of_a_file_hides_nothing(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'bmp');
        $junk = str_repeat("\x01\xFE\x80A", 100000);
        foreach ([1048576 - 400000, 1048576 - 100000, 1048576 - 20] as $at) {
            $before = $this->mp4('') . str_repeat("\x05", $at - strlen($this->mp4('')));
            file_put_contents($tmp, $before . self::O . '=/*' . $junk . '*/`id`;' . str_repeat(' ', 20000));
            $this->assertTrue(ActiveContent::inFile($tmp, true), "comment starting $at bytes in");
        }
        unlink($tmp);
    }
}
