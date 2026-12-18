<?php

declare(strict_types=1);

/**
 * Reads a .env file with the parser Laravel loads it with (vlucas/phpdotenv) and names every key whose line that parser refuses.
 *
 * docker compose hands .env to the containers itself (env_file) and takes a value such as `RES_OPTIONS=ndots:1 timeout:2` as it is, so a server
 * runs with it. The update of docs/INSTALL.md is the one place that gives the FILE to Laravel (the composer step mounts the server's folder), and
 * there the same line stops it halfway: "The environment file is invalid!". The update runs this first, before it changes anything.
 *
 * It names keys and lines only, never a value (a .env holds the server's secrets), and it writes nothing: the owner fixes the file.
 *
 *   php env-check.php <.env> [<vendor/autoload.php>]
 *
 * Exits 0 when the parser reads every line, 1 with what to fix (in English and in Arabic), 2 on wrong arguments.
 */

use Dotenv\Parser\EntryParser;
use Dotenv\Parser\Lines;
use Dotenv\Parser\Parser;

/**
 * @return list<array{line:int,key:?string,why:string,quote:string}> one row per entry the parser refuses, in the order of the file.
 *         key: null when the line has no name the parser takes (it is then not printed: it may be a secret). quote: the quotes that keep the
 *         value as docker compose reads it now.
 */
function env_check_refusals(string $content): array
{
    $lines = preg_split('/(\r\n|\n|\r)/', $content);
    // Lines::process is what the parser splits the file into entries with (a quoted value may run over several lines). An entry is its
    // lines as they are, joined with \n: it begins at the next line that is its first one.
    $entries = Lines::process($lines);
    $starts = [];
    $at = 0;
    foreach ($entries as $entry) {
        $first = explode("\n", $entry, 2)[0];
        for ($j = $at; $j < count($lines) && $lines[$j] !== $first; $j++);
        $starts[] = min($j, count($lines) - 1);
        $at = $j + substr_count($entry, "\n") + 1;
    }

    $out = [];
    foreach ($entries as $n => $entry) {
        $result = EntryParser::parse($entry);
        if (! $result->error()->isDefined()) {
            continue;
        }
        preg_match('/^Encountered (.+?) at \[/s', $result->error()->get(), $m);
        [$name, $value] = array_pad(explode('=', $entry, 2), 2, null);
        $name = trim((string) $name);
        if (preg_match('/^export\s+(.*)$/s', $name, $e)) {
            $name = trim($e[1]);
        }
        $name = preg_replace('/^([\'"])(.+)\1$/s', '$2', $name);
        $valid = $value !== null && preg_match('/\A[\p{Ll}\p{Lu}\p{M}\p{N}_.]+\z/u', $name) === 1;
        $out[] = [
            'line' => $starts[$n] + 1,
            'key' => $valid ? $name : null,
            'why' => $m[1] ?? 'a line the parser cannot read',
            'quote' => $value !== null && (str_contains($value, "'") || str_contains($value, '$')) ? '"' : "'",
        ];
    }

    return $out;
}

/** @param list<array{line:int,key:?string,why:string,quote:string}> $refusals */
function env_check_report(array $refusals): string
{
    $out = '';
    foreach ($refusals as $r) {
        $q = $r['quote'];
        if ($r['line'] === 0) {
            $out .= "stop: the parser of Laravel refuses .env as a whole: {$r['why']} (is the file UTF-8?).\n"
                ."  توقف: المحلّل لا يقرأ ملف .env كله (هل الملف بترميز UTF-8؟).\n";
        } elseif ($r['key'] !== null) {
            $k = $r['key'];
            $out .= "stop: .env line {$r['line']}, the value of {$k}: {$r['why']}.\n"
                ."  fix: write the value between {$q}{$q}, as it is: {$k}={$q}<the value>{$q}\n"
                ."  توقف: السطر {$r['line']} من .env، قيمة {$k} لا تُقرأ.\n"
                ."  الإصلاح: اكتب القيمة كما هي بين علامتَي {$q}{$q}: {$k}={$q}<القيمة>{$q}\n";
        } else {
            $out .= "stop: .env line {$r['line']} is not KEY=value: {$r['why']}.\n"
                ."  fix: correct the name before the =, or put # at the start of the line.\n"
                ."  توقف: السطر {$r['line']} من .env ليس على شكل KEY=value.\n"
                ."  الإصلاح: صحّح الاسم قبل علامة =، أو ضع # في أول السطر.\n";
        }
    }

    return $out
        ."Nothing was changed, and the server is running. Fix these lines of appgo/.env yourself, then run this block again.\n"
        ."لم يتغيّر شيء، والخادم يعمل. أصلح هذه الأسطر في appgo/.env بنفسك، ثم شغّل هذه الخطوة من جديد.\n";
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    [$env, $autoload] = array_slice($argv, 1) + [null, '/app/vendor/autoload.php'];
    if ($env === null || ! is_file($env) || ! is_file($autoload)) {
        fwrite(STDERR, "usage: env-check.php <.env> [<vendor/autoload.php>]\n");
        exit(2);
    }
    require $autoload;
    $content = (string) file_get_contents($env);
    $refusals = env_check_refusals($content);
    if ($refusals === []) {
        try {
            (new Parser())->parse($content);
        } catch (Throwable $e) {
            $refusals = [['line' => 0, 'key' => null, 'why' => preg_replace('/ at \[.*$/s', '', $e->getMessage()), 'quote' => "'"]];
        }
    }
    if ($refusals !== []) {
        echo env_check_report($refusals);
        exit(1);
    }
    echo ".env: the parser of Laravel reads every line.\n";
    exit(0);
}
