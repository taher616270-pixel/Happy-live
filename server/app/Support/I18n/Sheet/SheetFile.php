<?php

namespace App\Support\I18n\Sheet;

use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;

/**
 * I18N-6: opens an uploaded translation sheet - XLSX or CSV, decided by what the BYTES are, never by the file name - and returns
 * its rows as plain strings. Everything that can hurt the server is checked before PhpSpreadsheet sees the file:
 *
 *  - size: 5 MB on disk, 50,000 data rows;
 *  - zip bomb: an XLSX is a zip, so its entry count, its total UNCOMPRESSED size (50 MB) and its compression ratio are read from
 *    the zip directory first;
 *  - XXE: no XML part of the package may contain a DOCTYPE or an ENTITY declaration;
 *  - not an XLSX (XLS, ODS, anything else that merely ends in .xlsx) is refused: the package must hold xl/workbook.xml.
 */
final class SheetFile
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    public const MAX_ROWS = 50000;

    public const MAX_COLUMNS = 8;

    private const MAX_UNCOMPRESSED = 50 * 1024 * 1024;

    private const MAX_RATIO = 100;

    private const MAX_ENTRIES = 200;

    /** @return list<list<string>> */
    public static function rows(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new SheetRejected(__('The file cannot be read.'));
        }
        if (filesize($path) > self::MAX_BYTES) {
            throw new SheetRejected(__('The file is larger than :size MB.', ['size' => self::MAX_BYTES / 1048576]));
        }

        $head = (string) file_get_contents($path, false, null, 0, 8);
        if (str_starts_with($head, "PK\x03\x04")) {
            return self::xlsx($path);
        }
        if (str_starts_with($head, "\xD0\xCF\x11\xE0")) {
            throw new SheetRejected(__('Old .xls files are not accepted; save the sheet as .xlsx or .csv.'));
        }

        return self::csv($path);
    }

    /** @return list<list<string>> */
    private static function csv(string $path): array
    {
        $raw = (string) file_get_contents($path);
        if (str_contains($raw, "\0")) {
            throw new SheetRejected(__('This is not a text (CSV) file.'));
        }
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }
        if (! mb_check_encoding($raw, 'UTF-8')) {
            throw new SheetRejected(__('The CSV must be UTF-8.'));
        }

        $rows = [];
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $raw);
        rewind($handle);
        while (($line = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            if ($line === [null]) {
                continue;
            }
            if (count($rows) > self::MAX_ROWS) {
                throw new SheetRejected(__('More than :rows rows.', ['rows' => self::MAX_ROWS]));
            }
            $rows[] = array_map(fn ($c) => (string) $c, array_slice($line, 0, self::MAX_COLUMNS));
        }
        fclose($handle);

        return $rows;
    }

    /** @return list<list<string>> */
    private static function xlsx(string $path): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            throw new SheetRejected(__('The file is not a valid .xlsx.'));
        }

        try {
            if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_ENTRIES) {
                throw new SheetRejected(__('The file is not a valid .xlsx.'));
            }

            $uncompressed = 0;
            $compressed = 0;
            $names = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $names[] = $stat['name'];
                $uncompressed += $stat['size'];
                $compressed += $stat['comp_size'];
            }
            if ($uncompressed > self::MAX_UNCOMPRESSED || ($compressed > 0 && $uncompressed / $compressed > self::MAX_RATIO && $uncompressed > 1048576)) {
                throw new SheetRejected(__('The file expands to far more than a translation sheet can.'));
            }
            if (! in_array('xl/workbook.xml', $names, true)) {
                throw new SheetRejected(__('This is not an Excel .xlsx workbook.'));
            }

            foreach ($names as $i => $name) {
                if (preg_match('/\.(xml|rels)$/i', $name) === 1) {
                    $xml = (string) $zip->getFromIndex($i);
                    if (preg_match('/<!(?:DOCTYPE|ENTITY)/i', $xml) === 1) {
                        throw new SheetRejected(__('The workbook contains an external entity declaration.'));
                    }
                }
            }
        } finally {
            $zip->close();
        }

        $reader = new Xlsx();
        $reader->setReadDataOnly(true);
        $reader->setReadFilter(new class(self::MAX_ROWS + 1, self::MAX_COLUMNS) implements IReadFilter {
            public function __construct(private int $rows, private int $columns)
            {
            }

            public function readCell($columnAddress, $row, $worksheetName = '')
            {
                return $row <= $this->rows && \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($columnAddress) <= $this->columns;
            }
        });

        try {
            $sheet = $reader->load($path)->getSheet(0);
        } catch (\Throwable $e) {
            throw new SheetRejected(__('The workbook could not be read.'));
        }
        if ($sheet->getHighestDataRow() > self::MAX_ROWS + 1) {
            throw new SheetRejected(__('More than :rows rows.', ['rows' => self::MAX_ROWS]));
        }

        $rows = [];
        foreach ($sheet->toArray(null, false, false, false) as $row) {
            $row = array_map(fn ($c) => (string) ($c ?? ''), array_slice($row, 0, self::MAX_COLUMNS));
            if (implode('', $row) !== '') {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
