<?php

namespace App\Support\I18n\Sheet;

use App\Models\I18n\TranslationKey;
use App\Models\I18n\TranslationValue;
use App\Models\Language;
use App\Support\I18n\TranslationBundle;
use App\Support\I18n\TranslationRejected;
use App\Support\I18n\TranslationRows;
use App\Support\I18n\TranslationText;
use App\Support\I18n\TranslationWriter;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * I18N-6: translate in a spreadsheet. Export what a translation tab shows - one language, the current tab (app / panel / content) and its filter,
 * the translated and the empty together - as XLSX or CSV, translate, import it back. Three columns, nothing else: Key | English | <language> (<code>).
 * A row is found by its key alone (see keyLiteral), within the tab it was exported from - the sheet can never create a key, so an edited or
 * invented key is simply "unknown" and reported.
 *
 * Import is two steps: a preview that changes nothing and a run that writes. Every text goes through TranslationWriter, so the same
 * rule as a person typing it applies (placeholders, markup/links not in the source, length); a refused row is reported with its
 * row number and the codes, and the rest of the sheet still goes in.
 */
final class TranslationSheet
{
    public const SCOPES = ['all', 'app', 'panel', 'content'];

    private const REPORT_SAMPLE = 20;

    private const BATCH = 1000;

    /** the first cell of the first row; the first two are the same in every language */
    public static function header(string $language): array
    {
        $name = Language::query()->where('code', $language)->value('name');

        return ['Key', 'English', trim((string) $name) . ' (' . $language . ')'];
    }

    /**
     * How a key is written in the sheet: the text for a JSON / content key, `group.key` (`namespace::group.key` for a feature's lang file) for a
     * lang-file key - the same literal the code asks for.
     */
    public static function keyLiteral(object $key): string
    {
        $group = $key->group_name ?? null;
        if ($group === null || $group === '') {
            return (string) $key->key_text;
        }

        return (($key->namespace ?? null) ? $key->namespace . '::' : '') . $group . '.' . $key->key_text;
    }

    /** @param 'xlsx'|'csv' $format */
    public static function export(string $language, string $scope, string $format, string $path, string $filter = 'all', string $search = '', string $group = ''): int
    {
        self::assertLanguage($language);
        self::assertScope($scope);

        $rows = [self::header($language)];
        $query = TranslationRows::query($language, $scope, in_array($filter, TranslationRows::FILTERS, true) ? $filter : 'all', $search, $group)
            ->select('k.id', 'k.namespace', 'k.group_name', 'k.key_text', 'k.source_text', 'v.text as value')
            ->orderBy('k.id');

        $query->chunkById(2000, function ($chunk) use (&$rows) {
            foreach ($chunk as $r) {
                $rows[] = [self::keyLiteral($r), (string) ($r->source_text ?? $r->key_text), (string) ($r->value ?? '')];
            }
        }, 'k.id', 'id');

        if ($format === 'csv') {
            $h = fopen($path, 'w');
            fwrite($h, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($h, array_map(fn ($c) => CellSafety::forCsv((string) $c), $row), ',', '"', '');
            }
            fclose($h);
        } else {
            self::writeXlsx($rows, $language, $path);
        }

        return count($rows) - 1;
    }

    /** @param list<list<string>> $rows the header first */
    private static function writeXlsx(array $rows, string $language, string $path): void
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('translations');
        foreach ($rows as $r => $row) {
            foreach ($row as $c => $cell) {
                // an explicit string type: Excel never reads it as a formula, whatever it starts with
                $sheet->setCellValueExplicit([$c + 1, $r + 1], (string) $cell, DataType::TYPE_STRING);
            }
        }

        $last = count($rows);
        $sheet->getColumnDimension('A')->setWidth(42);
        $sheet->getColumnDimension('B')->setWidth(56);
        $sheet->getColumnDimension('C')->setWidth(56);
        $sheet->getStyle("A1:C{$last}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $sheet->getStyle('A1:C1')->getFont()->setBold(true);
        $sheet->getStyle('A1:C1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E8EEF7');
        $sheet->freezePane('A2');
        if (Language::directionOf($language) === 'RTL') {
            // the translation reads right to left; the sheet opens mirrored so the language column is where an Arabic reader expects it
            $sheet->setRightToLeft(true);
            $sheet->getStyle("C2:C{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }
        $book->getProperties()->setCreator('Admin panel')->setTitle('Translations ' . $language);

        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();
    }

    /**
     * @return array{rows:int, applied:int, unchanged:int, empty:int, unknown_ref:int, out_of_scope:int, rejected:int, rejected_by:array<string,int>, samples:list<array>, languages_changed:list<string>, dry_run:bool}
     *
     * @throws SheetRejected
     */
    public static function import(string $path, string $language, string $scope, bool $dryRun, ?int $userId = null, int $offset = 0, ?int $budgetSeconds = null): array
    {
        $began = microtime(true);
        self::assertLanguage($language);
        self::assertScope($scope);

        $rows = SheetFile::rows($path);
        $header = array_shift($rows) ?? [];
        if (! self::headerMatches($header, $language)) {
            throw new SheetRejected(__('The first row must be: :header - is this the sheet for another language?', ['header' => implode(' | ', self::header($language))]));
        }

        $total = count($rows);
        $rows = array_slice($rows, max(0, $offset));
        $report = ['rows' => $total, 'next_offset' => null, 'applied' => 0, 'unchanged' => 0, 'empty' => 0, 'unknown_ref' => 0, 'out_of_scope' => 0, 'rejected' => 0,
            'rejected_by' => [], 'samples' => [], 'languages_changed' => [], 'dry_run' => $dryRun];

        $number = 1 + max(0, $offset); // the header was row 1
        $chunks = array_chunk($rows, self::BATCH, true);
        foreach ($chunks as $at => $chunk) {
            // a job may run for a limited time: stop between chunks and say where to carry on (a chunk already written is simply "unchanged" if repeated)
            if ($budgetSeconds !== null && $at > 0 && microtime(true) - $began >= $budgetSeconds) {
                $report['next_offset'] = max(0, $offset) + $at * self::BATCH;
                break;
            }
            $hashes = [];
            foreach ($chunk as $row) {
                array_push($hashes, ...self::candidateHashes(CellSafety::fromSheet((string) ($row[0] ?? ''))));
            }
            $keys = TranslationKey::query()->whereIn('key_hash', array_unique($hashes))->get()->keyBy('key_hash');
            $values = TranslationValue::query()->whereIn('key_id', $keys->pluck('id')->all())->where('language_code', $language)->get()->keyBy('key_id');

            DB::transaction(function () use ($chunk, $keys, $values, $language, $scope, $dryRun, $userId, &$report, &$number) {
                foreach ($chunk as $row) {
                    $number++;
                    $text = TranslationText::normalize(CellSafety::fromSheet((string) ($row[2] ?? '')));
                    $key = self::resolve($keys, CellSafety::fromSheet((string) ($row[0] ?? '')), $scope);

                    if ($key === null) {
                        $report['unknown_ref']++;
                        self::sample($report, $number, 'unknown_ref');

                        continue;
                    }
                    if (! self::inScope($key, $scope)) {
                        $report['out_of_scope']++;
                        self::sample($report, $number, 'out_of_scope');

                        continue;
                    }
                    // the sheet is taken as it is: an empty cell leaves the key empty (it shows the default language), also where it had a text
                    if ($text === '') {
                        $report['empty']++;
                        if (! $dryRun && ($values[$key->id] ?? null) !== null && (string) $values[$key->id]->text !== '') {
                            TranslationWriter::save($key, $language, '', TranslationValue::ORIGIN_IMPORT, $userId, null, null, false);
                            $report['applied']++;
                        }

                        continue;
                    }
                    if (($values[$key->id] ?? null)?->text === $text) {
                        $report['unchanged']++;

                        continue;
                    }

                    try {
                        // validate first (a dry run must refuse exactly what the real run refuses), write only when applying
                        $codes = $dryRun ? self::dryCodes($key, $language, $text) : null;
                        if ($codes !== null && $codes !== []) {
                            throw new TranslationRejected($codes);
                        }
                        if (! $dryRun) {
                            TranslationWriter::save($key, $language, $text, TranslationValue::ORIGIN_IMPORT, $userId, null, null, false);
                        }
                        $report['applied']++;
                    } catch (TranslationRejected $e) {
                        $report['rejected']++;
                        foreach ($e->codes as $code) {
                            $report['rejected_by'][$code] = ($report['rejected_by'][$code] ?? 0) + 1;
                        }
                        self::sample($report, $number, implode('+', $e->codes));
                    }
                }
            });
        }

        if (! $dryRun && $report['applied'] > 0) {
            // one republish for the whole sheet, not one per row
            if ($scope !== 'content') {
                TranslationBundle::publish($language);
            }
            $report['languages_changed'] = [$language];
        }

        return $report;
    }

    /** The running total of an import that took several passes. @param array<string,mixed> $a @param array<string,mixed> $b */
    public static function mergeReports(array $a, array $b): array
    {
        $out = $b;
        foreach (['applied', 'unchanged', 'empty', 'unknown_ref', 'out_of_scope', 'rejected'] as $k) {
            $out[$k] = ($a[$k] ?? 0) + ($b[$k] ?? 0);
        }
        $out['rejected_by'] = $a['rejected_by'] ?? [];
        foreach ($b['rejected_by'] ?? [] as $code => $n) {
            $out['rejected_by'][$code] = ($out['rejected_by'][$code] ?? 0) + $n;
        }
        $out['samples'] = array_slice(array_merge($a['samples'] ?? [], $b['samples'] ?? []), 0, self::REPORT_SAMPLE);
        $out['languages_changed'] = array_values(array_unique(array_merge($a['languages_changed'] ?? [], $b['languages_changed'] ?? [])));

        return $out;
    }

    private static function dryCodes(TranslationKey $key, string $language, string $text): array
    {
        if ((int) $key->kind === TranslationKey::KIND_CONTENT && $language === Language::defaultCode()) {
            return ['default_language'];
        }

        return \App\Support\I18n\TranslationGuard::violations((string) ($key->source_text ?? $key->key_text), $text);
    }

    /** @param list<string> $header */
    private static function headerMatches(array $header, string $language): bool
    {
        return count($header) >= 3 && $header[0] === 'Key' && $header[1] === 'English'
            && preg_match('/\(([^()]+)\)\s*$/', $header[2], $m) === 1 && $m[1] === $language;
    }

    /** the stored hashes a sheet key can mean: a plain key (JSON / content), or `[namespace::]group.key` of a lang file */
    private static function candidateHashes(string $literal): array
    {
        if ($literal === '') {
            return [];
        }
        $hashes = [TranslationText::keyHash(null, null, $literal)];
        if (preg_match('/^(?:([^:\s]+)::)?([A-Za-z0-9_\-]+)\.(.+)$/s', $literal, $m) === 1) {
            $hashes[] = TranslationText::keyHash($m[1] !== '' ? $m[1] : null, $m[2], $m[3]);
        }

        return $hashes;
    }

    /** the key a row names, the one inside the tab if there are two readings of it */
    private static function resolve($keys, string $literal, string $scope): ?TranslationKey
    {
        $found = null;
        foreach (self::candidateHashes($literal) as $hash) {
            $key = $keys[$hash] ?? null;
            if ($key === null) {
                continue;
            }
            if (self::inScope($key, $scope)) {
                return $key;
            }
            $found ??= $key;
        }

        return $found;
    }

    private static function inScope(TranslationKey $key, string $scope): bool
    {
        return match ($scope) {
            'all' => true,
            'app' => (int) $key->kind === TranslationKey::KIND_UI && $key->scope_app,
            'panel' => (int) $key->kind === TranslationKey::KIND_UI && $key->scope_panel,
            'content' => (int) $key->kind === TranslationKey::KIND_CONTENT,
        } && (int) $key->status === TranslationKey::STATUS_ACTIVE;
    }

    private static function sample(array &$report, int $row, string $why): void
    {
        if (count($report['samples']) < self::REPORT_SAMPLE) {
            $report['samples'][] = ['row' => $row, 'why' => $why];
        }
    }

    private static function assertLanguage(string $language): void
    {
        if (preg_match(Language::CODE_PATTERN, $language) !== 1 || ! Language::query()->where('code', $language)->exists()) {
            throw new SheetRejected(__("':language' is not a language.", ['language' => $language]));
        }
    }

    private static function assertScope(string $scope): void
    {
        if (! in_array($scope, self::SCOPES, true)) {
            throw new SheetRejected(__("':scope' is not a scope.", ['scope' => $scope]));
        }
    }
}
