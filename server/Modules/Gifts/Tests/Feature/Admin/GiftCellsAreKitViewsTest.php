<?php

namespace Modules\Gifts\Tests\Feature\Admin;

use Modules\Gifts\Support\GiftSummaryTabs;
use Tests\TestCase;

/**
 * The cells of the gifts grid and of the gift summary are views of the kit (no HTML written in PHP): a music gift wears the kit corner badge with a
 * text for screen readers, the summary card escapes the name once, and the ranking strips are the kit pill tabs with the open one marked.
 */
class GiftCellsAreKitViewsTest extends TestCase
{
    public function test_a_music_gift_icon_wears_the_corner_badge_and_another_does_not(): void
    {
        $music = view('gifts::admin.cells.gift_icon', ['image' => '<img src="x">', 'music' => true])->render();
        $plain = view('gifts::admin.cells.gift_icon', ['image' => '<img src="x">', 'music' => false])->render();

        $this->assertStringContainsString('pnl-badge--corner', $music);
        $this->assertStringContainsString('fa-music', $music);
        $this->assertStringNotContainsString('pnl-badge', $plain);
        $this->assertStringContainsString('<img src="x">', $plain);
    }

    public function test_the_summary_card_escapes_the_name_once_and_the_url(): void
    {
        $html = GiftSummaryTabs::entityDisplay(7, '<script>alert(1)</script> & co', null, 'icon-agency.jpg', 'https://example.test/a?x=1&y="2"');

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt; &amp; co', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html, 'escaped once');
        $this->assertStringNotContainsString('y="2"', $html, 'the url cannot leave its attribute');
        $this->assertStringContainsString('ID: 7', $html);
    }

    public function test_the_ranking_strips_mark_the_open_tab(): void
    {
        $html = view('gifts::admin.ranking_subtabs', [
            'subTab' => 'sender', 'sortDir' => 'asc',
            'receiverUrl' => '/r', 'senderUrl' => '/s', 'descUrl' => '/d', 'ascUrl' => '/a',
        ])->render();

        $this->assertSame(2, substr_count($html, 'aria-selected="true"'), 'one open tab in each strip');
        $this->assertMatchesRegularExpression('/is-active[^>]*href="\/s"|href="\/s"[^>]*is-active/', $html, 'the open one of the first strip is the sender');
        $this->assertMatchesRegularExpression('/is-active[^>]*href="\/a"|href="\/a"[^>]*is-active/', $html, 'the open one of the second strip is the lowest first');
        $this->assertStringNotContainsString('style=', $html);
    }
}
