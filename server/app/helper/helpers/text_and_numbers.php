<?php

// Split from app/helper/helpers.php.
// Text/number formatting and translation array helpers. Bodies unchanged.

function translate($typeArray)
{
    $arr = [];
    foreach ($typeArray as $key => $type) {
        $arr[$key] = __($type);
    }
    return $arr;
}

function translateCategory($typeArray)
{
    $arr = [];
    foreach ($typeArray as $key => $type) {
        $arr[$type] = __($type);
    }
    return $arr;
}

if (!function_exists('convertArabicToEnglishNumbers')) {
    function convertArabicToEnglishNumbers($input)
    {
        // Arabic-Indic then Persian digits
        $foreign = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩', '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $english = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        return str_replace($foreign, $english, $input);
    }
}

if (!function_exists('numToString')) {
    function numToString($number)
    {
        $units = ['', 'K', 'M', 'B', 'T', 'D', 'E', 'F'];
        for ($i = 0; $number >= 1000; $i++) {
            $number /= 1000;
        }

        // One decimal, and no trailing .0: the owner's reference reads
        // "4.5M" and "2.1M", never "4.50M". A second decimal on an
        // abbreviated figure is noise -- the point of the K was brevity.
        $rounded = round($number, 1);

        return ($rounded == (int) $rounded ? (string) (int) $rounded : (string) $rounded) . $units[$i];
    }
}

if (!function_exists('numToStringNew')) {
    function numToStringNew($number)
    {
        // Handle null/empty
        if ($number === null || $number === '') {
            return '0';
        }

        // If it's already a formatted string like "2K", "1.5M", return as-is
        if (is_string($number) && !is_numeric($number)) {
            // Check if it matches a formatted pattern (number + unit suffix)
            if (preg_match('/^[\d.]+[KMBТDEF]$/i', $number)) {
                return $number;
            }
            return (string) $number;
        }

        // Convert string numbers like '1233' to float
        $number = (float) $number;

        for ($i = 0; $number >= 1000 && $i < 7; $i++) {
            $number /= 1000;
        }
        $number = floor($number * 10) / 10;

        // the short form of each size is a text of the language (4.2M in English, 4.2 مليون in Arabic), never a Latin letter in a sentence
        return match ($i) {
            1 => str_replace('%s', (string) $number, __('numbers.thousand')),
            2 => str_replace('%s', (string) $number, __('numbers.million')),
            3 => str_replace('%s', (string) $number, __('numbers.billion')),
            4 => str_replace('%s', (string) $number, __('numbers.trillion')),
            5 => str_replace('%s', (string) $number, __('numbers.quadrillion')),
            6 => str_replace('%s', (string) $number, __('numbers.quintillion')),
            7 => str_replace('%s', (string) $number, __('numbers.sextillion')),
            default => (string) $number,
        };
    }
}

if (!function_exists('truncateAndTrim')) {
    function truncateAndTrim($number, $decimals = 2)
    {
        $factor = pow(10, $decimals);
        $truncated = floor($number * $factor) / $factor;
        return rtrim(rtrim(number_format($truncated, $decimals, '.', ''), '0'), '.');
    }
}
