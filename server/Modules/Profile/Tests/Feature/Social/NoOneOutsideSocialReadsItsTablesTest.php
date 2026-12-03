<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The follow rows and the visitor rows belong to the follow part of the profile (its Social folder): nothing else in the app reads or writes the
 * `follows` and `profile_visitors` tables, or names that folder's classes. They ask the SocialGraph / ProfileVisits ports (empty answers when
 * the profile is not installed). The ratchet has two halves: the matcher catches every shape of the leak (a test builds each broken shape
 * and the matcher must flag it), and the real tree has none.
 */
final class NoOneOutsideSocialReadsItsTablesTest extends TestCase
{
    private const LEAK = '(?:table|from|join|leftJoin|rightJoin|into|insert|update)\(\s*[\'"](?:follows|profile_visitors)\b'
        . '|[\'"](?:follows|profile_visitors)\s+as\s'
        . '|\b(?:FROM|JOIN|UPDATE|INTO)\s+(?:follows|profile_visitors)\b'
        . '|\bFollow::'
        . '|\bProfileVisitor\b'
        . '|App\\\\Models\\\\Follow\b';

    /** the profile's own wiring (provider, routes, one-offs) names the Social folder; nothing else may */
    private const FOLDER = '|Modules\\\\Profile\\\\Social\\\\';

    /** @return list<string> the lines of $source that read or write the feature's tables or name its classes */
    private function leaks(string $source, bool $insideTheProfile = false): array
    {
        $out = [];
        foreach (preg_split('/\R/', $source) as $i => $line) {
            $code = trim($line);
            if ($code === '' || str_starts_with($code, '//') || str_starts_with($code, '*') || str_starts_with($code, '/*')) {
                continue;
            }
            if (preg_match('/' . self::LEAK . ($insideTheProfile ? '' : self::FOLDER) . '/i', $code)) {
                $out[] = ($i + 1) . ': ' . $code;
            }
        }

        return $out;
    }

    /** @return array<string,array{0:string}> */
    public static function brokenShapes(): array
    {
        return [
            'query builder table' => ["DB::table('follows')->where('user_id', 1)->get();"],
            'double quotes' => ['DB::table("profile_visitors")->count();'],
            'aliased join' => ["->join('follows as f1', 'a', '=', 'b')"],
            'raw select' => ['DB::select("SELECT 1 FROM follows f WHERE f.user_id = 1");'],
            'raw update' => ['DB::update("UPDATE follows SET status = 1");'],
            'the model' => ['$rows = Follow::query()->where(1)->get();'],
            'the other model' => ['$v = new ProfileVisitor();'],
            'the old model path' => ['use App\Models\Follow;'],
            'the feature namespace' => ['use Modules\Profile\Social\Entities\Follow;'],
        ];
    }

    #[DataProvider('brokenShapes')]
    public function test_the_matcher_flags_every_shape_of_the_leak(string $line): void
    {
        $this->assertNotSame([], $this->leaks($line), $line);
    }

    public function test_the_matcher_leaves_alone_what_is_not_a_leak(): void
    {
        foreach ([
            "'profile_visitors' => \$count,",                 // a key of the JSON the app reads
            "\$x = 'number_of_fans';",
            "// DB::table('follows') used to be here",
            "* Follow::query() was",
            "\$followsMade = 3;",
            "app(\\App\\Contracts\\SocialGraph::class)->followedIds(1);",
        ] as $line) {
            $this->assertSame([], $this->leaks($line), $line);
        }
    }

    public function test_the_base_and_the_other_features_never_read_the_tables_or_name_the_feature(): void
    {
        $found = [];
        $roots = [base_path('app'), base_path('config'), base_path('routes'), base_path('database/seeders'), base_path('resources/views')];
        foreach (glob(base_path('Modules/*'), GLOB_ONLYDIR) as $module) {
            // a feature that is not installed on this server is not judged here (its owner's wave fixes its own lines)
            $installed = \Nwidart\Modules\Facades\Module::has(basename($module)) && \Nwidart\Modules\Facades\Module::isEnabled(basename($module));
            if ($installed) {
                $roots[] = $module;
            }
        }
        foreach ($roots as $root) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if (! $file->isFile() || ! in_array($file->getExtension(), ['php'], true)) {
                    continue;
                }
                $path = str_replace('\\', '/', $file->getPathname());
                if (str_contains($path, '/Modules/Profile/Social/') || str_contains($path, '/Tests/') || str_contains($path, '/Database/Migrations/') || str_contains($path, '/Database/Replays/')) {
                    continue;
                }
                foreach ($this->leaks((string) file_get_contents($path), str_contains($path, '/Modules/Profile/')) as $hit) {
                    $found[] = substr($path, strlen(str_replace('\\', '/', base_path())) + 1) . ':' . $hit;
                }
            }
        }

        $this->assertSame([], $found, "these lines read the follow tables or name the social feature; ask the SocialGraph / ProfileVisits port instead:\n" . implode("\n", $found));
    }
}
