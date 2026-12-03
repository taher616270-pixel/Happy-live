<?php

namespace App\Support\I18n\Sheet;

/**
 * I18N-6: a spreadsheet cell that starts with = + - @ (or a TAB / CR) is a formula to Excel and LibreOffice. A translation is
 * free text, so on the way OUT such a cell is neutralised, and on the way IN the neutralising mark is taken off again - exactly
 * one, and only when a dangerous character follows it, so an ordinary text that begins with an apostrophe is left alone and
 * "-- choose --" survives the round trip.
 */
final class CellSafety
{
    private const DANGEROUS = ['=', '+', '-', '@', "\t", "\r"];

    public static function isDangerous(string $text): bool
    {
        return $text !== '' && in_array($text[0], self::DANGEROUS, true);
    }

    /** CSV has no cell types, so the cell is defused with a leading apostrophe. (An XLSX cell is written as an explicit string instead.) */
    public static function forCsv(string $text): string
    {
        return self::isDangerous($text) ? "'" . $text : $text;
    }

    public static function fromSheet(string $text): string
    {
        if (strlen($text) > 1 && $text[0] === "'" && in_array($text[1], self::DANGEROUS, true)) {
            return substr($text, 1);
        }

        return $text;
    }
}
