<?php

namespace Tests\Feature\I18n;

use App\Jobs\ImportTranslationSheetJob;
use App\Models\I18n\TranslationKey;
use App\Models\I18n\TranslationValue;
use App\Support\I18n\Sheet\CellSafety;
use App\Support\I18n\Sheet\SheetFile;
use App\Support\I18n\Sheet\SheetRejected;
use App\Support\I18n\Sheet\TranslationSheet;
use App\Support\I18n\TranslationText;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** I18N-6: the spreadsheet door. Hostile files are built for real (zip bomb, XXE, formulas, a fake .xlsx); nothing here reads source text. */
class TranslationSheetTest extends TestCase
{
    use DatabaseTransactions;
    use I18nFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpI18n([['en', 1, 1], ['ar', 1, 0], ['tr', 1, 0]]);
        DB::table('translation_keys')->delete();
    }

    protected function tearDown(): void
    {
        $this->tearDownI18n();
        parent::tearDown();
    }

    private function key(string $text, array $extra = []): TranslationKey
    {
        return TranslationKey::create(array_merge([
            'kind' => 1, 'source' => 1, 'key_text' => $text, 'key_hash' => TranslationText::keyHash(null, null, $text), 'source_text' => $text,
            'source_hash' => TranslationText::sourceHash($text), 'scope_app' => 1, 'status' => 1,
        ], $extra));
    }

    private function path(string $name): string
    {
        return $this->root . '/' . $name;
    }

    private function csv(string $name, array $rows): string
    {
        $h = fopen($this->path($name), 'w');
        foreach ($rows as $row) {
            fputcsv($h, $row, ',', '"', '');
        }
        fclose($h);

        return $this->path($name);
    }

    private function header(string $lang = 'ar'): array
    {
        return TranslationSheet::header($lang);
    }

    public function test_export_then_import_round_trips_in_both_formats_and_preview_equals_apply(): void
    {
        $a = $this->key('Save');
        $b = $this->key('-- choose --');
        $this->key('Panel only', ['scope_app' => 0, 'scope_panel' => 1]);

        foreach (['csv', 'xlsx'] as $format) {
            TranslationSheet::export('ar', 'app', $format, $this->path("sheet.{$format}"));
            $rows = SheetFile::rows($this->path("sheet.{$format}"));
            $this->assertCount(3, $rows, "{$format}: header + the two app keys, not the panel one");

            // translate it
            $translated = array_map(function ($row) {
                if (CellSafety::fromSheet($row[0]) === 'Save') {
                    $row[2] = 'احفظ';
                }
                if (CellSafety::fromSheet($row[0]) === '-- choose --') {
                    $row[2] = '-- اختر --';
                }

                return $row;
            }, $rows);
            $this->csv("back.csv", array_map(fn ($r) => array_map(fn ($c) => CellSafety::forCsv($c), $r), $translated));

            $before = TranslationValue::count();
            $preview = TranslationSheet::import($this->path('back.csv'), 'ar', 'app', true);
            $this->assertSame($before, TranslationValue::count(), 'a preview writes nothing');
            $run = TranslationSheet::import($this->path('back.csv'), 'ar', 'app', false);
            $this->assertSame([$preview['applied'], $preview['rejected']], [$run['applied'], $run['rejected']]);
            $this->assertSame(2, $run['applied']);
            $this->assertSame('-- اختر --', TranslationValue::where('key_id', $b->id)->value('text'), 'the apostrophe guard came off on the way in');
            $this->assertSame(TranslationValue::ORIGIN_IMPORT, (int) TranslationValue::where('key_id', $a->id)->value('origin'));
            $again = TranslationSheet::import($this->path('back.csv'), 'ar', 'app', false);
            $this->assertSame([0, 2], [$again['applied'], $again['unchanged']], 'the same sheet twice changes nothing');

            DB::table('translation_values')->delete();
        }
    }

    private function zip(string $name, array $entries): string
    {
        $zip = new \ZipArchive();
        $zip->open($this->path($name), \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($entries as $entry => $content) {
            $zip->addFromString($entry, $content);
        }
        $zip->close();

        return $this->path($name);
    }

}
