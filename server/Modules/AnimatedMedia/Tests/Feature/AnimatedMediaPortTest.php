<?php

namespace Modules\AnimatedMedia\Tests\Feature;

use App\Contracts\AnimatedMediaPort;
use App\Services\Media\MediaFormats;
use App\Support\NullPorts\NullAnimatedMedia;
use Illuminate\Http\UploadedFile;
use Modules\AnimatedMedia\Providers\AnimatedMediaServiceProvider;
use Modules\AnimatedMedia\Support\AnimatedMedia;
use Tests\TestCase;

/**
 * The one port the features use: the official kinds, what a file is (by its bytes), the select options and the preview of an upload field.
 * Every kind has a small real file in Tests/fixtures (the bytes of that kind, not a playable animation).
 */
class AnimatedMediaPortTest extends TestCase
{
    /** kind => fixture file */
    private const FIXTURES = [
        'svga' => 'sample.svga',
        'vap' => 'sample.vap-in-avc1.mp4',
        'alpha' => 'sample.alpha.mp4',
        'mp4' => 'sample.mp4',
        'pag' => 'sample.pag',
        'lottie' => 'sample.lottie.json',
        'image' => 'sample.png',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        // the suite flushes the registries between tests: register the feature's formats again, the way its provider does at boot
        MediaFormats::flush();
        (new AnimatedMediaServiceProvider($this->app))->boot();
    }

    private function fixture(string $file): string
    {
        return module_path('AnimatedMedia', 'Tests/fixtures/' . $file);
    }

    public function test_the_official_kinds(): void
    {
        $this->assertSame(['svga', 'vap', 'alpha', 'mp4', 'pag', 'lottie', 'image'], AnimatedMedia::types());
        $this->assertSame(array_keys(self::FIXTURES), AnimatedMedia::types(), 'a fixture for each kind');
    }

    public function test_every_kind_is_told_by_its_bytes_not_its_name(): void
    {
        foreach (self::FIXTURES as $kind => $file) {
            $this->assertFileExists($this->fixture($file));
            $this->assertSame($kind, AnimatedMedia::detect($this->fixture($file)), "{$kind} by path");
            $this->assertSame($kind, AnimatedMedia::detect(new UploadedFile($this->fixture($file), 'lying.' . ($kind === 'image' ? 'svga' : 'png'), null, null, true)), "{$kind} by an upload with a lying name");
        }
    }

    public function test_a_vap_is_told_with_its_config_box_in_either_place(): void
    {
        foreach (['sample.vap-in-avc1.mp4' => 'inside the track (the Tencent layout)', 'sample.vap-toplevel.mp4' => 'top level, before moov', 'sample.vap-toplevel-at-end.mp4' => 'top level, at the end'] as $file => $where) {
            $this->assertSame('vap', AnimatedMedia::detect($this->fixture($file)), $where);
        }
    }

    public function test_a_json_that_is_no_lottie_is_not_a_kind(): void
    {
        $this->assertNull(AnimatedMedia::detect($this->fixture('sample.vapc.json')));
    }

    public function test_bytes_that_are_no_media_are_not_a_kind(): void
    {
        $this->assertNull(AnimatedMedia::detect($this->fixture('not-media.txt')));
    }

    public function test_form_options_all_kinds_and_the_image_value_of_the_column(): void
    {
        $this->assertSame(['svga', 'vap', 'alpha', 'mp4', 'pag', 'lottie', 'png'], array_keys(AnimatedMedia::formOptions()));
        $this->assertSame(['svga', 'vap', 'alpha', 'mp4', 'pag', 'lottie', 'image'], array_keys(AnimatedMedia::formOptions(null, 'image')));
        $this->assertSame(['svga', 'vap', 'alpha', 'mp4'], array_keys(AnimatedMedia::formOptions(['vap', 'mp4', 'alpha', 'svga'])), 'the order is the official one');
        $this->assertSame(['svga', 'mp4', 'webp', 'png'], array_keys(AnimatedMedia::formOptions(['png', 'webp', 'mp4', 'svga', 'image'])));
        foreach (AnimatedMedia::formOptions() as $label) {
            $this->assertNotSame('', $label);
        }
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function previewKinds(): array
    {
        return [
            'svga is played with the svga player' => ['svga', 'class="svga-player am-preview__svga"'],
            'vap is a video' => ['vap', '<video '],
            'alpha is a video' => ['alpha', '<video '],
            'mp4 is a video' => ['mp4', '<video '],
            'a stored png is a picture' => ['png', '<img '],
            'image is a picture' => ['image', '<img '],
            'pag has no web player and says so' => ['pag', 'am-preview__na'],
            'lottie has no web player yet and says so' => ['lottie', 'am-preview__na'],
        ];
    }

    /** @dataProvider previewKinds */
    public function test_the_preview_draws_each_kind(string $kind, string $expected): void
    {
        $html = AnimatedMedia::preview('file', 'https://x.test/files/a.' . $kind, $kind);

        $this->assertStringContainsString('data-am-preview="file"', $html);
        $this->assertStringContainsString($expected, $html);
        if (in_array($kind, ['pag', 'lottie'], true)) {
            $this->assertStringContainsString('Preview not available for this format', $html);
            $this->assertStringNotContainsString('<video', $html);
        }
        $this->assertStringContainsString('Detected format', $html, 'the detected format line');
    }

    public function test_the_preview_of_an_empty_field_has_no_player_and_an_unsafe_url_is_not_drawn(): void
    {
        $empty = AnimatedMedia::preview('file');
        $this->assertStringContainsString('data-am-preview="file"', $empty);
        $this->assertStringNotContainsString('<img', $empty);
        $this->assertStringNotContainsString('<video', $empty);

        $unsafe = AnimatedMedia::preview('file', 'javascript:alert(1)', 'png');
        $this->assertStringNotContainsString('javascript:', $unsafe);
        $this->assertStringNotContainsString('<img', $unsafe);
        $this->assertStringNotContainsString('"><script', AnimatedMedia::preview('f"><script>', 'https://x.test/a.png', 'png'), 'the field name is escaped');
    }

    public function test_the_feature_binds_the_base_port_over_the_null_one(): void
    {
        $port = $this->app->make(AnimatedMediaPort::class);
        $this->assertNotInstanceOf(NullAnimatedMedia::class, $port);
        $this->assertSame(AnimatedMedia::types(), $port->types());
        $this->assertSame('vap', $port->detect($this->fixture('sample.vap-in-avc1.mp4')));
        $this->assertSame('unknown', $port->detect($this->fixture('not-media.txt')));
    }

    public function test_without_the_feature_the_base_offers_still_pictures_only(): void
    {
        $null = new NullAnimatedMedia();

        $this->assertSame(['image'], $null->types());
        $this->assertSame('image', $null->detect($this->fixture('sample.png')));
        foreach (['sample.svga', 'sample.vap-in-avc1.mp4', 'sample.pag', 'not-media.txt'] as $file) {
            $this->assertNotSame('svga', $null->detect($this->fixture($file)));
        }
        $this->assertSame('unknown', $null->detect($this->fixture('sample.svga')), 'an animation is no picture when the feature is off');
        $this->assertSame(['png'], array_keys($null->formOptions()), 'a select hides the animation kinds');
        $this->assertSame([], $null->formOptions(['svga']));
        $this->assertStringContainsString('<img ', $null->preview('file', 'https://x.test/a.png', 'png'));
        $this->assertSame('', $null->preview('file'));
    }
}
