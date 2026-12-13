<?php

namespace Modules\AgencyApp\Tests\Feature\Panel;

use App\Support\PanelColors;
use Modules\AgencyApp\Entities\Target;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Owner: no fixed colour anywhere in the panel - every colour is one of the panel's roles (PanelColors). The agencies feature had
 * seven hex literals left in three renderers (the tier old/new cell, the "joined as" column, the remaining-diamonds notice); they
 * read the resolved roles now, and nothing in the module's shipped code carries a hex literal.
 */
final class AgencyAppCarriesNoFixedColourTest extends TestCase
{
    public function test_the_tier_old_new_cell_paints_with_the_panel_roles(): void
    {
        $pc = PanelColors::resolved()['light'];
        $target = new Target();

        $up = $target->displayOldNewValue(10, 20, '💎 ');
        $down = $target->displayOldNewValue(20, 10, '', true);

        $this->assertStringContainsString("color:{$pc['success']};", $up);
        $this->assertStringContainsString("color:{$pc['danger']};text-decoration:line-through;", $up);
        $this->assertStringContainsString("<strong style='color:{$pc['danger']};'>", $down);
        foreach ([$up, $down] as $html) {
            $this->assertDoesNotMatchRegularExpression('/#(28a745|dc3545)/i', $html);
        }
    }

    public function test_no_shipped_file_of_the_module_carries_a_hex_colour(): void
    {
        $finder = (new Finder())->files()->in(base_path('Modules/AgencyApp'))
            ->name('*.php')->name('*.blade.php')
            ->notPath('Tests')->notPath('Database');

        $hits = [];
        foreach ($finder as $file) {
            $source = (string) file_get_contents($file->getRealPath());
            if (preg_match_all('/#[0-9a-f]{6}\b/i', $source, $m)) {
                $hits[$file->getRelativePathname()] = $m[0];
            }
        }

        $this->assertSame([], $hits, 'hex colours in shipped AgencyApp code: ' . json_encode($hits));
    }

    /** commented-out dd()/@dump()/assignments are not shipped code either (audit 11-11 item 7) */
    public function test_no_shipped_file_of_the_module_carries_commented_out_debug_code(): void
    {
        $finder = (new Finder())->files()->in(base_path('Modules/AgencyApp'))
            ->name('*.php')->name('*.blade.php')
            ->notPath('Tests')->notPath('Database');

        $hits = [];
        foreach ($finder as $file) {
            $source = (string) file_get_contents($file->getRealPath());
            if (preg_match_all('/^\s*\/\/\s*(dd\(|@dump\(|\$this->salary|\$this->hidden\()/m', $source, $m)) {
                $hits[$file->getRelativePathname()] = count($m[0]);
            }
        }

        $this->assertSame([], $hits, 'commented-out debug code in shipped AgencyApp code: ' . json_encode($hits));
    }
}
