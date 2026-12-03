<?php

namespace Tests\Feature\Admin;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * /admin/usersBd wrote "defaultBd" one letter per line (the cell shrank to min-content and the name broke anywhere) and showed a broken-image
 * icon for a flag that failed to load. The name now stays whole on one line (ellipsis when long), and a picture that fails falls back to the letter.
 */
class PanelPersonCellNeverBreaksInsideAWordTest extends TestCase
{
    public function test_the_name_never_breaks_inside_a_word_and_the_cell_keeps_a_floor_width(): void
    {
        $css = (string) file_get_contents(public_path('css/panel-kit.css'));
        $tail = substr($css, (int) strrpos($css, 'a person/flag cell never breaks'));

        $this->assertStringContainsString('.pnl-ucell>span:not(.pnl-av){min-width:10ch}', $tail);
        $this->assertMatchesRegularExpression('~\.pnl-ucell__name\{overflow-wrap:normal;word-break:normal;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:\d+ch\}~', $tail);
    }

    public function test_a_picture_that_fails_to_load_falls_back_to_the_first_letter(): void
    {
        $html = Blade::render('<x-panel.avatar src="/missing.png" name="defaultBd" size="xs" />');

        $this->assertStringContainsString('data-l="D"', $html);
        $this->assertStringContainsString("onerror=\"this.parentNode.classList.add('pnl-av--none');this.replaceWith(document.createTextNode(this.parentNode.dataset.l))\"", $html);

        $css = (string) file_get_contents(public_path('css/panel-kit.css'));
        $this->assertStringContainsString('.pnl-av.pnl-av--none{background:var(--surface-sunken);color:var(--text-primary);', $css);
    }

    public function test_the_full_name_is_the_hover_title_through_textcontent(): void
    {
        $js = (string) file_get_contents(public_path('js/panel-kit.js'));

        $this->assertStringContainsString("setAttribute('title', t.textContent.trim())", $js);
    }
}
