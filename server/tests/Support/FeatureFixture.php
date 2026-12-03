<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * What a fixture module needs to owe the feature contract nothing (docs/FEATURE-CONTRACT.md): its name and description translated in
 * English and Arabic, and one real test. Call it after the fixture's feature.json is written.
 */
final class FeatureFixture
{
    public static function complete(string $moduleDir): void
    {
        $m = json_decode((string) file_get_contents($moduleDir . '/feature.json'), true);
        $slug = is_array($m) && is_string($m['slug'] ?? null) ? $m['slug'] : 'fixture';
        foreach (['en', 'ar'] as $lang) {
            @mkdir($moduleDir . '/Resources/lang/' . $lang, 0777, true);
            file_put_contents($moduleDir . '/Resources/lang/' . $lang . '/feature.php', "<?php\n\nreturn ['name' => '{$slug}', 'description' => '{$slug}'];\n");
        }
        @mkdir($moduleDir . '/Tests', 0777, true);
        file_put_contents($moduleDir . '/Tests/FixtureTest.php', "<?php\n\nclass FixtureTest\n{\n    public function test_it_works(): void\n    {\n    }\n}\n");
    }
}
