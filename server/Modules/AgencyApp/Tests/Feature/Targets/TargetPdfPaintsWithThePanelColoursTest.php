<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use App\Support\PanelColors;
use App\Support\PanelPalette;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PDF;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The target ladder's PDF is drawn by mPDF (the PDF facade: TargetController::downloadTargetPdf), and mPDF paints a literal colour
 * and nothing for a CSS custom property: a view that says var(--primary-color) gives a PDF with no colour in it at all. So the view
 * prints the admin's six, as the palette computes them, as literal hex, and these tests read the colours back out of the PDF the
 * engine really writes (PDF::loadView(...)->output(), the controller's own call), not out of the HTML the view renders.
 *
 *  - the page is the admin's page colour, the header cells his primary with the text the palette made for it, the cells his card,
 *    the text his text colour, the rules the success ink and the text colour, and no other colour is in the file;
 *  - every text the PDF prints reads (4.5:1) on the fill under it, for any six the admin types, measured from the file (the run's
 *    colour against the last rectangle painted at its position).
 */
class TargetPdfPaintsWithThePanelColoursTest extends TestCase
{
    use DatabaseTransactions;

    // the export's four (Targets' EXPORT_COLUMNS, the leftovers card 11-18): the percentage columns are gone from the view
    private const COLUMNS = ['target_no', 'diamonds', 'hours', 'days'];

    private const TIERS = [1000, 5000, 20000];

    /** @return array<string, array{0: array<string, string>|null}> the six (null: the shipped one, read once the app is up) */
    public static function sixes(): array
    {
        return [
            'the default six' => [null],
            'a yellow brand on cream' => [['primary' => '#FFD400', 'secondary' => '#FF8A00', 'background' => '#FFFBEA', 'card' => '#FFFFFF', 'text' => '#1F1A00', 'header' => '#FFF3B0']],
            'a dark page' => [['primary' => '#3B82F6', 'secondary' => '#A78BFA', 'background' => '#0F172A', 'card' => '#1E293B', 'text' => '#F1F5F9', 'header' => '#0B1220']],
            'a cream card' => [['primary' => '#B7791F', 'secondary' => '#975A16', 'background' => '#FFFAF0', 'card' => '#FFF8E7', 'text' => '#3B2F1A', 'header' => '#FEEBC8']],
            'a mid grey page' => [['primary' => '#808080', 'secondary' => '#707070', 'background' => '#8A8A8A', 'card' => '#999999', 'text' => '#101010', 'header' => '#777777']],
        ];
    }

    /** @param  array<string, string>|null  $six */
    #[DataProvider('sixes')]
    public function test_the_pdf_the_engine_writes_is_painted_with_the_admins_six(?array $six): void
    {
        app()->setLocale('en');
        $this->assertSame([], PanelColors::save($six ?? PanelColors::defaults()));
        $pc = PanelColors::resolved()['light'];

        $page = $this->pageOf($this->pdf());
        $fills = $this->fills($page);
        $runs = $this->runs($page);

        $columns = count(self::COLUMNS);
        $rows = count(self::TIERS);

        // the page itself: the first thing painted covers all of it, in the admin's page colour
        $this->assertCount(1 + $columns + $rows * $columns, $fills, 'the page, the header cells and every cell of the ladder are painted, nothing else');
        $this->assertSame($this->rg($pc['background']), $fills[0]['color'], 'the page is the admin\'s page colour');
        $this->assertGreaterThan(590, $fills[0]['w']);
        $this->assertGreaterThan(840, abs($fills[0]['h']));

        // the header cells: the primary; the cells of the ladder: the card
        foreach (array_slice($fills, 1, $columns) as $i => $cell) {
            $this->assertSame($this->rg($pc['primary']), $cell['color'], 'header cell ' . $i . ' is the admin\'s primary, as the palette made it');
        }
        foreach (array_slice($fills, 1 + $columns) as $i => $cell) {
            $this->assertSame($this->rg($pc['card']), $cell['color'], 'cell ' . $i . ' of the ladder is the admin\'s card colour');
        }

        // the texts: the title and the cells in the text colour, the header labels in the text the palette made for the primary
        $labels = array_map(fn (string $column): string => __('agencyapp::admin.' . $column), self::COLUMNS);
        $this->assertCount(1 + $columns + $rows * $columns, $runs, 'the title, the header labels and every value of the ladder');
        $this->assertSame($this->rg($pc['text']), $runs[0]['color'], 'the title is the admin\'s text colour');
        $this->assertStringContainsString(__('Earnings Policy'), $runs[0]['text']);
        $header = array_slice($runs, 1, $columns);
        $texts = array_column($header, 'text');
        sort($texts);
        $expected = $labels;
        sort($expected);
        $this->assertSame($expected, $texts, 'the header runs are the column labels');
        foreach ($header as $run) {
            $this->assertSame($this->rg($pc['on_primary']), $run['color'], 'the label ' . $run['text'] . ' is the text the palette made for the primary');
        }
        foreach (array_slice($runs, 1 + $columns) as $run) {
            $this->assertSame($this->rg($pc['text']), $run['color'], 'the value ' . $run['text'] . ' is the admin\'s text colour');
        }

        // the rules: the title's frame is the success ink, the cells' lines are the text colour
        $this->assertSame(
            $this->sorted(array_unique([$this->rg($pc['success_ink']), $this->rg($pc['text'])])),
            $this->sorted(array_unique($this->strokes($page))),
            'the lines of the page are the success ink and the text colour'
        );

        // and nothing else is in the file: every colour it paints with is one of the six roles above
        $allowed = $this->sorted(array_unique(array_map(fn (string $role): string => $this->rg($pc[$role]), ['background', 'primary', 'on_primary', 'card', 'text'])));
        $painted = $this->sorted(array_unique(array_merge(array_column($fills, 'color'), array_filter(array_column($runs, 'color'), fn (string $c): bool => ! str_ends_with($c, 'g')))));
        $this->assertSame([], array_values(array_diff($painted, $allowed)), 'a colour the palette did not make is in the PDF');

        // and every text reads on what is under it, measured from the file: the run's colour against the last rectangle painted at its position
        // (4.5:1 for any six: the page colour under the title, the primary under the labels, the card under the values)
        foreach ($runs as $run) {
            $ground = null;
            foreach ($fills as $fill) {
                if ($this->covers($fill, $run['x'] + 1, $run['y'] + 1)) {
                    $ground = $fill; // painted later = on top
                }
            }
            $this->assertNotNull($ground, 'the text "' . $run['text'] . '" sits on something painted');
            $ratio = PanelPalette::contrast($this->rgbOf($run['color']), $this->rgbOf($ground['color']));
            $this->assertGreaterThanOrEqual(4.5, $ratio, sprintf('"%s" (%s) on %s reads %.2f:1', $run['text'], $run['color'], $ground['color'], $ratio));
        }
    }

    /**
     * What the engine does with each way of writing a colour, so the checks above are known to see the broken shape: the view of the
     * reviewed build wrote var(--primary-color) and the engine painted nothing for it.
     */
    public function test_the_engine_paints_a_literal_colour_and_nothing_for_a_css_variable(): void
    {
        $html = '<html><head><style>:root{--c:#123456} .a{background-color:var(--c);color:var(--c)} .b{background-color:#123456;color:#654321}</style></head>'
            . '<body><table><tr><td class="a">varcell</td><td class="b">litcell</td></tr></table></body></html>';
        $page = $this->pageOf(PDF::loadHTML($html)->output());

        $fills = array_column($this->fills($page), 'color');
        $this->assertSame([$this->rg('#123456')], $fills, 'one fill only: the literal one, the variable painted nothing');

        $byText = array_column($this->runs($page), 'color', 'text');
        $this->assertSame($this->rg('#654321'), $byText['litcell'], 'the literal text colour is in the file');
        $this->assertNotSame($this->rg('#123456'), $byText['varcell'], 'the variable text colour is not');
        $this->assertSame('0.000 g', $byText['varcell'], 'the engine fell back to its black');
    }

    public function test_the_view_names_no_css_variable_and_no_colour_of_its_own(): void
    {
        $view = (string) file_get_contents(base_path('Modules/Targets/Resources/views/pdf/target_pdf.blade.php'));
        $this->assertStringNotContainsString('var(', $view, 'mPDF (and PhpSpreadsheet, which reads the same view for the Excel) ignores var()');
        $this->assertStringNotContainsString(':root', $view);
        $this->assertStringNotContainsString("config('themes", $view, 'the fixed theme file is no longer read');
        $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b/', $view, 'no hex colour is written in the view');

        $html = view('targets::pdf.target_pdf', ['targets' => collect(), 'selectedColumns' => self::COLUMNS])->render();
        $this->assertStringNotContainsString('var(', $html);
        $palette = array_map('strtoupper', array_values(PanelColors::resolved()['light']));
        preg_match_all('/#[0-9A-Fa-f]{6}\b/', $html, $hexes);
        $this->assertNotEmpty($hexes[0]);
        $this->assertSame([], array_values(array_diff(array_map('strtoupper', $hexes[0]), $palette)), 'every colour of the rendered view is a role of the palette');
    }

    private function pdf(): string
    {
        $targets = collect(self::TIERS)->map(fn (int $diamonds) => (object) [
            'diamonds' => $diamonds, 'hours' => 10, 'days' => 2,
        ]);

        return PDF::loadView('targets::pdf.target_pdf', ['targets' => $targets, 'selectedColumns' => self::COLUMNS])->output();
    }

    /** the page content of a PDF, inflated (mPDF compresses its streams): the streams that draw text */
    private function pageOf(string $pdf): string
    {
        $this->assertStringStartsWith('%PDF-', $pdf);
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);
        $page = '';
        foreach ($streams[1] as $raw) {
            $text = @gzuncompress($raw);
            $text = $text === false ? $raw : $text;
            if (str_contains($text, ' Tj')) {
                $page .= $text . "\n";
            }
        }
        $this->assertNotSame('', $page, 'the PDF draws text');

        return $page;
    }

    /** @return list<array{color: string, x: float, y: float, w: float, h: float}> the rectangles painted, in the order they are painted */
    private function fills(string $page): array
    {
        preg_match_all('/q (-?[0-9.]+ -?[0-9.]+ -?[0-9.]+) rg\s+(-?[0-9.]+) (-?[0-9.]+) (-?[0-9.]+) (-?[0-9.]+) re f Q/', $page, $m, PREG_SET_ORDER);

        return array_map(fn (array $f): array => ['color' => $f[1], 'x' => (float) $f[2], 'y' => (float) $f[3], 'w' => (float) $f[4], 'h' => (float) $f[5]], $m);
    }

    /** @return list<array{color: string, text: string, x: float, y: float}> the texts drawn, in the order they are drawn; color is the operands and the operator, as written ('0.000 g' is the engine's own black) */
    private function runs(string $page): array
    {
        preg_match_all('/q ((?:-?[0-9.]+ ){3}rg|-?[0-9.]+ g)\s+0 Tr BT\s+(-?[0-9.]+) (-?[0-9.]+) Td\s+\((.*?)\)\s*Tj ET Q/s', $page, $m, PREG_SET_ORDER);

        return array_map(fn (array $r): array => [
            'color' => preg_replace('/ rg$/', '', $r[1]),
            'text' => str_replace("\0", '', $r[4]),
            'x' => (float) $r[2],
            'y' => (float) $r[3],
        ], $m);
    }

    /** @return list<string> the stroke colours set, as written */
    private function strokes(string $page): array
    {
        preg_match_all('/((?:-?[0-9.]+ ){2}-?[0-9.]+) RG/', $page, $m);

        return $m[1];
    }

    /** @param  array{x: float, y: float, w: float, h: float}  $fill */
    private function covers(array $fill, float $x, float $y): bool
    {
        [$y1, $y2] = $fill['h'] < 0 ? [$fill['y'] + $fill['h'], $fill['y']] : [$fill['y'], $fill['y'] + $fill['h']];

        return $x >= $fill['x'] && $x <= $fill['x'] + $fill['w'] && $y >= $y1 && $y <= $y2;
    }

    /** a #RRGGBB the way mPDF writes it: three decimals of channel/255 */
    private function rg(string $hex): string
    {
        [$r, $g, $b] = PanelPalette::rgb($hex);

        return sprintf('%.3F %.3F %.3F', $r / 255, $g / 255, $b / 255);
    }

    /** @return array{0: int, 1: int, 2: int} the channels back out of what the engine wrote ('0.000 g' is black) */
    private function rgbOf(string $written): array
    {
        $parts = explode(' ', trim($written));
        if (end($parts) === 'g') {
            $parts = [$parts[0], $parts[0], $parts[0]];
        }

        return array_map(fn (string $v): int => (int) round((float) $v * 255), array_slice($parts, 0, 3));
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private function sorted(array $values): array
    {
        $values = array_values($values);
        sort($values);

        return $values;
    }
}
