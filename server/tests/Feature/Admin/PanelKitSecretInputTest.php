<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * The secret box printed its label as "Label:" (the colon jumps to the wrong end in Arabic) and, when nothing was saved, the raw setting key as the
 * placeholder. Now the label is bare and the placeholder is a translated "enter the value".
 */
class PanelKitSecretInputTest extends TestCase
{
    private function render(string $locale): string
    {
        app()->setLocale($locale);

        return Blade::render('<x-panel.secret-input name="opay_secret_key" label="Server secret" />');
    }

    /** @return array<string, array{string, string}> */
    public static function locales(): array
    {
        return ['ar' => ['ar', 'أدخل القيمة'], 'en' => ['en', 'Enter the value']];
    }

    /** @dataProvider locales */
    public function test_the_label_has_no_colon_and_the_placeholder_is_translated_not_the_key(string $locale, string $expected): void
    {
        $html = $this->render($locale);

        $this->assertStringContainsString('placeholder="' . $expected . '"', $html);
        $this->assertStringNotContainsString('placeholder="opay_secret_key"', $html);
        $this->assertMatchesRegularExpression('/>Server secret<\/label>/', $html);
        $this->assertStringNotContainsString('Server secret:', $html);
    }
}
