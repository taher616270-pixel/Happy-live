<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Admin\Grid\KitCell;
use Tests\TestCase;

/** KitCell::toggle + the [data-ajax-toggle] hook of panel-kit.js: the table switch that saves by itself (a feature writes no script for it). */
final class AjaxToggleTest extends TestCase
{
    public function test_the_cell_is_the_kit_switch_with_the_hook_attributes(): void
    {
        $html = KitCell::toggle(true, '/admin/wares/toggle-enable/7', 'Enabled "x"');

        $this->assertStringContainsString('class="pnl-switch"', $html);
        $this->assertStringContainsString('data-ajax-toggle', $html);
        $this->assertStringContainsString('data-url="/admin/wares/toggle-enable/7"', $html);
        $this->assertStringContainsString('data-method="PUT"', $html);
        $this->assertStringContainsString('checked', $html);
        $this->assertStringContainsString('aria-label="Enabled &quot;x&quot;"', $html, 'the label is escaped');
        $this->assertStringNotContainsString(' checked', KitCell::toggle(false, '/admin/x/1', 'x'));
    }

    public function test_a_script_url_is_never_put_in_the_cell(): void
    {
        $this->assertStringNotContainsString('javascript:', KitCell::toggle(true, 'javascript:alert(1)', 'x'));
    }

    public function test_the_hook_sends_toasts_and_puts_the_switch_back_on_failure(): void
    {
        $node = trim((string) @shell_exec('node --version 2>&1'));
        if (! str_starts_with($node, 'v')) {
            $this->markTestSkipped('node is not available');
        }
        $json = (string) shell_exec('node ' . escapeshellarg(base_path('tests/js/ajax_toggle_behaviour.mjs')) . ' 2>&1');
        $r = json_decode($json, true);
        $this->assertIsArray($r, $json);

        $ok = $r['ok'];
        $this->assertSame(['method' => 'PUT', 'url' => '/admin/wares/toggle-enable/7', 'data' => ['_token' => 'tok', 'enable' => 1], 'disabledWhileSending' => true], $ok['requests'][0]);
        $this->assertSame([['type' => 'success', 'message' => 'Saved']], $ok['toasts']);
        $this->assertTrue($ok['checked']);
        $this->assertFalse($ok['disabled']);

        foreach (['refused' => 'Not allowed', 'failed' => 'Something went wrong'] as $case => $message) {
            $this->assertFalse($r[$case]['checked'], "{$case}: the switch goes back");
            $this->assertFalse($r[$case]['disabled']);
            $this->assertSame([['type' => 'error', 'message' => $message]], $r[$case]['toasts']);
        }
    }
}
