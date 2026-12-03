<?php

namespace Modules\Live\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The base asks ports and answers events; it never names the live feature or its add-ons (live, pk_live, live_team_pk,
 * live_beauty): not their classes, not their tables. Comments are free text and are not read.
 *
 * Checked on the code tokens of app/, routes/ and config/ (the seeders and migrations of the base are history and are not).
 */
class BaseDoesNotNameTheLiveFeaturesTest extends TestCase
{
    private const FORBIDDEN = [
        'Modules\\Live\\', 'Modules\\LivePk\\', 'Modules\\LiveBeauty\\', 'Modules\\TaskStream\\',
        'live_tap_totals', 'live_session_viewers', 'pk_battles', 'task_streams', 'task_stream_rooms', 'task_stream_invitations', 'pk_sessions',
    ];

    /** @return list<string> "file:line what" */
    private function offences(string $root, array $dirs, array $forbidden): array
    {
        $found = [];
        foreach ($dirs as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'php' || str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }
                foreach (token_get_all((string) file_get_contents($file->getPathname())) as $tok) {
                    if (! is_array($tok) || ! in_array($tok[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                        continue;
                    }
                    $text = str_replace('\\\\', '\\', $tok[1]);
                    foreach ($forbidden as $name) {
                        if (str_contains($text, $name)) {
                            $found[] = str_replace($root . '/', '', str_replace('\\', '/', $file->getPathname())) . ':' . $tok[2] . ' ' . $name;
                        }
                    }
                }
            }
        }

        return $found;
    }

    public function test_the_base_code_does_not_name_the_live_features(): void
    {
        $root = str_replace('\\', '/', dirname(__DIR__, 4));

        $this->assertSame([], $this->offences($root, ['app', 'routes', 'config'], self::FORBIDDEN), 'ask a port (StreamPkBattles), listen to the event, or register from the feature');
    }

    public function test_the_checker_catches_a_class_a_string_and_a_table(): void
    {
        $dir = sys_get_temp_dir() . '/live-guard-' . bin2hex(random_bytes(4));
        mkdir($dir . '/app', 0777, true);
        file_put_contents($dir . '/app/A.php', "<?php\n// Modules\\Live\\Foo in a comment is fine\n\$a = \\Modules\\LivePk\\Services\\PkBattleService::class;\n\$b = 'Modules\\\\TaskStream\\\\X';\n\$c = DB::table('pk_battles');\n");

        $hits = $this->offences($dir, ['app'], self::FORBIDDEN);
        @unlink($dir . '/app/A.php');
        @rmdir($dir . '/app');
        @rmdir($dir);

        $this->assertCount(3, $hits, implode("\n", $hits));
    }
}
