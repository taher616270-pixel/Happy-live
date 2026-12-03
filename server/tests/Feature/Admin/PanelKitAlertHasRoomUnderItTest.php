<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use Tests\TestCase;

/**
 * `.pnl-alert` had no margin: a notice printed above a card, a form or a table (a status after a save, "no users found", the translation import) sat stuck to
 * it, and every page that wanted room wrote its own margin. The notice has room under it (16px, the room the bare toolbar has); where a gap already is the room
 * (a form grid: `<x-panel.alert class="span-2">` inside it) or nothing follows it (the last thing of a card), it has none, so the room is never doubled.
 */
class PanelKitAlertHasRoomUnderItTest extends TestCase
{
    /** @return array<string, string> selector (without spaces) => the bodies of its rules joined, comments left out */
    private function rules(): array
    {
        $css = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(dirname(__DIR__, 3) . '/public/css/panel-kit.css'));
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $m, PREG_SET_ORDER);
        $rules = [];
        foreach ($m as $r) {
            foreach (explode(',', $r[1]) as $selector) {
                $rules[preg_replace('/\s+/', '', $selector)][] = $r[2];
            }
        }

        return array_map(fn (array $bodies): string => implode(';', $bodies), $rules);
    }

    public function test_the_notice_has_room_under_it(): void
    {
        $this->assertMatchesRegularExpression('/margin-block-end:\s*16px/', $this->rules()['.pnl-alert'] ?? '');
    }

    public function test_the_room_is_not_doubled_where_a_gap_is_the_room_or_nothing_follows(): void
    {
        $rules = $this->rules();

        $this->assertMatchesRegularExpression('/margin-block-end:\s*0(?![\d.])/', $rules['.pnl-alert:last-child'] ?? '', 'the last thing of a box ends the box');
        $this->assertMatchesRegularExpression('/margin-block-end:\s*0(?![\d.])/', $rules['.pnl-fgrid.pnl-alert'] ?? '', 'the gap of a form grid is the room (the key is the selector ".pnl-fgrid .pnl-alert" without its space)');
    }
}
