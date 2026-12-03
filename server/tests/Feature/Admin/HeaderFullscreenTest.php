<?php

namespace Tests\Feature\Admin;

use Tests\TestCase;

/**
 * The full-screen button of the header: drawn hidden, shown by the kit's script only where the browser supports the Fullscreen API (an iPhone's Safari does
 * not), with a translated tooltip for each state. Measured in a real browser; these are the guards that keep it that way.
 */
class HeaderFullscreenTest extends TestCase
{
    private function source(string $path): string
    {
        return (string) file_get_contents(base_path($path));
    }

    public function test_the_button_starts_hidden_and_carries_translated_titles(): void
    {
        $header = $this->source('resources/views/vendor/admin/partials/header.blade.php');

        $this->assertMatchesRegularExpression('~<li id="fullscreen-item" hidden>~', $header, 'hidden until the script knows the browser can do it');
        $this->assertStringContainsString("data-title-enter=\"{{ __('Full screen') }}\"", $header);
        $this->assertStringContainsString("data-title-exit=\"{{ __('Exit full screen') }}\"", $header);

        $ar = json_decode($this->source('resources/lang/ar.json'), true);
        foreach (['Full screen', 'Exit full screen'] as $key) {
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', (string) ($ar[$key] ?? ''), $key . ' has no Arabic entry');
        }
    }

    public function test_the_script_shows_it_only_where_the_api_exists_and_follows_the_state(): void
    {
        $js = $this->source('public/js/panel-kit.js');

        $this->assertStringContainsString('doc.fullscreenEnabled || doc.webkitFullscreenEnabled', $js);
        $this->assertStringContainsString('if (item) item.hidden = !can;', $js);
        $this->assertStringContainsString("doc.addEventListener('fullscreenchange', sync);", $js);
        $this->assertStringContainsString("btn.classList.toggle('is-fullscreen', on);", $js);
        $this->assertStringContainsString('#fullscreen-item[hidden] { display: none !important; }', $this->source('public/css/panel-shell.css'), 'the nav list item would otherwise override [hidden]');
    }
}
