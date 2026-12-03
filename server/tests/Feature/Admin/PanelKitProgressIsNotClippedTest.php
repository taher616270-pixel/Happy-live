<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * `.pnl-progress` is two things in the kit: the bare bar a cell or a card prints (<span class="pnl-progress"><i></i></span>, the box IS the track) and
 * the wrapper of <x-panel.progress> (a label and a figure, the track in .pnl-progress__bar, a hint). The bare bar's box (8px, clipped, tinted) was
 * written for every .pnl-progress, so the component's wrapper was 8px high with overflow hidden: its label, its figure and its hint were cut off and
 * its track shrank to nothing (measured on the Kit Library and on the Levels bulk page: 8px box, 54px of content). The box belongs to the .pnl-progress
 * whose own child is the fill (:has(> i)).
 */
class PanelKitProgressIsNotClippedTest extends TestCase
{
    private function kit(): string
    {
        return (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(dirname(__DIR__, 3) . '/public/css/panel-kit.css'));
    }

    /** @return list<array{0: string, 1: string}> selector and body of every flat rule (a rule inside @media is one too) */
    private function rules(string $css): array
    {
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $m, PREG_SET_ORDER);

        return array_map(fn (array $r): array => [trim($r[1]), $r[2]], $m);
    }

    public function test_no_rule_for_every_progress_gives_the_wrapper_of_the_component_a_box(): void
    {
        $bad = [];
        foreach ($this->rules($this->kit()) as [$selector, $body]) {
            foreach (array_map('trim', explode(',', $selector)) as $one) {
                // the class on its own (or with a modifier of the same element), no ancestor and no :has(): it reaches the component's wrapper too
                if (preg_match('/^\.pnl-progress(?:--[\w-]+|\.[\w-]+)*$/', $one)
                    && preg_match('/(?<![\w-])(?:height|block-size|overflow|background(?:-color)?|border-radius)\s*:/', $body)) {
                    $bad[] = $one . ' {' . trim($body) . '}';
                }
            }
        }

        $this->assertSame([], $bad, 'the box of the bare bar is .pnl-progress:has(> i): the wrapper of x-panel.progress has no size, no clip and no fill of its own');
    }

    /**
     * The hint under the bar is written by the page (a quota: "4.2 GB of 10 GB"), in any language, inside a page of any direction: on an Arabic page the
     * bidi algorithm put the number after the unit ("GB of 10 GB 4.2"). Isolated, it is ordered by its own first letter, as the figure beside it is.
     */
    public function test_the_hint_is_isolated_so_a_latin_hint_keeps_its_order_on_an_arabic_page(): void
    {
        $html = Blade::render('<x-panel.progress :value="42" label="Storage" hint="4.2 GB of 10 GB" />');

        $this->assertStringContainsString('<small class="pnl-progress__hint"><bdi>4.2 GB of 10 GB</bdi></small>', $html);
    }

    public function test_the_hint_is_still_escaped(): void
    {
        $html = Blade::render('<x-panel.progress :value="1" hint="<b onclick=x>quota</b>" />');

        $this->assertStringContainsString('<bdi>&lt;b onclick=x&gt;quota&lt;/b&gt;</bdi>', $html);
        $this->assertStringNotContainsString('<b onclick', $html);
    }

    public function test_the_bare_bar_keeps_its_box_and_its_fill(): void
    {
        $rules = [];
        foreach ($this->rules($this->kit()) as [$selector, $body]) {
            $rules[preg_replace('/\s+/', '', $selector)][] = $body;
        }

        $box = implode(';', $rules['.pnl-progress:has(>i)'] ?? []);
        $this->assertMatchesRegularExpression('/height:8px/', $box);
        $this->assertMatchesRegularExpression('/overflow:hidden/', $box);
        $this->assertMatchesRegularExpression('/background:var\(--tint-2\)/', $box);
        $this->assertMatchesRegularExpression('/height:12px/', implode(';', $rules['.pnl-progress--lg:has(>i)'] ?? []));
        $this->assertMatchesRegularExpression('/width:var\(--v,0%\)/', implode(';', $rules['.pnl-progress>i'] ?? []));
    }

    public function test_the_component_prints_its_label_its_track_and_its_hint_inside_a_wrapper_that_grows(): void
    {
        $rules = [];
        foreach ($this->rules($this->kit()) as [$selector, $body]) {
            $rules[preg_replace('/\s+/', '', $selector)][] = $body;
        }

        $wrapper = implode(';', $rules['.pnl-progress'] ?? []);
        $this->assertStringContainsString('display:flex', $wrapper);
        $this->assertStringContainsString('flex-direction:column', $wrapper);
        $this->assertStringContainsString('block-size:8px', implode(';', $rules['.pnl-progress__bar'] ?? []), 'the 8px is the track of the component, inside it');
    }
}
