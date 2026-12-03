<?php

namespace Modules\Mall\Tests\Feature\Admin;

use Tests\TestCase;

/**
 * The store draws its animated product pictures in the panel with the shared player of AnimatedMedia, not with a copy of its own: it carries
 * no script of its own for it, no copy of the SVGA library, and says it needs animated_media. What its pages put on the screen
 * (`.svga-player`, `[data-preview-svga]`, the `svga` kind of panelAnimPlayer) is what the shared player handles.
 */
class StorePanelUsesTheSharedSvgaPlayerTest extends TestCase
{
    private function manifest(): array
    {
        return json_decode((string) file_get_contents(base_path('Modules/Mall/feature.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_the_store_carries_no_player_script_and_no_svga_library_of_its_own(): void
    {
        $assets = $this->manifest()['slots']['panel_assets'] ?? [];

        $this->assertSame([], (array) ($assets['js'] ?? []), 'the store loads no script of its own in the panel');
        $this->assertFileDoesNotExist(base_path('Modules/Mall/Resources/public/js/mall-animated-media.js'));
        $this->assertDirectoryDoesNotExist(base_path('Modules/Mall/Resources/public/vendor'));
        $this->assertContains('animated_media@^1', $this->manifest()['requires']);
    }

    public function test_the_shared_player_handles_what_the_store_pages_draw(): void
    {
        $player = (string) file_get_contents(base_path('Modules/AnimatedMedia/Resources/public/js/animated-media.js'));

        foreach (['.svga-player', '[data-preview-svga]', "panelAnimPlayer('svga'", 'w.ensureSvga'] as $hook) {
            $this->assertStringContainsString($hook, $player, "the shared player no longer handles {$hook}");
        }
        $this->assertFileExists(base_path('Modules/AnimatedMedia/Resources/public/vendor/svgaplayerweb/svga.min.js'));
        $this->assertFileExists(base_path('Modules/Mall/Resources/public/css/mall-animated-media.css'));
    }
}
