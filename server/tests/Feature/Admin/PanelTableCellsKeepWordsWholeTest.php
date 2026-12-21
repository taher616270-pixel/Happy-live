<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use Illuminate\Support\Facades\Blade;
use Tests\Support\ProbesPanelPage;
use Tests\TestCase;

/**
 * The panel kit audit of 2026-11-23 (_ops/design/panel-kit-audit-1123.md, K12 and K17), measured in a real Chrome over the CSS the panel serves
 * (css-pre + css-base, the theme tokens view, the css-ui bundle of public/build/panel/manifest.json, in the page's order):
 *  - K12: a short column of a grid printed one word over several lines ("count|ry" on Roles, "Administrato|r" and "127.0.0.|1" on the Operation
 *    log): the card's overflow-wrap:anywhere is inherited by the cells, and in an auto-layout table it makes a column's least width one letter.
 *    The time columns (created_at / updated_at / deleted_at) are one line, and a JSON block in a cell breaks between words only.
 *  - K17: on a phone a grid without a search box put its Filters button on one row and the columns button and New on the next.
 * Group needs:browser: left out of a run on a machine without node and Chrome/Chromium (Tests\Support\ProbesPanelPage, tools/test-groups.php).
 */
class PanelTableCellsKeepWordsWholeTest extends TestCase
{
    use ProbesPanelPage;

    /** A grid row the way vendor/admin/grid/table.blade.php draws it: a flush card, the table wrapper, a wide column that takes the room. */
    private function grid(string $tableClass = ''): string
    {
        $badges = str_repeat('<span class="pnl-badge pnl-badge--neutral">Browse Agency Countries</span> ', 40);

        return '<div class="pnl-card pnl-card--flush grid-box"><div class="pnl-tablewrap grid-tablewrap"><table class="table table-hover grid-table pnl-table pnl-table--stack ' . $tableClass . '">'
            . '<thead><tr><th>ID</th><th>Slug</th><th>Name</th><th>IP</th><th>Permission</th><th>Input</th><th>Path</th><th>Created at</th></tr></thead><tbody><tr>'
            . '<td class="column-id" data-label="ID">1</td><td class="column-slug" data-label="Slug" id="slug">country</td>'
            . '<td class="column-name" data-label="Name" id="name">Administrator</td>'
            . '<td class="column-ip" data-label="IP"><code class="pnl-code" id="ip">127.0.0.1</code></td>'
            . '<td class="column-permissions" data-label="Permission">' . $badges . '</td>'
            . '<td class="column-input" data-label="Input"><div class="pnl-codeblock is-wrap"><pre id="json">{"token": "f3a9c1d27be84e05a6c9"}</pre></div></td>'
            . '<td class="column-path" data-label="Path" id="long">' . str_repeat('x', 30) . '</td>'
            . '<td class="column-created_at" data-label="Created at" id="when">2026-11-23 18:02:14</td>'
            . '</tr></tbody></table></div></div>';
    }

    private const LINES = '() => { const lines = (el) => { const r = document.createRange(); r.selectNodeContents(el); return new Set([...r.getClientRects()].map((x) => Math.round(x.top))).size; };'
        . ' return { slug: lines(document.getElementById("slug")), name: lines(document.getElementById("name")), ip: lines(document.getElementById("ip")),'
        . ' long: lines(document.getElementById("long")), json: (() => { const t = document.getElementById("json").firstChild, i = t.data.indexOf("f3a9"), r = document.createRange(); r.setStart(t, i); r.setEnd(t, i + 20); return new Set([...r.getClientRects()].map((x) => Math.round(x.top))).size; })(), when: lines(document.getElementById("when")), wrapCells: getComputedStyle(document.querySelector(".pnl-wrap-cells td")).overflowWrap }; }';

    #[\PHPUnit\Framework\Attributes\Group('needs:browser')]
    public function test_a_short_column_keeps_each_word_on_one_line(): void
    {
        $out = $this->probePanelPage($this->grid() . '<div class="pnl-card"><table class="pnl-table pnl-wrap-cells"><tbody><tr><td>a long text</td></tr></tbody></table></div>', self::LINES, '1200');

        $this->assertSame(1, $out['1200']['slug'], '"country" broke inside the word');
        $this->assertSame(1, $out['1200']['name'], '"Administrator" broke inside the word');
        $this->assertSame(1, $out['1200']['ip'], '"127.0.0.1" broke inside the address');
        $this->assertSame(1, $out['1200']['long'], 'a 30-letter word broke while the table can scroll instead');
        $this->assertSame(1, $out['1200']['json'], 'a JSON value in a cell (the Operation log input) broke inside a value');
        $this->assertSame(1, $out['1200']['when'], 'a created_at time is one line');
        $this->assertSame('anywhere', $out['1200']['wrapCells'], 'a table that asks to wrap its cells (.pnl-wrap-cells) keeps its own rule');
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:browser')]
    public function test_on_a_phone_the_filters_button_shares_its_row_with_the_actions(): void
    {
        $toolbar = fn (?string $search, string $suffix) => '<div class="pnl-card pnl-card--flush grid-box" style="max-width:358px"><div class="pnl-toolbar grid-toolbar">'
            . Blade::render('<x-panel.find action="/admin/x" :search="$search" id="f' . $suffix . '"><div class="filter-field">x</div></x-panel.find>', ['search' => $search])
            . '<span class="pnl-toolbar__sp"></span><div class="grid-toolbar__actions"><div class="btn-group column-selector"><button type="button" class="pnl-btn pnl-btn--secondary pnl-btn--sm">C</button></div>'
            . '<div class="grid-create-btn"><a class="pnl-btn pnl-btn--primary pnl-btn--sm" id="new' . $suffix . '" href="#">New</a></div></div></div></div>';
        $probe = '() => { const top = (s) => Math.round(document.querySelector(s).getBoundingClientRect().top);'
            . ' return { filters: top("[aria-controls=fa]"), new: top("#newa"),'
            . ' search: top(".pnl-find__input"), searchFilters: top("[aria-controls=fb]"), new2: top("#newb"),'
            . ' bar: Math.round(document.querySelector("[aria-controls=fb]").closest(".pnl-find__bar").getBoundingClientRect().width),'
            . ' row: (() => { const t = document.querySelector("#newb").closest(".grid-toolbar"), cs = getComputedStyle(t); return Math.round(t.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight)); })() }; }';

        $out = $this->probePanelPage($toolbar(null, 'a') . '<br>' . $toolbar('q', 'b'), $probe, '390');
        $m = $out['390'];

        $this->assertLessThan(4, abs($m['filters'] - $m['new']), 'without a search box, Filters and New are on one row');
        $this->assertLessThan(4, abs($m['search'] - $m['searchFilters']), 'the search box and its Filters button are one row');
        $this->assertGreaterThan(20, $m['new2'] - $m['search'], 'with a search box, the actions go under it');
        $this->assertEqualsWithDelta($m['row'], $m['bar'], 2, 'the search bar (pnl-find__bar--search) takes the whole row, not the width of its box');
    }
}
