<?php

namespace Modules\Ranking\Tests\Feature;

use App\Features\AppIconsSpec;
use App\Support\AppIcons;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The three frames of the podium are pictures the admin swaps from the panel (slots.app_icons, `ranking.frame.<board>.<place>`): twelve of them (wealth,
 * charm, games, lucky; first, second, third), each a picture of the ratio of the frame that ships with the app (750:400 for the first place, 450:400 for
 * the other two), listed in one row per board, kept only when it has that ratio and its size is inside the limits, and sent to the app in the answer of
 * the settings (`app_icons`, only the uploaded ones): the ranking's own answer does not change.
 */
class RankingPodiumFramesTest extends TestCase
{
    use DatabaseTransactions;

    private const BOARDS = ['wealth', 'charm', 'games', 'lucky'];

    private const PLACES = ['first', 'second', 'third'];

    protected function setUp(): void
    {
        parent::setUp();
        AppIcons::flush();
    }

    protected function tearDown(): void
    {
        AppIcons::flush();
        parent::tearDown();
    }

    private function icons(): array
    {
        return json_decode(file_get_contents(base_path('Modules/Ranking/feature.json')), true, 512, JSON_THROW_ON_ERROR)['slots']['app_icons'];
    }

    private function frames(): array
    {
        return array_values(array_filter($this->icons(), fn ($i) => str_starts_with($i['key'], 'ranking.frame.')));
    }

    private static function webp(int $w, int $h): string
    {
        $im = imagecreatetruecolor($w, $h);
        ob_start();
        imagewebp($im);

        return (string) ob_get_clean();
    }

    private static function file(string $bytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'frm');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, 'frame.webp', 'image/webp', null, true);
    }

    public function test_twelve_frames_are_declared_one_for_each_place_of_each_board_and_the_declaration_is_valid(): void
    {
        $want = [];
        foreach (self::BOARDS as $b) {
            foreach (self::PLACES as $p) {
                $want[] = "ranking.frame.{$b}.{$p}";
            }
        }
        $this->assertEqualsCanonicalizing($want, array_column($this->frames(), 'key'));
        $this->assertSame([], AppIconsSpec::problems($this->icons(), 'ranking', base_path('Modules/Ranking')));
        foreach ($this->frames() as $f) {
            $first = str_ends_with($f['key'], '.first');
            $this->assertSame($first ? [15, 8] : [9, 8], $f['ratio'], $f['key'] . ': the ratio of the frame that ships with the app (750:400, 450:400)');
            $this->assertSame(['webp', 'png'], $f['formats'], 'a coloured picture: no svg');
            $this->assertSame('none', $f['tint']);
            $this->assertLessThanOrEqual(256, $f['max_kb']);
            $this->assertStringStartsWith('ranking::app_icons.row_', $f['row']);
            $this->assertFileExists(base_path('Modules/Ranking/Resources/public/' . $f['default']));
        }
    }

    public function test_the_default_of_each_place_has_the_declared_ratio_and_width(): void
    {
        foreach ($this->frames() as $f) {
            [$w, $h] = getimagesize(base_path('Modules/Ranking/Resources/public/' . $f['default']));
            $this->assertSame($f['ratio'][0] * $h, $f['ratio'][1] * $w, $f['key'] . ': the bundled frame has the ratio the panel asks for');
            $this->assertSame($f['size'], $w);
        }
    }

    public function test_the_panel_lists_the_frames_of_a_board_together_in_the_order_of_the_places(): void
    {
        $rows = [];
        foreach (AppIcons::declared() as $key => $entry) {
            if (str_starts_with($key, 'ranking.frame.') || str_starts_with($key, 'ranking.background.')) {
                $rows[$entry['row']][] = $entry;
            }
        }
        $this->assertCount(4, $rows, 'one row for each board');
        foreach ($rows as $row => $entries) {
            usort($entries, fn ($a, $b) => $a['order'] <=> $b['order']);
            $this->assertSame(['background', 'first', 'second', 'third'], array_map(fn ($e) => $e['surface'] === 'background' ? 'background' : explode('.', $e['key'])[3], $entries), $row . ': the background, then the places in order');
            $this->assertCount(1, array_unique(array_map(fn ($e) => explode('.', $e['key'])[2], $entries)), 'a row holds one board');
        }
    }

    public function test_a_picture_with_the_frames_ratio_is_kept_and_the_app_is_told_its_link(): void
    {
        $stored = AppIcons::store('ranking.frame.charm.first', self::file(self::webp(750, 400)));
        $this->assertSame(750, (int) $stored->width);
        $this->assertSame(400, (int) $stored->height);
        AppIcons::store('ranking.frame.charm.second', self::file(self::webp(450, 400)));

        $urls = AppIcons::urls();
        $this->assertArrayHasKey('ranking.frame.charm.first', $urls);
        $this->assertArrayHasKey('ranking.frame.charm.second', $urls);
        $this->assertArrayNotHasKey('ranking.frame.charm.third', $urls, 'only the uploaded ones are sent: the app draws its bundled frame for the rest');
        $this->assertArrayNotHasKey('ranking.frame.wealth.first', $urls);

        $answer = app(\App\Http\Controllers\VersionController::class)->settings()->getData(true)['data'];
        $this->assertSame($urls, (array) $answer['app_icons']);
    }

    public function test_a_square_picture_or_one_of_another_ratio_is_refused_and_nothing_is_kept(): void
    {
        foreach ([[400, 400, 'first'], [750, 400, 'second'], [450, 400, 'first'], [900, 400, 'third']] as [$w, $h, $place]) {
            try {
                AppIcons::store("ranking.frame.wealth.{$place}", self::file(self::webp($w, $h)));
                $this->fail("{$w}x{$h} was taken for the {$place} place");
            } catch (\InvalidArgumentException $e) {
                $this->assertContains($e->getMessage(), ['ratio', 'size'], "{$w}x{$h}");
            }
        }
        $this->assertSame(0, DB::table('app_icons')->where('key', 'like', 'ranking.frame.%')->count());
    }

    public function test_a_picture_below_the_smallest_or_above_the_largest_width_or_over_the_size_limit_is_refused(): void
    {
        foreach ([[300, 160], [1650, 880]] as [$w, $h]) {
            try {
                AppIcons::store('ranking.frame.games.first', self::file(self::webp($w, $h)));
                $this->fail("{$w}x{$h} was taken");
            } catch (\InvalidArgumentException $e) {
                $this->assertSame('size', $e->getMessage(), "{$w}x{$h}");
            }
        }
        // a file over max_kb: noise does not compress
        $im = imagecreatetruecolor(750, 400);
        for ($i = 0; $i < 60000; $i++) {
            imagesetpixel($im, random_int(0, 749), random_int(0, 399), random_int(0, 0xFFFFFF));
        }
        ob_start();
        imagepng($im);
        $big = (string) ob_get_clean();
        $this->assertGreaterThan(192 * 1024, strlen($big));
        try {
            AppIcons::store('ranking.frame.games.first', self::file($big));
            $this->fail('a file over the limit was taken');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame('too_large', $e->getMessage());
        }
    }

    public function test_the_default_brings_the_bundled_frame_back(): void
    {
        AppIcons::store('ranking.frame.lucky.third', self::file(self::webp(450, 400)));
        $this->assertArrayHasKey('ranking.frame.lucky.third', AppIcons::urls());
        AppIcons::reset('ranking.frame.lucky.third');
        $this->assertArrayNotHasKey('ranking.frame.lucky.third', AppIcons::urls());
    }

    private function backgrounds(): array
    {
        return array_values(array_filter($this->icons(), fn ($i) => str_starts_with($i['key'], 'ranking.background.')));
    }

    public function test_one_background_for_each_board_is_declared_portrait_and_valid(): void
    {
        $this->assertEqualsCanonicalizing(['ranking.background.wealth', 'ranking.background.charm', 'ranking.background.games', 'ranking.background.lucky'], array_column($this->backgrounds(), 'key'));
        $this->assertSame([], AppIconsSpec::problems($this->icons(), 'ranking', base_path('Modules/Ranking')));
        foreach ($this->backgrounds() as $b) {
            $this->assertSame([6, 13], $b['ratio'], $b['key'] . ': a portrait picture, the proportions of the ranking page');
            $this->assertTrue($b['hidden_in_base']);
            $this->assertSame(['webp', 'png'], $b['formats']);
            $this->assertLessThanOrEqual(256, $b['max_kb']);
            $this->assertStringStartsWith('ranking::app_icons.row_', $b['row']);
            [$w, $h] = getimagesize(base_path('Modules/Ranking/Resources/public/' . $b['default']));
            $this->assertEqualsWithDelta($b['ratio'][0] / $b['ratio'][1], $w / $h, 0.01 * $b['ratio'][0] / $b['ratio'][1], 'the bundled stage has the ratio the panel asks for');
        }
    }

    public function test_a_background_with_the_ratio_is_kept_for_the_board_and_a_landscape_or_tiny_one_is_refused(): void
    {
        $stored = AppIcons::store('ranking.background.games', self::file(self::webp(600, 1300)));
        $this->assertSame([600, 1300], [(int) $stored->width, (int) $stored->height]);
        $this->assertArrayHasKey('ranking.background.games', AppIcons::urls());
        $this->assertArrayNotHasKey('ranking.background.wealth', AppIcons::urls(), 'a background is kept for its own board only');

        foreach ([[1300, 600, 'ratio'], [600, 600, 'ratio'], [270, 585, 'size'], [1500, 3250, 'size']] as [$w, $h, $why]) {
            try {
                AppIcons::store('ranking.background.charm', self::file(self::webp($w, $h)));
                $this->fail("{$w}x{$h} was taken");
            } catch (\InvalidArgumentException $e) {
                $this->assertSame($why, $e->getMessage(), "{$w}x{$h}");
            }
        }
        $this->assertArrayNotHasKey('ranking.background.charm', AppIcons::urls());
    }

    private static function mp4Bytes(int $w, int $h): string
    {
        $box = fn (string $type, string $body) => pack('N', 8 + strlen($body)) . $type . $body;
        $tkhd = $box('tkhd', str_repeat(chr(0), 76) . pack('N2', $w << 16, $h << 16));

        return $box('ftyp', 'isom' . str_repeat(chr(0), 4) . 'isom') . $box('moov', $box('trak', $tkhd)) . $box('mdat', str_repeat(chr(1), 2000));
    }

    public function test_a_video_is_refused_as_the_background_of_a_board_and_as_a_frame(): void
    {
        foreach (['ranking.background.games', 'ranking.background.wealth', 'ranking.frame.wealth.first'] as $key) {
            $path = tempnam(sys_get_temp_dir(), 'frv');
            file_put_contents($path, self::mp4Bytes(1136, 1280));
            try {
                AppIcons::store($key, new UploadedFile($path, 'bg.mp4', 'video/mp4', null, true));
                $this->fail("{$key} took a video");
            } catch (\InvalidArgumentException $e) {
                $this->assertSame('format', $e->getMessage(), $key);
            }
        }
        $this->assertArrayNotHasKey('ranking.background.games', AppIcons::urls());
        foreach ($this->backgrounds() as $b) {
            $this->assertSame(['webp', 'png'], $b['formats'], $b['key'] . ': no video');
            $this->assertLessThanOrEqual(256, $b['max_kb']);
        }
    }
}
