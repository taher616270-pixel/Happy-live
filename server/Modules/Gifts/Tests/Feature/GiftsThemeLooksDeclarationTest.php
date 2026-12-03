<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature;

use Modules\Themes\Services\DeclaredLooks;
use Tests\TestCase;

/**
 * The gift sheet and the gift button are pages a theme can look at in more than one way: what the gifts feature declares in
 * `slots.theme_looks` is what the admin picks from and what the app is told, so the ids are the ones the app registers.
 */
final class GiftsThemeLooksDeclarationTest extends TestCase
{
    /** @return array<string,mixed> */
    private function manifest(): array
    {
        $manifest = json_decode((string) file_get_contents(module_path('Gifts', 'feature.json')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($manifest);

        return $manifest;
    }

    public function test_the_manifest_passes_the_looks_rule(): void
    {
        $manifest = $this->manifest();
        $this->assertSame([], DeclaredLooks::problems($manifest['slots']['theme_looks'], $manifest));
    }

    public function test_the_two_points_and_their_looks_are_the_ones_the_app_registers(): void
    {
        $points = [];
        foreach ($this->manifest()['slots']['theme_looks'] as $item) {
            $points[$item['point']] = [
                'looks' => array_column($item['looks'], 'id'),
                'default' => array_values(array_column(array_filter($item['looks'], static fn ($l) => ($l['default'] ?? false) === true), 'id')),
            ];
        }
        $this->assertSame([
            'gifts.sheet' => ['looks' => ['classic', 'modern', 'mico', 'nuo', 'zujaji', 'snapy'], 'default' => ['classic']],
            'gifts.button' => ['looks' => ['classic', 'picture_icons'], 'default' => ['classic']],
        ], $points);
    }

    public function test_every_name_the_admin_sees_is_translated_in_english_and_arabic(): void
    {
        $keys = [];
        foreach ($this->manifest()['slots']['theme_looks'] as $item) {
            $keys[] = $item['label'];
            foreach ($item['looks'] as $look) {
                $keys[] = $look['label'];
            }
        }
        $this->assertCount(10, $keys);
        foreach (['en', 'ar'] as $locale) {
            $table = require module_path('Gifts', "Resources/lang/{$locale}/looks.php");
            foreach ($keys as $key) {
                $this->assertStringStartsWith('gifts::looks.', $key);
                $name = substr($key, strlen('gifts::looks.'));
                $this->assertArrayHasKey($name, $table, "{$locale}: {$key}");
                $this->assertNotSame('', trim((string) $table[$name]), "{$locale}: {$key}");
            }
        }
    }
}
