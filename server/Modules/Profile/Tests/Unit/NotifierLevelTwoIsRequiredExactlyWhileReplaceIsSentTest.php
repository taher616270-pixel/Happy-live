<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Unit;

use App\Features\BaseCapabilities;
use PHPUnit\Framework\TestCase;

/**
 * Profile asks the base for the notifier at level 2 (`base:notifier@2`, the level that has `opts.replace`) exactly while its code sends that option.
 * A call with no requirement installs the feature on a base whose notifier does not know the option and drops it without a word (the bell gets
 * a row for every return of a visitor); a requirement with no call keeps the feature off a base that would serve it. The scan reads the code of the module (not its tests) for the string 'replace'
 * in a file that names the Notifier, the way an option is written, `'replace' => [...]` or `$opts['replace']`.
 */
final class NotifierLevelTwoIsRequiredExactlyWhileReplaceIsSentTest extends TestCase
{
    /** true when the source names the Notifier and holds 'replace' as a string, not in a comment and not in a function name such as str_replace */
    private static function sendsReplace(string $source): bool
    {
        if (! str_contains($source, 'Notifier')) {
            return false;
        }
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING && substr($token[1], 1, -1) === 'replace') {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> the files of the module, tests aside, that send the option, relative to the module */
    private function filesSendingReplace(): array
    {
        $module = dirname(__DIR__, 2);
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($module, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (! $file->isFile() || strtolower($file->getExtension()) !== 'php' || str_contains($path, '/Tests/')) {
                continue;
            }
            if (self::sendsReplace((string) file_get_contents($path))) {
                $found[] = substr($path, strlen(str_replace('\\', '/', $module)) + 1);
            }
        }
        sort($found);

        return $found;
    }

    /** the notifier level the manifest requires, 0 when it names none */
    private function notifierLevelRequired(): int
    {
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/feature.json'), true);
        $level = 0;
        foreach ((array) ($manifest['requires'] ?? []) as $requirement) {
            $parsed = is_string($requirement) ? BaseCapabilities::parse($requirement) : null;
            if ($parsed !== null && $parsed[0] === 'notifier') {
                $level = max($level, $parsed[1]);
            }
        }

        return $level;
    }

    public function test_the_scan_tells_the_option_from_the_words_around_it(): void
    {
        $this->assertTrue(self::sendsReplace("<?php Notifier::send('x', \$u, [], ['replace' => ['since' => 1]]);"));
        $this->assertTrue(self::sendsReplace("<?php \$opts['replace'] = [1]; Notifier::send('x', \$u, [], \$opts);"));
        $this->assertTrue(self::sendsReplace('<?php Notifier::send("x", $u, [], ["replace" => [1]]);'));

        $this->assertFalse(self::sendsReplace("<?php Notifier::send('x', \$u, [], ['image' => 'a']);"), 'a notice with no option');
        $this->assertFalse(self::sendsReplace("<?php // Notifier opts.replace updates the earlier row\nNotifier::send('x', \$u);"), 'a comment');
        $this->assertFalse(self::sendsReplace("<?php Notifier::send('x', \$u); \$t = str_replace('a', 'b', \$t);"), 'a function name');
        $this->assertFalse(self::sendsReplace("<?php \$opts = ['replace' => [1]]; return \$opts;"), 'a file that never names the Notifier');
    }

    public function test_profile_requires_notifier_level_two_exactly_while_its_code_sends_replace(): void
    {
        $sending = $this->filesSendingReplace();
        $level = $this->notifierLevelRequired();

        if ($sending !== []) {
            $this->assertGreaterThanOrEqual(
                2,
                $level,
                implode(', ', $sending) . ' sends the notifier option replace, which only level 2 has, and feature.json '
                    . ($level === 0 ? 'does not require the notifier' : "requires base:notifier@{$level}") . ': write base:notifier@2 in requires',
            );
        } else {
            $this->assertSame(
                0,
                $level,
                "feature.json requires base:notifier@{$level}, and no code of the module sends the notifier option replace: take the requirement out",
            );
        }
        if ($level > 0) {
            $this->assertGreaterThanOrEqual($level, (new BaseCapabilities())->level('notifier'), 'the base this runs on offers what the manifest requires');
        }
    }
}
