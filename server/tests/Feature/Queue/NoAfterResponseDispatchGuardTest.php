<?php

namespace Tests\Feature\Queue;

use PHPUnit\Framework\TestCase;

/**
 * ->afterResponse() (and dispatchAfterResponse) puts a callback on the application's terminating list. On a long-lived app (Octane) the
 * list is never emptied, so every later request runs every earlier one again: a push, a reset mail or a chat fan-out repeated, and the
 * real one arriving late. Work that must not hold the answer goes to a queue (a job on the right queue); a cheap one is called inline.
 *
 * Nothing in app/ or Modules/ may call it. WAITING lists the feature files that still do (their owners fix them); the list may only shrink:
 * a file that no longer calls it must leave the list.
 */
final class NoAfterResponseDispatchGuardTest extends TestCase
{
    /** feature files still calling it: path => the owner who has to move it to a job */
    private const WAITING = [
    ];

    #[\PHPUnit\Framework\Attributes\Group('monorepo')]
    public function test_nothing_outside_the_waiting_list_defers_work_with_after_response(): void
    {
        $found = $this->callers();

        $this->assertSame([], array_values(array_diff(array_keys($found), array_keys(self::WAITING))), 'a new ->afterResponse() call: queue a job instead');
    }

    #[\PHPUnit\Framework\Attributes\Group('monorepo')]
    public function test_the_waiting_list_holds_only_files_that_still_call_it(): void
    {
        $found = $this->callers();

        $this->assertSame([], array_values(array_diff(array_keys(self::WAITING), array_keys($found))), 'fixed: take the file off WAITING');
    }

    public function test_the_scan_sees_the_call_and_ignores_comments_and_strings(): void
    {
        $code = implode(PHP_EOL, ['<?php', '// ->afterResponse()', '$a = "->afterResponse()";', '/* ->afterResponse() */', 'dispatch(fn () => 1)->afterResponse();']);

        $this->assertSame([5], $this->linesCalling($code));
    }

    /** @return array<string, list<int>> */
    private function callers(): array
    {
        $root = dirname(__DIR__, 3);
        $found = [];
        foreach (['app', 'Modules'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $path = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
                if (str_contains($path, '/Tests/') || str_contains($path, '/node_modules/')) {
                    continue;
                }
                $lines = $this->linesCalling((string) file_get_contents($file->getPathname()));
                if ($lines !== []) {
                    $found[$path] = $lines;
                }
            }
        }
        ksort($found);

        return $found;
    }

    /** @return list<int> */
    private function linesCalling(string $code): array
    {
        $tokens = token_get_all($code);
        $lines = [];
        foreach ($tokens as $i => $t) {
            if (! is_array($t) || $t[0] !== T_STRING || ! in_array($t[1], ['afterResponse', 'dispatchAfterResponse'], true)) {
                continue;
            }
            $prev = $this->neighbour($tokens, $i, -1);
            $next = $this->neighbour($tokens, $i, 1);
            if ($next === '(' && is_array($prev) && in_array($prev[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], true)) {
                $lines[] = $t[2];
            }
        }

        return $lines;
    }

    private function neighbour(array $tokens, int $i, int $step): mixed
    {
        for ($j = $i + $step; isset($tokens[$j]); $j += $step) {
            if (is_array($tokens[$j]) && in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return $tokens[$j];
        }

        return null;
    }
}
