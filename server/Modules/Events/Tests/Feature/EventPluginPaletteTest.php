<?php

declare(strict_types=1);

namespace Modules\Events\Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Tests\Support\FixedColours;

/**
 * An event plugin types its colours in ONE file, Resources/public/events/<plugin>/tokens.css (owner 2026-11-13, confirmed 11-15: each event has its own look and never
 * reads the app or panel theme). The colour ratchet (PanelHasNoFixedColorsTest) does not count that file, because it is the palette; this test keeps that exemption
 * honest: the file holds custom properties and nothing else, so a colour cannot hide in a rule there, and a colour typed anywhere else in the plugin is still counted.
 */
#[Group('monorepo')]
final class EventPluginPaletteTest extends TestCase
{
    /** @return array<string, array{0:string}> every palette file of every event module (a new plugin is covered without a list) */
    public static function plugins(): array
    {
        $out = [];
        foreach (glob(dirname(__DIR__, 3) . '/Event*/Resources/public/events/*/tokens.css') ?: [] as $file) {
            $dir = dirname(str_replace('\\', '/', $file));
            $out[basename($dir)] = ['Modules/' . basename(dirname($dir, 4)) . '/Resources/public/events/' . basename($dir)];
        }
        ksort($out);

        return $out;
    }

    private static function root(): string
    {
        return dirname(__DIR__, 4);
    }

    #[DataProvider('plugins')]
    public function test_the_palette_file_is_one_block_of_custom_properties_and_nothing_else(string $dir): void
    {
        $css = (string) file_get_contents(self::root() . "/{$dir}/tokens.css");
        $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);

        $this->assertSame(1, preg_match('/^\s*(\.[a-z]{1,3})\s*\{([^{}]*)\}\s*$/', $css, $m), "{$dir}/tokens.css is not one rule of one root class");
        $declarations = array_values(array_filter(array_map('trim', explode(';', $m[2])), fn (string $d) => $d !== ''));
        $this->assertNotSame([], $declarations);
        foreach ($declarations as $declaration) {
            $this->assertMatchesRegularExpression('/^--[a-z0-9-]+\s*:/', $declaration, "{$dir}/tokens.css: only custom properties are allowed in the palette file");
        }
    }

    #[DataProvider('plugins')]
    public function test_every_other_file_of_the_plugin_types_no_colour(string $dir): void
    {
        $found = FixedColours::scan(self::root(), $dir, ['blade.php', 'css', 'js', 'html'], true);

        $this->assertSame([], $found, 'a colour typed outside tokens.css: use the plugin token (var(--xx-...))');
    }

    public function test_the_palette_exemption_is_for_event_modules_only(): void
    {
        $this->assertGreaterThanOrEqual(3, count(self::plugins()), 'the glob finds the three plugins');

        $root = sys_get_temp_dir() . '/palette-other-' . uniqid();
        $dir = $root . '/Modules/Chat/Resources/public/events/x';
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/tokens.css', ".x { color: #ff0000; }
");

        try {
            $files = array_keys(FixedColours::scan($root, 'Modules', ['css'], true));
        } finally {
            @unlink($dir . '/tokens.css');
            foreach ([$dir, dirname($dir), dirname($dir, 2), dirname($dir, 3), dirname($dir, 4), $root . '/Modules', $root] as $d) {
                @rmdir($d);
            }
        }

        $this->assertSame(['Modules/Chat/Resources/public/events/x/tokens.css'], $files, 'a tokens.css with a colour rule in a module that is not an event module is counted');
    }

    public function test_the_ratchet_exempts_the_palette_file_and_only_it(): void
    {
        $root = sys_get_temp_dir() . '/palette-' . uniqid();
        $plugin = $root . '/Modules/EventDemo/Resources/public/events/demo';
        $other = $root . '/Modules/EventDemo/Resources/public/other';
        mkdir($plugin, 0777, true);
        mkdir($other, 0777, true);
        file_put_contents($plugin . '/tokens.css', ".dm { --dm-bg: #050505; }\n");
        file_put_contents($plugin . '/look.css', ".dm .a { color: #FFC83D; }\n");
        file_put_contents($other . '/tokens.css', ".x { --x: #050505; }\n");
        file_put_contents($plugin . '/tokens.css.bak.css', ".dm { --dm-bg: #050505; }\n");

        try {
            $files = array_keys(FixedColours::scan($root, 'Modules', ['css'], true));
        } finally {
            foreach ([$plugin . '/tokens.css', $plugin . '/look.css', $other . '/tokens.css', $plugin . '/tokens.css.bak.css'] as $f) {
                @unlink($f);
            }
            @rmdir($plugin);
            @rmdir(dirname($plugin));
            @rmdir($other);
            @rmdir(dirname($other));
            @rmdir($root . '/Modules/EventDemo/Resources');
            @rmdir($root . '/Modules/EventDemo');
            @rmdir($root . '/Modules');
            @rmdir($root);
        }

        sort($files);
        $this->assertSame([
            'Modules/EventDemo/Resources/public/events/demo/look.css',
            'Modules/EventDemo/Resources/public/events/demo/tokens.css.bak.css',
            'Modules/EventDemo/Resources/public/other/tokens.css',
        ], $files, 'the plugin palette is not counted; its look.css, a same-named file elsewhere and a copy next to it are');
    }
}
