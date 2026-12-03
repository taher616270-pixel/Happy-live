<?php

namespace Modules\Wallet\Tests\Support;

/**
 * Finds the PUBLIC methods of controller classes (token based, comments ignored) whose body writes the coin balance
 * `users.coin_balance` directly: increment('coin_balance'..), decrement('coin_balance'..), `->coin_balance +=` / `-=`, `UPDATE users SET coin_balance`, or
 * `'coin_balance' => DB::raw(`. Routing/use is not decided here: the caller subtracts what a route reaches and what other code calls.
 * Used by ControllerMethodsWithoutRouteDoNotWriteBalanceTest.
 */
final class BalanceWritingControllerMethods
{
    private const PATTERNS = [
        '/\b(increment|decrement)\s*\(\s*[\'"]coin_balance[\'"]/i',
        '/->\s*coin_balance\s*[+\-]=/',
        '/UPDATE\s+`?users`?\s+SET\s+`?coin_balance`?\b/i',
        '/[\'"]coin_balance[\'"]\s*=>\s*(\\\\?Illuminate\\\\Support\\\\Facades\\\\)?DB::raw\s*\(/i',
        '/DB::raw\s*\(\s*[\'"]\s*`?coin_balance`?\s*[+\-]/i',
    ];

    /**
     * @return list<array{class: string, method: string, line: int, hit: string}>
     */
    public static function inFile(string $path): array
    {
        $code = (string) file_get_contents($path);
        $tokens = token_get_all($code);
        $n = count($tokens);

        $namespace = '';
        $found = [];
        $classStack = []; // [name, depthAtBody]
        $depth = 0;
        $pendingClass = null;
        $modifiers = [];

        for ($i = 0; $i < $n; $i++) {
            $t = $tokens[$i];
            $id = is_array($t) ? $t[0] : null;
            $text = is_array($t) ? $t[1] : $t;

            if ($id === T_NAMESPACE) {
                $namespace = '';
                for ($j = $i + 1; $j < $n && $tokens[$j] !== ';' && $tokens[$j] !== '{'; $j++) {
                    if (is_array($tokens[$j]) && in_array($tokens[$j][0], [T_STRING, T_NAME_QUALIFIED], true)) {
                        $namespace .= $tokens[$j][1];
                    }
                }
                continue;
            }
            if (($id === T_CLASS || $id === T_TRAIT) && ! self::previousIs($tokens, $i, T_DOUBLE_COLON) && ! self::previousIs($tokens, $i, T_NEW)) {
                for ($j = $i + 1; $j < $n; $j++) {
                    if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING) {
                        $pendingClass = $tokens[$j][1];
                        break;
                    }
                }
                continue;
            }
            if ($id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES || $text === '{') {
                $depth++;
                if ($pendingClass !== null) {
                    $classStack[] = [$pendingClass, $depth];
                    $pendingClass = null;
                }
                $modifiers = [];
                continue;
            }
            if ($text === '}') {
                if ($classStack && end($classStack)[1] === $depth) {
                    array_pop($classStack);
                }
                $depth--;
                $modifiers = [];
                continue;
            }
            if ($text === ';') {
                $modifiers = [];
                continue;
            }
            if (in_array($id, [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_FINAL, T_ABSTRACT], true)) {
                $modifiers[] = $id;
                continue;
            }
            if ($id === T_FUNCTION && $classStack && $depth === end($classStack)[1]) {
                $name = null;
                for ($j = $i + 1; $j < $n; $j++) {
                    if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING) {
                        $name = $tokens[$j][1];
                        break;
                    }
                    if ($tokens[$j] === '(') {
                        break;
                    }
                }
                $isPublic = ! in_array(T_PRIVATE, $modifiers, true) && ! in_array(T_PROTECTED, $modifiers, true);
                $modifiers = [];
                if ($name === null) {
                    continue;
                }
                // Body: from the first '{' after the signature to its match ('abstract' ends at ';').
                $body = '';
                $d = 0;
                $started = false;
                $line = is_array($t) ? $t[2] : 0;
                for ($j = $i; $j < $n; $j++) {
                    $tk = $tokens[$j];
                    $tid = is_array($tk) ? $tk[0] : null;
                    $tx = is_array($tk) ? $tk[1] : $tk;
                    if (! $started && $tx === ';') {
                        break;
                    }
                    if ($tid === T_CURLY_OPEN || $tid === T_DOLLAR_OPEN_CURLY_BRACES || $tx === '{') {
                        $started = true;
                        $d++;
                    } elseif ($tx === '}') {
                        $d--;
                    }
                    if ($tid !== T_COMMENT && $tid !== T_DOC_COMMENT) {
                        $body .= $tx;
                    }
                    if ($started && $d === 0) {
                        $i = $j;
                        break;
                    }
                }
                if ($isPublic && $started) {
                    foreach (self::PATTERNS as $re) {
                        if (preg_match($re, $body, $m)) {
                            $found[] = ['class' => ltrim($namespace . '\\' . end($classStack)[0], '\\'), 'method' => $name, 'line' => $line, 'hit' => trim($m[0])];
                            break;
                        }
                    }
                }
                // The body's braces were consumed here: depth is back to the class body level.
                continue;
            }
        }

        return $found;
    }

    /**
     * Every method-ish name the given files USE (comments ignored): `->name`, `?->name`, `::name`, a quoted bare word
     * ('name' in a callable array) and the `name` of a 'Class@name' string. A declaration is not a use.
     *
     * @param  iterable<string>  $files
     * @return array<string, int> lowercase name => occurrences
     */
    public static function usedNames(iterable $files): array
    {
        $used = [];
        foreach ($files as $path) {
            $tokens = token_get_all((string) file_get_contents($path));
            $prev = null;
            foreach ($tokens as $t) {
                if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                if (is_array($t) && $t[0] === T_STRING && is_array($prev) && in_array($prev[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], true)) {
                    $k = strtolower($t[1]);
                    $used[$k] = ($used[$k] ?? 0) + 1;
                } elseif (is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING) {
                    $v = trim($t[1], '\'"');
                    $v = str_contains($v, '@') ? substr($v, strrpos($v, '@') + 1) : $v;
                    if (preg_match('/^[A-Za-z_]\w*$/', $v)) {
                        $k = strtolower($v);
                        $used[$k] = ($used[$k] ?? 0) + 1;
                    }
                }
                $prev = $t;
            }
        }

        return $used;
    }

    private static function previousIs(array $tokens, int $i, int $id): bool
    {
        for ($j = $i - 1; $j >= 0; $j--) {
            if (is_array($tokens[$j]) && in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return is_array($tokens[$j]) && $tokens[$j][0] === $id;
        }

        return false;
    }
}
