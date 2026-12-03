<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Admin\Support\GridImage;
use Tests\TestCase;

/**
 * A store or gift grid draws 20-40 animated pictures. On a phone they all played at once and froze the device, so on a phone / weak
 * device nothing plays by itself, nothing is downloaded before a tap, and one plays at a time (public/js/panel-anim.js, run in node).
 */
final class PanelAnimationsDoNotFreezePhonesTest extends TestCase
{
    /** @return array<string, mixed> */
    private function run_harness(): array
    {
        $node = trim((string) @shell_exec(PHP_OS_FAMILY === 'Windows' ? 'where node 2>NUL' : 'command -v node'));
        $this->assertNotSame('', $node, 'node is needed to run the player script');
        $proc = proc_open([strtok($node, "\r\n"), __DIR__ . '/js/panel_anim_phone_harness.js'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        proc_close($proc);
        $r = json_decode($out, true);
        $this->assertIsArray($r, $out . $err);

        return $r;
    }

    public function test_a_phone_downloads_and_plays_nothing_until_a_tap(): void
    {
        $r = $this->run_harness();

        $this->assertSame('tap', $r['phone']['mode']);
        $this->assertSame(0, $r['phone']['observed'], 'no scroll observer: nothing starts by scrolling');
        $this->assertSame(20, $r['phone']['tapMarked']);
        $this->assertSame(0, $r['phone']['downloading'], '20 rows on screen, no video file requested');
        $this->assertSame(0, $r['phone']['plays']);
    }

    public function test_a_tap_plays_one_and_the_next_tap_hands_the_first_back(): void
    {
        $r = $this->run_harness();

        $this->assertSame(['downloading' => 1, 'playing' => 1, 'src' => 'v0.mp4'], $r['phoneTap1']);
        $this->assertSame(1, $r['phoneTap2']['downloading'], 'cap 1: the second tap replaced the first');
        $this->assertSame(1, $r['phoneTap2']['playing']);
        $this->assertTrue($r['phoneTap2']['firstSrcFreed'], 'the first file is released, not kept in memory');
        $this->assertSame('v3.mp4', $r['phoneTap2']['secondSrc']);
        $this->assertSame(['playing' => 0, 'downloading' => 0, 'pressedAfterStop' => 'false'], $r['phoneTap3'], 'a tap on the playing one stops it and the play mark returns');
        $this->assertSame(['first' => 'true', 'other' => null], $r['phonePressed']);
    }

    public function test_a_phone_picture_is_a_labelled_button_the_keyboard_can_press(): void
    {
        $r = $this->run_harness();

        $this->assertSame(['role' => 'button', 'tabindex' => '0', 'label' => 'Play animation'], $r['phoneA11y']);
        $this->assertSame(0, $r['keyOther'], 'a key that is not Enter or Space does nothing');
        $this->assertSame(['playing' => 1, 'src' => 'v5.mp4'], $r['keyEnter']);
    }

    public function test_the_play_mark_has_a_soft_shadow_and_the_label_is_translated(): void
    {
        $css = (string) file_get_contents(base_path('public/css/panel-kit.css'));
        $this->assertMatchesRegularExpression('/\[data-anim-tap\]:not\(\.is-on\)::after\{[^}]*box-shadow:[^}]*--shadow-ink[^}]*border:1px solid color-mix\(in srgb,var\(--text-primary\)/', $css);
        $this->assertStringContainsString('data-label="Play animation"', GridImage::product('https://m.test/a.mp4', 1));
        foreach (['en', 'ar'] as $lang) {
            $this->assertArrayHasKey('Play animation', json_decode((string) file_get_contents(base_path("resources/lang/{$lang}.json")), true));
        }
    }

    public function test_the_play_mark_ring_is_strong_enough_on_a_dark_tile(): void
    {
        $css = (string) file_get_contents(base_path('public/css/panel-kit.css'));
        $this->assertMatchesRegularExpression('/\[data-anim-tap\]:not\(\.is-on\)::after\{[^}]*border:1px solid color-mix\(in srgb,var\(--text-primary\) (6\d|[7-9]\d|100)%/', $css, 'the ring is at least 60% text-primary so it keeps 3:1 on the dark tile');
    }

    public function test_every_phone_signal_alone_turns_tap_mode_on_and_no_signal_leaves_it_off(): void
    {
        $r = $this->run_harness();

        $this->assertSame(['narrow' => 'tap', 'touchOnly' => 'tap', 'reducedMotion' => 'tap', 'memory4' => 'tap', 'memory8' => 'full', 'none' => 'full'], $r['signals']);
    }

    public function test_space_presses_the_phone_button_and_the_label_falls_back_to_the_title(): void
    {
        $r = $this->run_harness();

        $this->assertSame('Open full size', $r['titleLabel']);
        $this->assertSame(0, $r['afterX']);
        $this->assertSame(1, $r['afterSpace']);
    }

    public function test_the_tap_stops_the_browsers_click_but_leaves_a_preview_picture_to_its_own(): void
    {
        $r = $this->run_harness();

        $this->assertSame([0], $r['clicks']['prevented'], 'only the picture that plays in place swallows the click');
        $this->assertSame(1, $r['clicks']['playing']);
        $this->assertSame(0, $r['clicks']['previewPlays'], 'data-preview-src and data-preview-svga keep their full-size preview');
    }

    public function test_aria_pressed_is_only_on_the_phone_button(): void
    {
        $this->assertSame([null, null], $this->run_harness()['desktopPressed']);
    }

    public function test_little_memory_and_data_saver_count_as_a_phone(): void
    {
        $r = $this->run_harness();

        $this->assertSame(['mode' => 'tap', 'downloading' => 0], $r['lowMemory']);
        $this->assertSame(['mode' => 'tap', 'downloading' => 0], $r['saveData']);
        $this->assertSame(0, $r['previewKept']['plays'], 'a picture with its own full-size preview keeps that on tap');
    }

    public function test_a_weak_desktop_plays_two_and_a_normal_one_keeps_twelve(): void
    {
        $r = $this->run_harness();

        $this->assertSame(['mode' => 'weak', 'playing' => 2], $r['weak']);
        $this->assertSame(['mode' => 'full', 'playing' => 12, 'tapMarked' => 0], $r['desktop']);
    }

    public function test_the_video_markup_has_no_file_url_on_the_tag_so_nothing_loads_before_the_script_asks(): void
    {
        $html = GridImage::product('https://m.test/a.mp4', 1, GridImage::KIND_AUTO, GridImage::SIZE_MD, 'https://m.test/p.png');

        $this->assertStringContainsString('<video muted loop playsinline preload="none"></video>', $html);
        $this->assertDoesNotMatchRegularExpression('/<video[^>]*\ssrc=/', $html);
        $this->assertStringContainsString('<img class="pnl-anim__poster" src="https://m.test/p.png" alt="" loading="lazy">', $html, 'the still picture a phone shows');
    }

    public function test_the_built_bundle_carries_the_phone_mode_and_its_style(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('public/build/panel/manifest.json')), true);
        $body = (string) file_get_contents(base_path('public/build/panel/' . $manifest['bundles']['body-js']['file']));
        $css = (string) file_get_contents(base_path('public/build/panel/' . $manifest['bundles']['css-ui']['file']));

        $this->assertStringContainsString('data-anim-tap', $body);
        $this->assertStringContainsString('data-anim-tap', $css);
    }
}
