<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use Illuminate\Support\Facades\Blade;
use Tests\Support\ProbesPanelPage;
use Tests\TestCase;

/**
 * The panel kit audit of 2026-11-23 (K5): a picture that failed to load showed the browser's broken-image icon, or its alt text spilling across the row
 * (Users printed "Dr. Josue Wilkinson DDS" beside the avatar; App features, Regions, Recharge center, Emojis). Measured in a real Chrome over the
 * css-ui bundle with public/js/panel-kit.js (the body-js bundle carries that file, checked below): a failed picture becomes .pnl-imgph at the size and corner the page gave it, with the first letter of its name
 * (alt, title, or the name next to it) or a muted picture icon; a picture that loads, an SVG with no intrinsic size, an x-panel.avatar (its own letter)
 * and a picture marked data-no-fallback are left alone. Every path: a picture that failed before the script ran or while it was not in the page (the
 * sweep: a bitmap that is complete with no width) and one added later (the error event).
 */
class PanelBrokenPictureFallsBackTest extends TestCase
{
    use ProbesPanelPage;

    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    /** an SVG that loads but measures 0 x 0: in Chrome its naturalWidth is 0 like a failed bitmap's (one with a viewBox or no size at all gets 150 / 300),
     * so only the sweep's second request can tell it loaded */
    private const SVG_ZERO = 'data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%220%22 height=%220%22%3E%3C/svg%3E';

    private const SVG = 'data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 10 10%22%3E%3Crect width=%2210%22 height=%2210%22/%3E%3C/svg%3E';

    private function page(): string
    {
        return '<div class="auc-avatar" id="user"><img class="auc-avatar-img" src="/missing/avatar.png" alt="josue Wilkinson"></div>'
            . '<div class="pnl-row-c" id="region"><img class="pnl-img pnl-img--round" src="/missing/region.jpg" style="--w:40px;--h:40px;--r:50%" alt=""><a href="#">default Region Manager</a></div>'
            . '<table class="pnl-table"><tbody><tr><td id="gateway"><img src="/missing/gateway.png" class="img img-thumbnail" width="26" height="26"></td></tr></tbody></table>'
            . '<div id="ok"><img src="' . self::PNG . '" alt="fine" width="20" height="20"></div>'
            . '<div id="svg" style="width:30px"><img src="' . self::SVG . '" alt="vector"></div>'
            . '<div id="svg0"><img src="' . self::SVG_ZERO . '" alt="zero"></div>'
            . '<div id="kept"><img src="/missing/kept.png" alt="kept" data-no-fallback width="20" height="20"></div>'
            . '<div id="av">' . Blade::render('<x-panel.avatar src="/missing/av.png" name="Zed" size="sm" />') . '</div>'
            . '<div id="late"></div>';
    }

    private const PROBE = 'async () => {'
        . ' const wait = (ms) => new Promise((r) => setTimeout(r, ms));'
        . ' await wait(800);'
        . ' document.getElementById("late").innerHTML = \'<div class="af-card__media" style="width:200px"><img src="/missing/feature.svg" alt="Agencies Feature"></div>\';'
        . ' await wait(800);'
        . ' const d = document.createElement("div"); d.id = "detached"; d.innerHTML = \'<img src="/missing/detached.png" alt="Bob" width="30" height="30">\';'
        . ' await wait(800); document.body.appendChild(d); window.PanelImageFallback.sweep(); await wait(300);'
        . ' const ph = (id) => { const e = document.querySelector("#" + id + " .pnl-imgph"); if (!e) return null; const r = e.getBoundingClientRect();'
        . ' return { text: e.textContent, icon: !!e.querySelector(".fa-image"), w: Math.round(r.width), h: Math.round(r.height), radius: getComputedStyle(e).borderTopLeftRadius,'
        . ' label: e.getAttribute("aria-label"), bg: getComputedStyle(e).backgroundColor, img: !!document.querySelector("#" + id + " img") }; };'
        . ' return { user: ph("user"), region: ph("region"), gateway: ph("gateway"), late: ph("late"), detached: ph("detached"),'
        . ' okImg: !!document.querySelector("#ok img"), svgImg: !!document.querySelector("#svg img"), svg0Img: !!document.querySelector("#svg0 img"), svg0Ph: !!document.querySelector("#svg0 .pnl-imgph"), keptImg: !!document.querySelector("#kept img"),'
        . ' av: document.querySelector("#av .pnl-av").textContent.trim(), avPh: !!document.querySelector("#av .pnl-imgph"),'
        . ' sunken: getComputedStyle(document.documentElement).getPropertyValue("--surface-sunken").trim() }; }';

    #[\PHPUnit\Framework\Attributes\Group('needs:browser')]
    public function test_a_failed_picture_becomes_the_letter_at_the_size_the_page_gave_it(): void
    {
        $m = $this->probePanelPage($this->page(), self::PROBE, '1200', ['head-js', 'public/js/panel-kit.js'])['1200'];

        $this->assertNotNull($m['user'], 'the failed avatar was left as a broken picture');
        $this->assertSame('J', $m['user']['text'], 'the first letter of the alt, upper case');
        $this->assertSame('josue Wilkinson', $m['user']['label']);
        $this->assertFalse($m['user']['img']);
        $this->assertSame([48, 48], [$m['user']['w'], $m['user']['h']], 'the size the page gave the avatar (.auc-avatar-img 48px), not the width of its alt text');
        $this->assertSame('50%', $m['user']['radius']);

        $this->assertSame('D', $m['region']['text'], 'no alt: the name next to the picture');
        $this->assertSame([40, 40], [$m['region']['w'], $m['region']['h']]);
        $this->assertSame('50%', $m['region']['radius'], 'a round picture stays round');

        $this->assertSame('', $m['gateway']['text']);
        $this->assertTrue($m['gateway']['icon'], 'nothing to name it: a muted picture icon');
        $this->assertSame([26, 26], [$m['gateway']['w'], $m['gateway']['h']], 'no size from the page: its width/height attributes');

        $this->assertNotNull($m['late'], 'a picture added after the page loaded falls back too (the error event)');
        $this->assertSame('A', $m['late']['text']);
        $this->assertSame(200, $m['late']['w'], 'the size the page gave the picture (.af-card__media img = 100%)');

        $this->assertNotNull($m['detached'], 'a picture that failed while it was not in the page (a row a script drew) is caught by the sweep');
        $this->assertSame('B', $m['detached']['text']);
        $this->assertSame([30, 30], [$m['detached']['w'], $m['detached']['h']]);

        $this->assertTrue($m['okImg'], 'a picture that loads is left alone');
        $this->assertTrue($m['svgImg'], 'an SVG that loads is left alone');
        $this->assertTrue($m['svg0Img'], 'an SVG that loads at 0 x 0 (naturalWidth 0, as a failed bitmap) is asked again and left alone');
        $this->assertFalse($m['svg0Ph']);
        $this->assertTrue($m['keptImg'], 'data-no-fallback opts out');
        $this->assertSame('Z', $m['av'], 'x-panel.avatar keeps its own letter');
        $this->assertFalse($m['avPh']);
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:browser')]
    public function test_the_placeholder_wears_the_tokens_in_both_directions(): void
    {
        $bundles = json_decode((string) file_get_contents(public_path('build/panel/manifest.json')), true)['bundles'];
        $this->assertStringContainsString('PanelImageFallback', (string) file_get_contents(public_path('build/panel/' . $bundles['body-js']['file'])), 'the served body-js bundle carries the fallback (run tools/panel-assets build)');
        $m = $this->probePanelPage($this->page(), self::PROBE, '1200', ['head-js', 'public/js/panel-kit.js'], 'rtl')['1200'];

        $this->assertSame('J', $m['user']['text']);
        $this->assertSame('D', $m['region']['text']);
        $css = (string) file_get_contents(public_path('css/panel-kit.css'));
        $this->assertStringContainsString('.pnl-imgph{', $css);
        $this->assertMatchesRegularExpression('~\.pnl-imgph\{[^}]*background:var\(--surface-sunken\);border:1px solid var\(--border\);color:var\(--text-primary\)~', $css, 'the colours are tokens, as .pnl-av--none');
    }
}
