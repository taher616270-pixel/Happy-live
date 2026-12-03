<?php

namespace Modules\Events\Tests\Feature;

/**
 * Each event is a plugin with its own look (owner, 2026-11-13, confirmed 2026-11-15): its colours, its pictures and its rules live in the plugin
 * (Resources/public/events/<name>/tokens.css, look.css and the SVG), and the page never reads the app's theme. So the page is the same, byte for byte,
 * whether the app asks for `theme=dark` or `theme=light` or sends none, and no colour is typed outside the plugin's tokens.
 */
class EventPagesOwnLookTest extends EventsQaTestCase
{
    /** page => [module, folder under public/events, root class of the plugin] */
    private const PAGES = [
        '/charge-king-view' => ['EventChargeKing', 'charge_king', 'ck'],
        '/weekly-star-view' => ['EventWeeklyStar', 'weekly_star', 'ws'],
        '/weekly-cp-view' => ['EventWeeklyCp', 'weekly_cp', 'cp'],
    ];

    /** @return array<string, array{0:string}> */
    public static function pages(): array
    {
        return array_map(fn (string $page) => [$page], array_combine(array_keys(self::PAGES), array_keys(self::PAGES)));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pages')]
    public function test_the_page_is_the_same_in_dark_light_and_with_no_theme(string $page): void
    {
        $dark = $this->get($page . '?lang=en&theme=dark')->assertOk()->getContent();
        $light = $this->get($page . '?lang=en&theme=light')->assertOk()->getContent();
        $none = $this->get($page . '?lang=en')->assertOk()->getContent();

        $this->assertSame($light, $dark, 'the app theme changed the page');
        $this->assertSame($light, $none);
        $this->assertStringNotContainsString('dark-mode', $dark);
        $this->assertStringNotContainsString('light-mode', $dark);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pages')]
    public function test_the_page_links_only_its_own_plugin_files_and_includes_no_shared_look(string $page): void
    {
        [$module, $folder, $class] = self::PAGES[$page];
        $html = $this->get($page . '?lang=en')->assertOk()->getContent();

        $this->assertStringContainsString("events/{$folder}/tokens.css", $html);
        $this->assertStringContainsString("events/{$folder}/look.css", $html);
        $this->assertStringContainsString('class="' . $class . '"', $html, 'the root class the plugin tokens hang on');
        $this->assertStringNotContainsString('--app-bg:', $html, 'the panel and app token values are not inlined into the page');
        $this->assertStringNotContainsString('--ev-place-1:', $html, 'the shared look of the events is gone');
    }

    public function test_the_shared_look_is_gone_from_the_events_base(): void
    {
        $this->assertFileDoesNotExist(base_path('Modules/Events/Resources/views/webview/look.blade.php'));
        $this->assertFileDoesNotExist(base_path('Modules/Events/Support/WebviewLook.php'));
        foreach (['EventChargeKing', 'EventWeeklyStar', 'EventWeeklyCp'] as $module) {
            foreach ($this->sources($module) as $path => $text) {
                $this->assertStringNotContainsString('events::webview.look', $text, $path);
                $this->assertStringNotContainsString('WebviewLook', $text, $path);
                $this->assertStringNotContainsString('theme-token-values', $text, $path);
            }
        }
    }

    public function test_no_colour_is_typed_outside_the_plugin_tokens(): void
    {
        foreach (self::PAGES as [$module, $folder]) {
            $dir = base_path("Modules/{$module}/Resources/public/events/{$folder}");
            $this->assertFileExists($dir . '/tokens.css');
            $this->assertFileExists($dir . '/look.css');
            $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b|rgba?\(|hsla?\(/', (string) file_get_contents($dir . '/look.css'), "{$folder}/look.css types a colour");
        }
        foreach (['EventChargeKing', 'EventWeeklyStar', 'EventWeeklyCp'] as $module) {
            foreach ($this->sources($module) as $path => $text) {
                if (str_contains($path, '/views/webview/')) {
                    $this->assertDoesNotMatchRegularExpression('/:\s*#[0-9a-fA-F]{3,8}\b|rgba?\(|hsla?\(/', $text, "{$path} types a colour");
                }
            }
        }
    }

    public function test_every_picture_a_page_draws_exists_in_its_plugin(): void
    {
        foreach (array_unique(array_map(fn (array $p) => $p[0] . '|' . $p[1], self::PAGES)) as $key) {
            [$module, $folder] = explode('|', $key);
            $dir = base_path("Modules/{$module}/Resources/public/events/{$folder}");
            $text = '';
            foreach ($this->sources($module) as $path => $source) {
                if (str_contains($path, '/views/webview/')) {
                    $text .= $source;
                }
            }
            $text .= (string) file_get_contents($dir . '/look.css');

            preg_match_all("~asset\\('events/{$folder}/([a-z0-9._-]+)'\\)|\\\$(?:img|assets?)\\('([a-z0-9@._/-]+\\.(?:svg|css|png|svga|js))'\\)~", $text, $m);
            // the pages also name their css through `EventAssets::url('<Module>', 'events/<folder>/<file>')`
            preg_match_all("~EventAssets::url\('\w+', 'events/{$folder}/([a-z0-9._-]+)'\)~", $text, $u);
            $files = array_filter(array_merge($m[1], $m[2], $u[1]));
            $this->assertNotEmpty($files, "{$folder}: the page names its plugin files");
            foreach (array_unique($files) as $file) {
                $this->assertFileExists("{$dir}/{$file}", "{$folder}: the page uses {$file}");
            }
        }
    }

    public function test_the_old_cp_reward_pictures_of_unknown_origin_are_not_used_any_more(): void
    {
        foreach ($this->sources('EventWeeklyCp') as $path => $text) {
            $this->assertStringNotContainsString('cp_rewards/', $text, $path);
        }
    }

    /** @return array<string, string> path => text of the php, blade and css files of a module that draw or serve a page */
    private function sources(string $module): array
    {
        $out = [];
        $root = base_path("Modules/{$module}");
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (preg_match('~/(Tests|Database|market)/~', $path) || ! preg_match('/\.(php|css)$/', $path)) {
                continue;
            }
            if (preg_match('~/(Http/Controllers|views/webview)/~', $path)) {
                $out[$path] = (string) file_get_contents($path);
            }
        }

        return $out;
    }
}
