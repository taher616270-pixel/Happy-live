<?php

namespace Tests\Feature\Rewards;

use PHPUnit\Framework\TestCase;

/**
 * There is ONE list of reward kinds: App\Rewards\RewardKinds. A second registry (a class that keeps its own static array of prize kinds, or a
 * second `register(... RewardKind)`) is how seven lists happened. The engine's own class files may hold the list; the older base ports that
 * the owners still register in (RewardGrant, RewardPickers, PrizeKinds) are listed in WAITING and may only shrink: they are emptied in P4.
 *
 * Also: the engine in app/Rewards names no feature (a feature is installed or not; the base never knows its name).
 */
final class NoSecondRewardRegistryTest extends TestCase
{
    /** the older registries that still exist (plan section 0, rows 2-7), until the owners move their kinds to RewardKinds (P2) and P4 removes them */
    private const WAITING = [
        'app/Services/Rewards/RewardGrant.php',
        'app/Support/Rewards/PrizeKinds.php',
        'app/Support/Rewards/RewardPickers.php',
        'app/Admin/Support/RewardKinds.php',
        'app/Features/RewardTypes.php',
        'Modules/Events/Support/EventRewardKinds.php',
    ];

    #[\PHPUnit\Framework\Attributes\Group('monorepo')]
    public function test_no_class_outside_the_engine_keeps_a_list_of_reward_kinds(): void
    {
        $found = [];
        foreach ($this->files() as $path => $code) {
            if (str_starts_with($path, 'app/Rewards/') || in_array($path, self::WAITING, true)) {
                continue;
            }
            if ($this->keepsAKindList($code)) {
                $found[] = $path;
            }
        }
        $this->assertSame([], $found, 'register the kind in App\Rewards\RewardKinds');
    }

    #[\PHPUnit\Framework\Attributes\Group('monorepo')]
    public function test_the_waiting_ports_still_hold_a_list(): void
    {
        $files = $this->files();
        foreach (self::WAITING as $path) {
            $this->assertTrue($this->keepsAKindList($files[$path] ?? ''), "$path holds no list any more: take it off WAITING");
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('monorepo')]
    public function test_the_engine_names_no_feature(): void
    {
        $names = [];
        foreach ($this->files() as $path => $code) {
            if (! str_starts_with($path, 'app/Rewards/')) {
                continue;
            }
            foreach (token_get_all($code) as $t) {
                if (is_array($t) && in_array($t[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true) && str_contains($t[1], 'Modules\\')) {
                    $names[] = $path . ' ' . $t[1];
                }
            }
        }
        $this->assertSame([], $names);
    }

    public function test_the_check_sees_a_second_list(): void
    {
        $this->assertTrue($this->keepsAKindList('<?php class X { private static array $kinds = []; public static function register(RewardKind $k): void { self::$kinds[$k->key()] = $k; } }'));
        $this->assertTrue($this->keepsAKindList('<?php class X { private array $granters = []; public function register(RewardGranter $g): void { $this->granters[] = $g; } }'));
        $this->assertFalse($this->keepsAKindList('<?php class X { private array $rows = []; public function add(string $k): void { $this->rows[] = $k; } }'));
    }

    /** a class about rewards or prizes with a `register*` method and a property array that keeps what was registered */
    private function keepsAKindList(string $code): bool
    {
        return preg_match('/function\s+register\w*\s*\(/', $code) === 1
            && preg_match('/(?:private|protected|public)\s+(?:static\s+)?array\s+\$(?:kinds|granters|pickers|registered|reclaim|lists)\b/', $code) === 1
            && preg_match('/Prize|Reward(?:Kind|Type|Grant|Picker)/', $code) === 1;
    }

    /** @return array<string,string> path => code of every class under app/ and Modules/ that is not a test */
    private function files(): array
    {
        $root = dirname(__DIR__, 3);
        $out = [];
        foreach (['app', 'Modules'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
                if ($file->getExtension() === 'php' && ! str_contains($path, '/Tests/') && ! str_contains($path, '/node_modules/')) {
                    $out[$path] = (string) file_get_contents($file->getPathname());
                }
            }
        }

        return $out;
    }
}
