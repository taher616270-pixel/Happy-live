<?php

namespace Modules\Live\Tests\Feature;

use App\Features\FeatureValidator;
use App\Features\ManifestSlots;
use Modules\Themes\Services\DeclaredLooks;
use Tests\TestCase;

/**
 * Themes are sets of looks (slots.theme_looks): Live declares the pages of the broadcast that can be drawn more than one way, each with
 * a default, and every name the admin sees is a translation key with a real Arabic and English line (a missing key would show the key itself).
 */
class LiveDeclaresItsLooksTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The slot rule belongs to Themes and the lines to Live: both are read here whatever the module switches say.
        ManifestSlots::register('themes', 'theme_looks', 'list', fn (array $items, array $m): array => DeclaredLooks::problems($items, $m));
        app('translator')->addNamespace('live', module_path('Live', 'Resources/lang'));
    }

    private function manifest(): array
    {
        return json_decode(file_get_contents(base_path('Modules/Live/feature.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_the_points_and_their_looks_are_declared(): void
    {
        $byPoint = [];
        foreach ($this->manifest()['slots']['theme_looks'] as $item) {
            $byPoint[$item['point']] = array_column($item['looks'], 'id');
        }

        $this->assertSame([
            'live.controls' => ['classic', 'side_tools', 'picture_icons'],
            'live.profile_card' => ['classic', 'picture_icons'],
            'live.list' => ['classic', 'list', 'grid'],
        ], $byPoint);
    }

    public function test_each_point_has_exactly_one_default_and_it_is_classic(): void
    {
        foreach ($this->manifest()['slots']['theme_looks'] as $item) {
            $defaults = array_column(array_filter($item['looks'], static fn (array $l): bool => ($l['default'] ?? false) === true), 'id');
            $this->assertSame(['classic'], array_values($defaults), $item['point']);
        }
    }

    public function test_the_feature_validator_accepts_the_declaration(): void
    {
        $codes = array_column(array_filter((new FeatureValidator())->validate($this->manifest()), static fn (array $v): bool => str_starts_with($v['code'], 'theme_look') || $v['code'] === 'unknown_slot'), 'code');

        $this->assertSame([], array_values($codes));
    }

    public function test_every_name_is_a_translation_key_with_arabic_and_english_lines(): void
    {
        $keys = [];
        foreach ($this->manifest()['slots']['theme_looks'] as $item) {
            $keys[] = $item['label'];
            foreach ($item['looks'] as $look) {
                $keys[] = $look['label'];
            }
        }
        foreach ($keys as $key) {
            $this->assertStringStartsWith('live::looks.', $key);
            foreach (['ar', 'en'] as $locale) {
                $line = trans($key, [], $locale);
                $this->assertNotSame($key, $line, "{$key} has no {$locale} line");
                $this->assertNotSame('', trim($line));
            }
        }
        $this->assertDoesNotMatchRegularExpression('/[a-z]/i', trans('live::looks.controls_side_tools', [], 'ar'), 'the Arabic name is Arabic, not English');
    }
}
