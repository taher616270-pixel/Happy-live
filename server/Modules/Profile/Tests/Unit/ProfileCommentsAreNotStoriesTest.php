<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Unit;

use Tests\TestCase;

/**
 * A comment in the profile explains a reason that the code does not show, and nothing else: no history (legacy, used to, until a date, moved
 * from), no ticket or person, no TODO, no code that was commented out. The migrations, the replays and the one-off scripts are history by nature.
 */
final class ProfileCommentsAreNotStoriesTest extends TestCase
{
    private const STORY = '/\blegacy\b|\bTODO\b|\bFIXME\b|\bHACK\b|\bused to\b|\bno longer\b|\bnot any more\b|\buntil 20\d\d|\bmoved (verbatim|as it was)\b|\brelocated\b|\bretired\b|\b(PF|CR|UD)-\d+\b|#\d{2,4}\b|\b(menna|john|hana|hosny|karam|ammar)\b/i';

    private const CODE = '/^(\$[\w>\[\]\'"-]+\s*(=|->)|return\b|Log::\w+\(|\w+\(.*\);\s*$)/';

    /** @return list<string> the text of every comment line, with its file and line */
    private function comments(): array
    {
        $root = dirname(__DIR__, 2);
        $out = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (! preg_match('/\.php$/', $path) || preg_match('#/(Tests|deploy|Database/(Migrations|Replays))/#', $path)) {
                continue;
            }
            foreach (preg_split('/\R/', (string) file_get_contents($path)) as $n => $line) {
                if (preg_match('#^\s*(//|\*|/\*\*|\#)\s?(.*)$#', $line, $m)) {
                    $out[] = substr($path, strlen($root) + 1) . ':' . ($n + 1) . ':' . $m[2];
                }
            }
        }

        return $out;
    }

    public function test_no_comment_tells_history_names_a_ticket_or_keeps_dead_code(): void
    {
        $comments = $this->comments();
        $this->assertGreaterThan(300, count($comments), 'the comments were read');

        $found = array_values(array_filter($comments, function (string $c): bool {
            $text = substr($c, strpos($c, ':', strpos($c, ':') + 1) + 1);

            return preg_match(self::STORY, $text) === 1 || (str_contains($c, '://') === false && preg_match(self::CODE, trim($text)) === 1 && ! str_starts_with(trim($text), '@'));
        }));

        $this->assertSame([], $found, 'these comments tell a story or hold code:');
    }

    public function test_the_guard_sees_a_story_and_dead_code(): void
    {
        $this->assertSame(1, preg_match(self::STORY, 'the legacy path'));
        $this->assertSame(1, preg_match(self::STORY, 'an upload used to run first'));
        $this->assertSame(1, preg_match(self::STORY, 'fixed in #380'));
        $this->assertSame(0, preg_match(self::STORY, 'the order matters: the row is read before the write'));
        $this->assertSame(1, preg_match(self::CODE, 'Log::error("x");'));
        $this->assertSame(1, preg_match(self::CODE, '$x = 1;'));
        $this->assertSame(0, preg_match(self::CODE, 'the row is read before the write'));
    }
}
