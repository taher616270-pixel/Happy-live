<?php

namespace Tests\Feature\Regression;

use Tests\Support\ReadsClassAliases;
use Tests\Support\ScansClassReferences;
use Tests\TestCase;

/**
 * A deletion that leaves a caller behind. PHP resolves class names at runtime and `use X;` of a missing class is
 * legal and silent, so the only way to catch it is to resolve every name the source mentions.
 *
 * What this walks: every `use X;`, `new X`, `X::`, `extends X`, `implements X`, `catch (X)` and `instanceof X` in
 * the base's own code (app/), resolved through PHP's own rules (current namespace, import aliases, leading backslash),
 * then looked up in:
 * 1. every class/interface/trait/enum declared anywhere in the base's tree (token scan, so a file whose class
 * name does not match its path still counts);
 * 2. composer's classmap, for vendor names only: it is only as fresh as the last dump-autoload, so it is not trusted
 * for App\;
 * 3. classes already declared in this process (PHP core, SPL, extensions);
 * 4. the AliasLoader (`\Admin::js()` is Encore\Admin\Facades\Admin).
 *
 * Nothing is autoloaded: class_exists() with autoload on this tree has side effects (a file that composer already
 * loaded as a `files` autoload would be declared twice).
 *
 * Only App\ names are reported. A missing vendor class means a package is not installed, which differs between
 * machines; a Modules\ name is a feature's, which the base reaches only behind a check that it is installed
 * (each feature guards its own code with its own copy of this test).
 *
 * The ledger is keyed by class name, not by call site: a second dangling call to a class already listed does not fail
 * this test, a dangling reference to a *new* name does.
 */
class OrphanClassReferenceTest extends TestCase
{
    use ReadsClassAliases;
    use ScansClassReferences;

    /** Where a dangling reference is a bug the base owns: its own code. */
    private const SCAN_DIRS = ['app'];

    /** Where the aliases are read that keep an old name alive. */
    private const ALIAS_DIRS = ['app'];

    /** Where a base class may legitimately be declared. */
    private const DECLARING_DIRS = ['app', 'database', 'routes', 'config', 'bootstrap', 'tests'];

    /**
     * Known dangling App\ names, sorted. This list may only shrink.
     * Removing the last reference to one of these is a fix: delete the entry
     * in the same commit and this test tells you if you missed one.
     */
    private const KNOWN_DANGLING = [
    ];

    /** A class of the base that exists, for the fixtures. */
    private const LIVE = 'App\Models\User';

    public function test_no_class_reference_in_app_points_at_a_missing_class(): void
    {
        $found = [];
        foreach ($this->danglingReferences() as $ref) {
            $found[$ref['class']] = true;
        }

        $found = array_keys($found);
        sort($found);

        $known = self::KNOWN_DANGLING;
        sort($known);

        $new = array_values(array_diff($found, $known));
        $this->assertSame(
            [],
            $new,
            "These names are referenced in app/ but no such class, interface,\n"
            . "trait or enum exists anywhere:\n\n"
            . $this->describe($new) . "\n"
            . "PHP resolves class names at runtime, so this compiles, ships and only dies\n"
            . "when the line runs. If the class was deleted on purpose, delete its callers\n"
            . 'in the same commit; that is the bug this guard was written for.'
        );

        $fixed = array_values(array_diff($known, $found));
        $this->assertSame(
            [],
            $fixed,
            "These names are on the KNOWN_DANGLING ledger but nothing references them any\n"
            . "more:\n\n  " . implode("\n  ", $fixed) . "\n\n"
            . 'Remove them from the list: the ledger is meant to shrink.'
        );
    }

    /**
     * classIsKnown() on a name that exists only as an alias: alive while the class it points at is, through any chain of aliases,
     * and a loop of aliases is simply unknown (it must not recurse for ever).
     */
    public function test_a_name_that_is_only_an_alias_is_known_while_its_target_is(): void
    {
        $live = self::LIVE;
        $this->assertTrue($this->classIsKnown($live), 'the fixture needs a class that exists');
        $this->assertFalse($this->classIsKnown('App\Fixture\Deleted'));

        $fixture = [
            'App\Fixture\ToLive' => $live,
            'App\Fixture\ToDeleted' => 'App\Fixture\Deleted',
            'App\Fixture\ChainA' => 'App\Fixture\ChainB',
            'App\Fixture\ChainB' => $live,
            'App\Fixture\BrokenChainA' => 'App\Fixture\BrokenChainB',
            'App\Fixture\BrokenChainB' => 'App\Fixture\Deleted',
            'App\Fixture\CycleA' => 'App\Fixture\CycleB',
            'App\Fixture\CycleB' => 'App\Fixture\CycleA',
            'App\Fixture\SelfLoop' => 'App\Fixture\SelfLoop',
            'App\Fixture\ToVendor' => 'Illuminate\Support\Collection',
            'App\Fixture\ToMissingVendor' => 'Vendor\Nowhere\Missing',
            'App\Fixture\MixedCase' => strtoupper($live),
        ];

        $saved = self::$aliasPairs;
        self::$aliasPairs = $this->aliasPairs();
        foreach ($fixture as $old => $new) {
            self::$aliasPairs[strtolower($old)] = ['old' => $old, 'new' => $new, 'file' => 'fixture'];
        }

        try {
            $this->assertTrue($this->classIsKnown('App\Fixture\ToLive'), 'an alias of a class that exists is known');
            $this->assertTrue($this->classIsKnown('app\fixture\tolive'), 'the lookup ignores case, like PHP');
            $this->assertFalse($this->classIsKnown('App\Fixture\ToDeleted'), 'an alias of a class that is gone is unknown');
            $this->assertTrue($this->classIsKnown('App\Fixture\ChainA'), 'A -> B -> a class that exists is known');
            $this->assertTrue($this->classIsKnown('App\Fixture\ChainB'));
            $this->assertFalse($this->classIsKnown('App\Fixture\BrokenChainA'), 'A -> B -> a class that is gone is unknown');
            $this->assertFalse($this->classIsKnown('App\Fixture\CycleA'), 'A -> B -> A is unknown');
            $this->assertFalse($this->classIsKnown('App\Fixture\CycleB'));
            $this->assertFalse($this->classIsKnown('App\Fixture\SelfLoop'));
            $this->assertTrue($this->classIsKnown('App\Fixture\ToVendor'), 'an alias of a vendor class that composer knows is known');
            $this->assertFalse($this->classIsKnown('App\Fixture\ToMissingVendor'));
            $this->assertTrue($this->classIsKnown('App\Fixture\MixedCase'), 'the target is looked up ignoring case');
        } finally {
            self::$aliasPairs = $saved;
        }
    }

    /**
     * The other direction: an alias is a promise that the old name still reaches a class. When the class is deleted
     * and the alias is not, the old name dies exactly like an unaliased one.
     */
    public function test_no_class_alias_in_app_points_at_a_class_that_is_gone(): void
    {
        $this->classIsKnown(self::LIVE);   // fills the tree scan

        $broken = $this->aliasesWithMissingTarget(
            // an old name that is also a declared class never reaches its alias (the real class wins): a stale map line, not a dead name
            array_filter(
                $this->aliasPairs(),
                static fn (array $p): bool => !isset(self::$declared[strtolower($p['old'])])
            ),
            fn (string $name): bool => !str_starts_with($name, 'App\\') || $this->classIsKnown($name)
        );

        $this->assertSame(
            [],
            $broken,
            "These aliases point at a class that no longer exists:\n\n  " . implode("\n  ", $broken)
        );
    }

    public function test_an_alias_to_a_live_class_is_not_an_orphan_and_an_alias_to_a_gone_class_is(): void
    {
        $this->classIsKnown(self::LIVE);   // fills the tree scan
        $live = self::LIVE;

        $source = "<?php\nnamespace App\Fixture;\n"
            . "class_alias(\{$live}::class, 'App\Fixture\Healthy');\n"
            . "class_alias(\App\Fixture\DeletedLongAgo::class, 'App\Fixture\Dangling');\n";

        $this->assertSame(
            ['App\Fixture\Dangling => App\Fixture\DeletedLongAgo'],
            $this->aliasesWithMissingTarget($this->aliasPairsIn($source), fn (string $n): bool => $this->classIsKnown($n))
        );
    }

    public function test_the_scanner_reports_a_real_reference_to_a_class_that_does_not_exist(): void
    {
        $this->classIsKnown(self::LIVE);   // fills the tree scan

        $file = tempnam(sys_get_temp_dir(), 'orphan');
        file_put_contents($file, "<?php\nnamespace App\Fixture;\n\nuse App\Fixture\Gone;\nuse App\Models\User;\n\nfinal class Caller\n{\n    public function run(): void\n    {\n        new \App\Fixture\AlsoGone();\n        Gone::make();\n        User::query();\n        \Modules\Somewhere\NotInstalled::make();\n    }\n}\n");

        try {
            $dangling = [];
            foreach ($this->referencesIn($file) as $ref) {
                if ($this->isDangling($ref['class'])) {
                    $dangling[$ref['class']] = true;
                }
            }
        } finally {
            @unlink($file);
        }

        $names = array_keys($dangling);
        sort($names);
        $this->assertSame(['App\Fixture\AlsoGone', 'App\Fixture\Gone'], $names, 'a class of the base that exists and a feature class are not reported');
    }

    /**
     * @return array<int, array{file: string, line: int, kind: string, class: string}>
     */
    private function danglingReferences(): array
    {
        $out = [];

        foreach ($this->references() as $ref) {
            if ($this->isDangling($ref['class'])) {
                $out[] = $ref;
            }
        }

        return $out;
    }

    private function isDangling(string $class): bool
    {
        return str_starts_with($class, 'App\\') && !$this->classIsKnown($class);
    }

    private function describe(array $names): string
    {
        $byName = [];
        foreach ($this->danglingReferences() as $ref) {
            $byName[$ref['class']][] = "{$ref['file']}:{$ref['line']} ({$ref['kind']})";
        }

        $lines = [];
        foreach ($names as $name) {
            $lines[] = '  ' . $name;
            foreach (array_slice($byName[$name] ?? [], 0, 5) as $site) {
                $lines[] = '      ' . $site;
            }
        }

        return implode("\n", $lines);
    }
}
