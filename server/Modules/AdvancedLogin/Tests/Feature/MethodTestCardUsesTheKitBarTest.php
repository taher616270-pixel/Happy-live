<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Tests\Feature;

use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

/**
 * The "Test connection" card of a sign-in method ends with the kit's attached save bar carrying the test button, not a hand-made button row.
 */
final class MethodTestCardUsesTheKitBarTest extends TestCase
{
    public function test_the_test_button_is_the_kit_bar_and_posts_to_the_methods_test_route(): void
    {
        View::share('errors', new ViewErrorBag());

        $html = view('advanced_login::settings.method_test', ['guide' => ['test_fields' => ['variant' => 'x']], 'type' => 'google'])->render();

        $this->assertStringContainsString('pnl-savebar pnl-savebar--attached', $html);
        $this->assertStringContainsString('<span>Test connection</span>', $html);
        $this->assertStringContainsString('login-methods/google/test', $html);
        $this->assertStringContainsString('name="variant" value="x"', $html);
        $this->assertStringNotContainsString('class="pnl-actions"><button', $html);
        $this->assertSame(1, substr_count($html, 'type="submit"'), 'one button');
    }
}
