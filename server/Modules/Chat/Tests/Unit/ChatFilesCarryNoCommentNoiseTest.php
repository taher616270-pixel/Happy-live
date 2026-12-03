<?php

namespace Modules\Chat\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The chat ships without commentary: no comment in the files of the chat or its add-ons tells a history (was, legacy, Phase 8) or leaves work
 * behind (TODO, FIXME, HACK), and none names the old realtime provider. Docblocks stay only on the ports (Contracts).
 */
final class ChatFilesCarryNoCommentNoiseTest extends TestCase
{
    private const BANNED = '/\b(legacy|todo|fixme|hack|phase\s*\d*|centri' . 'fug\w*)\b/i';

    /** @return list<array{string, string}> path, comment text */
    private function comments(): array
    {
        $found = [];
        foreach (['Chat', 'ChatGroups', 'ChatChannels', 'ChatStories'] as $module) {
            $root = dirname(__DIR__, 3) . '/' . $module;
            if (! is_dir($root)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = str_replace(chr(92), '/', (string) $file);
                if (! str_ends_with($path, '.php') || str_ends_with($path, '.blade.php') || str_contains($path, '/Tests/')) {
                    continue;
                }
                foreach (token_get_all((string) file_get_contents($path)) as $token) {
                    if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                        $found[] = [$path, $token[1]];
                    }
                }
            }
        }

        return $found;
    }

    public function test_no_comment_carries_a_banned_word(): void
    {
        $hits = [];
        foreach ($this->comments() as [$path, $text]) {
            if (preg_match(self::BANNED, $text) === 1) {
                $hits[] = $path;
            }
        }

        $this->assertSame([], array_values(array_unique($hits)));
    }

    public function test_the_only_docblocks_left_are_the_ports(): void
    {
        $outside = [];
        foreach ($this->comments() as [$path, $text]) {
            if (! str_contains($path, '/Contracts/') && ! str_ends_with($path, '/Support/MessageTypes.php')) {
                $outside[] = $path;
            }
        }

        $this->assertSame([], array_values(array_unique($outside)));
    }
}
