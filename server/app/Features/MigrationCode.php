<?php

declare(strict_types=1);

namespace App\Features;

/**
 * A migration that ran is never edited, but its comments are not what ran. The inventory keeps the sha256 of the bytes that were released; a file whose
 * comments were reworded afterwards is listed in the inventory's `comment_edits` (path => sha256 of its code), and it passes as long as its code,
 * token by token, is the released one. `php tools/migrations/inventory.php --comments-only=<path> --was=<the released file>` writes that entry.
 */
final class MigrationCode
{
    /** what can make a comment or a line break part of the result: such a file has no code hash, its bytes count */
    private const READS_ITSELF = '/__LINE__|__halt_compiler|getDocComment|getFileName|__FILE__|token_get_all|php_strip_whitespace/i';

    /** sha256 of the PHP tokens in order, without comments and white space between them; null when the file cannot be judged by its code */
    public static function hash(string $source): ?string
    {
        $source = str_replace("\r\n", "\n", $source);
        if (preg_match(self::READS_ITSELF, $source) === 1) {
            return null;
        }
        try {
            $tokens = \PhpToken::tokenize($source, TOKEN_PARSE);
        } catch (\ParseError) {
            return null;
        }
        $ctx = hash_init('sha256');
        foreach ($tokens as $t) {
            if ($t->is([T_COMMENT, T_DOC_COMMENT, T_WHITESPACE])) {
                continue;
            }
            $text = $t->is(T_OPEN_TAG) ? '<?php' : $t->text;
            hash_update($ctx, strlen($text) . "\0" . $text . "\0");   // the length keeps two tokens apart from one
        }

        return hash_final($ctx);
    }

    /** $recorded: the released hash of the bytes. $code: the `comment_edits` entry of this file, or null */
    public static function isReleased(string $source, string $recorded, mixed $code): bool
    {
        if (hash_equals(strtolower($recorded), hash('sha256', str_replace("\r\n", "\n", $source)))) {
            return true;
        }
        $now = is_string($code) ? self::hash($source) : null;

        return $now !== null && hash_equals($code, $now);
    }
}
