<?php

namespace Modules\DailyPrize\Tests\Feature\Localization;

use App\Features\FeatureRegistry;
use Tests\TestCase;

/**
 * The manifest of a feature asks for its name and description as `<slug>::feature.*` (the contract), and the code of the feature asks for
 * its own words as `<alias>::...`. Both words must reach the same files: a namespace nobody registered shows the raw key to the owner in the
 * panel and the market ("daily_prize::feature.name").
 */
class ManifestTextsResolveInBothFeaturesTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function features(): array
    {
        return ['daily prize' => ['DailyPrize', 'dailyprize'], 'daily tasks' => ['Tasks', 'tasks']];
    }

    /** @dataProvider features */
    public function test_the_manifest_name_and_description_are_translated_in_both_languages(string $dir, string $alias): void
    {
        $manifest = json_decode((string) file_get_contents(base_path("Modules/{$dir}/feature.json")), true);

        foreach (['en', 'ar'] as $lang) {
            foreach (['name', 'description'] as $field) {
                $key = $manifest[$field]['key'];
                $text = trans($key, [], $lang);
                $this->assertNotSame($key, $text, "{$lang}: {$key} shows raw");
                $this->assertSame(trans(str_replace($manifest['slug'] . '::', $alias . '::', $key), [], $lang), $text, "{$lang}: the slug and the alias read different files");
            }
        }
        $this->assertNotSame($manifest['slug'], FeatureRegistry::displayName($manifest, $manifest['slug']), 'the panel shows the slug instead of the name');
    }
}
