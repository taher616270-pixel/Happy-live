<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Setting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * app-check carries the body theme as {type, gradient_one, gradient_two, gradient_three, image}. It used to carry a single `color` too (setting
 * background_body_theme_color): the app wrote it to its cache on every check and nothing ever read it, in any build, so it is no longer sent. Every key of
 * the answer is a name: the type used to ride a second time as an element written without a key, which JSON answers as the key "0".
 */
final class AppCheckBodyThemeTest extends TestCase
{
    use DatabaseTransactions;
    use \Tests\Concerns\IsolatesAppSettingsFile;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->backupAppSettingsFiles(json_encode(['android_current_version' => 40, 'android_min_version' => 1]));
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    /** @param array<string, string> $rows */
    private function store(array $rows): void
    {
        foreach ($rows as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }
        Cache::forget('all_settings');
    }

    private function check(): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('api/config/app-check', ['OS' => 'Android', 'version' => 50, 'version_name' => '1.0.50'])->assertOk();
    }

    public function test_the_body_theme_is_its_type_gradients_and_image_and_a_stored_single_colour_is_not_sent(): void
    {
        // the legacy row is still in the table (a panel that once set it, an older database): the shape that used to put `color` in the answer
        $this->store([
            'background_body_theme' => 'gradient',
            'background_body_theme_color' => '#ABCDEF',
            'background_body_theme_color_one' => '#111111',
            'background_body_theme_color_two' => '#222222',
            'background_body_theme_color_three' => '#333333',
            'background_body_theme_image' => 'body/bg.png',
        ]);

        $res = $this->check();
        $theme = $res->json('background_body_theme');

        $this->assertSame(['gradient_one', 'gradient_three', 'gradient_two', 'image', 'type'], collect($theme)->keys()->sort()->values()->all());
        $this->assertSame('gradient', $theme['type']);
        $this->assertSame('#111111', $theme['gradient_one']);
        $this->assertSame('#222222', $theme['gradient_two']);
        $this->assertSame('#333333', $theme['gradient_three']);
        $this->assertSame('body/bg.png', $theme['image']);
        $this->assertStringNotContainsStringIgnoringCase('#ABCDEF', (string) $res->getContent(), 'the stored single colour is nowhere in the answer');

        // nor is the row read for the answer any more, while the ones the answer does carry are
        $read = app(\App\Http\Controllers\VersionController::class)->getSettingsArray();
        $this->assertArrayHasKey('background_body_theme_color_one', $read);
        $this->assertArrayNotHasKey('background_body_theme_color', $read);
    }

    public function test_with_nothing_stored_the_body_theme_still_answers_its_defaults(): void
    {
        $theme = $this->check()->json('background_body_theme');

        $this->assertSame(['gradient_one', 'gradient_three', 'gradient_two', 'image', 'type'], collect($theme)->keys()->sort()->values()->all());
        $this->assertSame('color', $theme['type']);
        // the stops answer empty: a white written into the controller was a colour of the server (AppCheckBodyThemeHasNoFixedColourTest)
        $this->assertSame('', $theme['gradient_one']);
        $this->assertSame('', $theme['image']);
    }

    public function test_every_key_of_the_answer_is_a_name(): void
    {
        $this->store(['background_body_theme' => 'gradient']);

        $answer = $this->check()->json();

        // an array element written without a key rides the JSON object as "0" (decoded: the integer key 0): the body theme's type was sent a second time that way
        $this->assertSame([], array_values(array_filter(array_keys($answer), fn ($key) => ! is_string($key))), 'a key of the answer that is not a name');
        $this->assertSame('gradient', $answer['background_body_theme']['type']);
    }
}
