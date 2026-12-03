<?php

namespace App\Support\Uploads;

/**
 * UP-1: the one check for bytes that could be interpreted rather than played. Both doors an upload can come through use it
 * (the signed receiver, Uploads::store), so a file one door refuses can never be accepted by the other.
 *
 * A JPEG with PHP appended is still a valid JPEG, so a signature check alone passes it; it only stays harmless while nothing
 * routes /storage through an interpreter. The markup probe is bounded to the first 512 bytes on purpose - that is the window a
 * browser content-sniffs - so a tag-like byte run deep inside a 200 MB video is not mistaken for an attack.
 *
 * PHP in bytes that are CONFIRMED binary media (image/video/audio whose magic bytes matched) is decided by what PHP itself would
 * do. A compressed video holds an open tag (the echo form, or the short form followed by white space) by pure chance every few MB,
 * so the bare tag cannot be the verdict. From each open tag the PHP tokenizer reads up to WINDOW bytes; the bytes are executable
 * only when they make a program PHP would actually run: the code up to its first close tag (or the end of the data) parses, and
 * it holds more than tags and comments. A bad character or a syntax error means PHP would refuse the whole file, so random data
 * (which stops the tokenizer within a few bytes) is not flagged, while `<?=`id`;\xFF;` followed by anything is - PHP takes any
 * byte from 0x80 as part of a name. A program that still parses cleanly when the window ends is refused as well, so padding
 * cannot hide one. Text, unknown and active types keep the plain probe.
 */
final class ActiveContent
{
    private const HEAD_BYTES = 512;

    private const CHUNK = 1048576;

    private const WINDOW = 16384;

    /** Look-ahead per open tag: a cheap first look kills random data, only a clean prefix is read further. */
    private const STAGES = [64, 4096, 16384];

    private const MAX_CANDIDATES = 20000;

    private const MAX_SURVIVORS = 64;

    /** Open tags still clean after the first 64 bytes: a few hundred per 200 MB of real video (strings and comments swallow bytes). */
    private const MAX_FIRST_LOOKS = 1024;

    private const MAX_COMMENTS = 64;

    /** @return bool true when the bytes carry PHP, markup a browser would render, or an executable */
    public static function inBytes(string $bytes, bool $confirmedMedia = false): bool
    {
        $st = ['cand' => 0, 'surv' => 0, 'looks' => 0, 'comments' => 0];
        $php =$confirmedMedia ? self::executablePhp($bytes, true, $st)[0] : self::hasPhpOpen($bytes);

        return $php || self::headIsActive(substr($bytes, 0, self::HEAD_BYTES));
    }

    /** Same verdict as inBytes() for a file on disk, read in chunks so a large video is never held in memory. */
    public static function inFile(string $path, bool $confirmedMedia = false): bool
    {
        $h = @fopen($path, 'rb');
        if ($h === false) {
            return true;
        }
        try {
            $head = (string) fread($h, self::HEAD_BYTES);
            if (self::headIsActive($head)) {
                return true;
            }
            rewind($h);
            $carry = '';
            $st = ['cand' => 0, 'surv' => 0, 'looks' => 0, 'comments' => 0];
            while (! feof($h)) {
                $chunk = fread($h, self::CHUNK);
                if ($chunk === false) {
                    return true;
                }
                $window = $carry . $chunk;
                if ($confirmedMedia) {
                    $last = feof($h);
                    [$found, $resume] = self::executablePhp($window, $last, $st);
                    if ($found) {
                        return true;
                    }
                    $carry = $last ? '' : substr($window, $resume);
                } else {
                    if (self::hasPhpOpen($window)) {
                        return true;
                    }
                    $carry = substr($window, -4);
                }
            }
            if ($confirmedMedia && self::executablePhp($carry, true, $st)[0]) {
                return true;
            }
        } finally {
            fclose($h);
        }

        return false;
    }

    private static function hasPhpOpen(string $b): bool
    {
        $open = chr(60) . chr(63);

        return stripos($b, $open . 'php') !== false || str_contains($b, $open . '=');
    }

    /**
     * @param array{cand: int, surv: int, looks: int, comments: int} $st counters that live for the whole file
     *
     * @return array{0: bool, 1: int} whether PHP would run something in $b, and from which offset a streaming caller must keep
     *                                the bytes (open tags nearer the end than WINDOW are judged once more data, or the end, is known)
     */
    private static function executablePhp(string $b, bool $final, array &$st): array
    {
        $len = strlen($b);
        $upTo = $final ? $len : max(0, $len - self::WINDOW);
        $at = 0;
        while ($at < $upTo && ($at = strpos($b, chr(60) . chr(63), $at)) !== false && $at < $upTo) {
            $pos = $at;
            $at += 2;
            $c = $b[$pos + 2] ?? '';
            $five = substr($b, $pos, 5);
            // the forms nobody writes by accident (echo tag, php + white space, short tag + white space) are judged on any real token;
            // the short tag glued to a name (only live with short_open_tag=On) must show something that can run code
            $strict = false;
            if ($c === '=') {
                $rewrite = false;
            } elseif ($c === '' || ctype_space($c)) {
                $rewrite = true;
            } elseif (strcasecmp($five, chr(60) . chr(63) . 'php') === 0 && (($b[$pos + 5] ?? '') === '' || ctype_space($b[$pos + 5]))) {
                $rewrite = false;
            } elseif (ctype_alpha($c) || $c === '_' || $c === '$' || $c === '(' || ord($c) >= 0x80) {
                // what PHP runs under short_open_tag=On
                $rewrite = true;
                $strict = true;
            } else {
                continue;
            }
            // a crafted file could hold an open tag every few bytes; no honest media does
            if (++$st['cand'] > self::MAX_CANDIDATES) {
                return [true, $upTo];
            }
            foreach (self::STAGES as $i => $w) {
                $slice = substr($b, $pos, $w);
                $truncated = strlen($slice) >= $w;
                if ($rewrite) {
                    $slice = chr(60) . chr(63) . 'php ' . substr($slice, 2);
                }
                $cpre = null;
                $v = self::verdict($slice, $truncated, $strict, $cpre);
                if ($v === 'open' && $cpre !== null) {
                    // an unterminated block comment swallows whatever follows it, random bytes included; PHP goes on after its end
                    if (++$st['comments'] > self::MAX_COMMENTS) {
                        return [true, $upTo];
                    }
                    $v = self::afterComment($b, $pos + strlen($cpre) - ($rewrite ? 4 : 0), $cpre, $final, $strict);
                }
                if ($v === 'yes') {
                    return [true, $upTo];
                }
                if ($v === 'no') {
                    break;
                }
                // still a clean prefix of a program: look further. A string or comment swallows random bytes for a while, so only a prefix
                // that stays clean through the second look counts against the file
                if ($i === count(self::STAGES) - 1) {
                    return [true, $upTo];
                }
                if ($i === 0 && ++$st['looks'] > self::MAX_FIRST_LOOKS) {
                    return [true, $upTo];
                }
                if ($i === 1 && ++$st['surv'] > self::MAX_SURVIVORS) {
                    return [true, $upTo];
                }
            }
        }

        return [false, $upTo];
    }

    /**
     * The program after a block comment that did not end inside the window: PHP resumes at the first star-slash.
     *
     * @param string $before the program text up to the comment
     * @param int    $at     offset in $b where the comment starts
     */
    private static function afterComment(string $b, int $at, string $before, bool $final, bool $strict): string
    {
        for ($round = 0; $round < 8; $round++) {
            $end = strpos($b, '*' . '/', $at + 2);
            if ($end === false) {
                // no end anywhere in the data: PHP refuses the file; with more data to come the end may still arrive
                return $final ? 'no' : 'yes';
            }
            $tail = substr($b, $end + 2, self::WINDOW);
            if (! $final && $end + 2 + self::WINDOW > strlen($b)) {
                return 'yes';
            }
            $cpre = null;
            $v = self::verdict($before . ' ' . $tail, strlen($tail) >= self::WINDOW, $strict, $cpre);
            if ($v !== 'open') {
                return $v;
            }
            if ($cpre === null) {
                return 'yes';
            }
            $at = $end + 2 + strlen($cpre) - strlen($before) - 1;
            $before = $cpre;
        }

        return 'yes';
    }

    /**
     * @param string|null $commentBefore set to the program text before the comment when the code ends inside an unterminated block comment
     *
     * @return string 'yes' PHP would run it, 'no' it would not, 'open' a clean prefix of a program that goes on past the window
     */
    private static function verdict(string $code, bool $truncated, bool $strict, ?string &$commentBefore = null): string
    {
        $program = '';
        $closed = false;
        $real = false;
        $last = null;
        $lastText = '';
        foreach (@token_get_all($code) as $t) {
            if (is_string($t)) {
                $program .= $t;
                $real = $real || ! $strict || $t === '(' || $t === '`';
                $last = $t;

                continue;
            }
            if ($t[0] === T_BAD_CHARACTER) {
                return 'no';
            }
            $program .= $t[1];
            if ($t[0] === T_CLOSE_TAG) {
                $closed = true;
                break;
            }
            if ($t[0] !== T_WHITESPACE) {
                $last = $t[0];
                $lastText = $t[1];
            }
            if ($strict) {
                $real = $real || in_array($t[0], [T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE, T_NEW], true);
            } elseif (! in_array($t[0], [T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML], true)) {
                $real = true;
            }
        }
        $cut = ! $closed && $truncated;
        if (! $real && ! $cut) {
            return 'no';
        }
        try {
            @token_get_all($program, TOKEN_PARSE);
        } catch (\ParseError $e) {
            if ($cut && $last === T_COMMENT && str_starts_with($lastText, '/*') && ! str_ends_with($lastText, '*/')) {
                $commentBefore = substr($program, 0, -strlen($lastText));

                return 'open';
            }
            if ($cut && (str_contains($e->getMessage(), 'end of file') || str_contains($e->getMessage(), 'Unterminated comment') || $last === T_ENCAPSED_AND_WHITESPACE)) {
                return 'open';
            }

            return 'no';
        }

        return $cut ? 'open' : 'yes';
    }
    private static function headIsActive(string $head): bool
    {
        // Executables: ELF, Windows PE/DOS, shebang scripts.
        if (str_starts_with($head, "\x7FELF") || str_starts_with($head, 'MZ') || str_starts_with($head, '#!')) {
            return true;
        }

        $lower = strtolower($head);
        foreach ([chr(60) . 'script', chr(60) . 'html', chr(60) . '!doctype', chr(60) . 'svg', chr(60) . chr(63) . 'xml'] as $marker) {
            if (str_contains($lower, $marker)) {
                return true;
            }
        }

        return false;
    }
}
