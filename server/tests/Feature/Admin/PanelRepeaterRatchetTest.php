<?php

namespace Tests\Feature\Admin;

use PHPUnit\Framework\TestCase;
use Tests\Support\PanelRepeaterScanner;

require_once dirname(__DIR__, 2) . '/Support/PanelRepeaterScanner.php';

/**
 * Owner (2026-11-13): "many rows of the same thing" has ONE way in the panel, <x-panel.repeater>. No page builds its own add-row function,
 * clones its own row template by __INDEX__, or appends its own BLANK_* empty rows. The ceiling is tests/baselines/panel-repeater-ratchet.json
 * (the places that exist today, each to be moved onto the component by its owner); it only goes down.
 */
class PanelRepeaterRatchetTest extends TestCase
{
    private function baseline(): array
    {
        return json_decode((string) file_get_contents(PanelRepeaterScanner::root() . '/tests/baselines/panel-repeater-ratchet.json'), true)['files'];
    }

    public function test_no_page_adds_its_own_add_row_beyond_the_baseline(): void
    {
        $this->assertSame([], PanelRepeaterScanner::exceeding(PanelRepeaterScanner::measure(), $this->baseline()), 'use <x-panel.repeater> (docs/PANEL-UI-KIT.md) instead of a page of its own add-row');
    }

    public function test_a_file_that_is_not_in_the_baseline_has_a_ceiling_of_zero(): void
    {
        $this->assertSame(['new.blade.php has 1 (ceiling 0)'], PanelRepeaterScanner::exceeding(['new.blade.php' => 1, 'old.blade.php' => 2], ['old.blade.php' => 2]));
        $this->assertSame([], PanelRepeaterScanner::exceeding(['old.blade.php' => 1], ['old.blade.php' => 2]));
    }

    public function test_the_exempt_block_of_panel_kit_is_one_short_stretch_marked_once(): void
    {
        $js = (string) file_get_contents(PanelRepeaterScanner::root() . '/public/js/panel-kit.js');

        $this->assertNotNull(PanelRepeaterScanner::ownBlock($js), 'the repeater block needs its start and end markers exactly once, in order, and at most ' . PanelRepeaterScanner::BLOCK_MAX . ' characters');
        $this->assertSame(0, PanelRepeaterScanner::count(PanelRepeaterScanner::withoutOwnBlock($js), 'public/js/panel-kit.js'), 'nothing of an own add-row outside the block');
    }

    public function test_a_second_marker_a_missing_end_or_a_stretched_block_exempts_nothing(): void
    {
        $S = PanelRepeaterScanner::BLOCK_START;
        $E = PanelRepeaterScanner::BLOCK_END;
        $own = "function addRow(box) {}\n";

        $this->assertNull(PanelRepeaterScanner::ownBlock("$S\n$own$E\n$S\n$E"), 'two starts');
        $this->assertNull(PanelRepeaterScanner::ownBlock("$S\n$own$E\n$E"), 'two ends');
        $this->assertNull(PanelRepeaterScanner::ownBlock("$S\n$own"), 'no end');
        $this->assertNull(PanelRepeaterScanner::ownBlock("$E\n$S"), 'end before start');
        $this->assertNull(PanelRepeaterScanner::ownBlock($S . str_repeat('x', PanelRepeaterScanner::BLOCK_MAX) . $E), 'a stretched block');
        $this->assertSame(1, PanelRepeaterScanner::count("$S\n$own", 'public/js/panel-kit.js'), 'without its end the block hides nothing');
        $this->assertSame(0, PanelRepeaterScanner::count("$S\n$own$E", 'public/js/panel-kit.js'));
        $this->assertSame(1, PanelRepeaterScanner::count("$S\n$E\nfunction addRow() {}", 'public/js/panel-kit.js'), 'a page add-row after the block is still seen');
    }

    public function test_the_spellings_of_an_own_add_row_are_seen_and_an_ordinary_add_is_not(): void
    {
        foreach (['function addRow(a) {}', 'const addRow = () => 1;', 'var o = {addRow: function () {}};', 'window.addRow = f;', "window['addRow'] = f;", 'function addLevel() {}', 'let addField = 1;', 'window.addSection = f;', 'function  addRow (a) {}'] as $line) {
            $this->assertSame(1, PanelRepeaterScanner::count($line, 'a.js'), $line);
        }
        foreach (['function addItem(sku) {}', 'cart.addItem(x);', 'const addItems = 1;', 'addRows(3);', 'if (addRow === f) {}', 'addRowTo(x)', 'T.addField', 'addField: @json(__("Add Field"))'] as $line) {
            $this->assertSame(0, PanelRepeaterScanner::count($line, 'a.js'), $line);
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('monorepo')]
    public function test_a_moved_page_leaves_the_baseline(): void
    {
        $measured = PanelRepeaterScanner::measure();
        $stale = [];
        foreach ($this->baseline() as $file => $ceiling) {
            if (($measured[$file] ?? 0) < $ceiling) {
                $stale[] = $file;
            }
        }

        $this->assertSame([], $stale, 'lower the ceiling: php tests/Support/panel_repeater_baseline.php');
    }

    public function test_the_four_known_places_are_in_the_baseline(): void
    {
        $files = array_keys($this->baseline());

        foreach ([
            'Modules/Withdrawal/Admin/Controllers/WithdrawalMethodsController.php',
            'Modules/Targets/Resources/views/agency_target_levels.blade.php',   // moved here from agency_target_settings with the target pages (targets 1.4.0)
            'Modules/Levels/Resources/views/admin/bulk.blade.php',
            'Modules/Form/Resources/views/form-templates/_form.blade.php',
        ] as $place) {
            $this->assertContains($place, $files);
        }
    }

    public function test_the_scanner_sees_every_spelling_and_leaves_the_component_alone(): void
    {
        $root = sys_get_temp_dir() . '/repeater-ratchet-' . getmypid();
        @mkdir($root . '/Modules/X/Resources/views', 0777, true);
        @mkdir($root . '/Modules/X/Admin', 0777, true);
        @mkdir($root . '/resources/views/components/panel', 0777, true);
        @mkdir($root . '/public/js', 0777, true);
        file_put_contents($root . '/Modules/X/Resources/views/a.blade.php', "<script>function addRow(a) {}\nconst addLevel = () => 1;\nlet t = html.replace(/__INDEX__/g, n);</script>");
        file_put_contents($root . '/Modules/X/Admin/B.php', "<?php\nclass B { private const BLANK_FIELDS = 3; public function addField(\$form) {} }");
        file_put_contents($root . '/resources/views/components/panel/repeater.blade.php', '__INDEX__ function addRow() {}');
        file_put_contents($root . '/public/js/panel-kit.js', "var a=1;\n/* ---- <x-panel.repeater>: x */\nfunction addRow(box) {}\n'__INDEX__'\n/* end repeater */\nvar b=2;");

        try {
            $this->assertSame([
                'Modules/X/Admin/B.php' => 1,
                'Modules/X/Resources/views/a.blade.php' => 3,
            ], PanelRepeaterScanner::measure($root));
        } finally {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
                $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
            }
            @rmdir($root);
        }
    }
}
