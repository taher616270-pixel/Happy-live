<?php

namespace Modules\Themes\Tests\Feature;

use App\Models\AppFeature;
use App\Support\FeatureSwitch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Themes\Entities\Theme;
use Modules\Themes\Entities\ThemeImage;
use Modules\Themes\Services\HeaderFile;
use Modules\Themes\Services\ThemeBook;
use Tests\TestCase;

/**
 * The header picture of a theme (light and dark) is stored WITH the theme: the answer the app gets carries it under `images`, it is replaced and removed one look at a time, and it goes (the file too)
 * when the theme is deleted. Never an icon of the whole app.
 */
final class ThemeImagesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        AppFeature::updateOrCreate(['slug' => 'themes'], ['name' => 'themes', 'status' => 1]);
        Cache::forget('app_feature_status_themes');
        FeatureSwitch::flush();
        Cache::flush();
        Storage::fake('public');
    }

    private function theme(): Theme
    {
        $theme = ThemeBook::save(null, 'with a picture', ['themes.mode' => 'light']);
        ThemeBook::activate($theme->id);

        return $theme;
    }

    public function test_the_answer_carries_no_pictures_until_one_is_uploaded_and_then_a_link_per_look(): void
    {
        $theme = $this->theme();
        $this->assertEquals((object) [], ThemeBook::answer()['images'], 'no picture: an empty object');

        ThemeBook::setImage($theme->id, 'header_image', 'light', UploadedFile::fake()->image('a.png', 600, 300));
        $images = (array) ThemeBook::answer()['images'];
        $this->assertSame(['header_image'], array_keys($images));
        $this->assertSame(['light'], array_keys($images['header_image']), 'only the look that has one');
        Storage::disk('public')->assertExists(ThemeImage::query()->where('mode', 'light')->value('path'));
        $this->assertStringContainsString("themes/{$theme->id}/", $images['header_image']['light']);

        ThemeBook::setImage($theme->id, 'header_image', 'dark', UploadedFile::fake()->image('b.webp', 600, 300));
        $this->assertEqualsCanonicalizing(['light', 'dark'], array_keys((array) ((array) ThemeBook::answer()['images'])['header_image']));
    }

    public function test_a_new_upload_replaces_the_old_file_of_that_look_only(): void
    {
        $theme = $this->theme();
        ThemeBook::setImage($theme->id, 'header_image', 'light', UploadedFile::fake()->image('a.png'));
        ThemeBook::setImage($theme->id, 'header_image', 'dark', UploadedFile::fake()->image('b.png'));
        $first = ThemeImage::query()->where('mode', 'light')->value('path');
        $dark = ThemeImage::query()->where('mode', 'dark')->value('path');

        ThemeBook::setImage($theme->id, 'header_image', 'light', UploadedFile::fake()->image('c.png'));

        $this->assertSame(2, ThemeImage::query()->count(), 'one row per look');
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($dark);
        Storage::disk('public')->assertExists(ThemeImage::query()->where('mode', 'light')->value('path'));
    }

    public function test_remove_takes_one_look_away_with_its_file_and_the_answer_forgets_it(): void
    {
        $theme = $this->theme();
        ThemeBook::setImage($theme->id, 'header_image', 'light', UploadedFile::fake()->image('a.png'));
        ThemeBook::setImage($theme->id, 'header_image', 'dark', UploadedFile::fake()->image('b.png'));
        $light = ThemeImage::query()->where('mode', 'light')->value('path');

        ThemeBook::removeImage($theme->id, 'header_image', 'light');

        Storage::disk('public')->assertMissing($light);
        $this->assertSame(['dark'], array_keys((array) ((array) ThemeBook::answer()['images'])['header_image']));
    }

    public function test_a_file_that_is_not_a_picture_or_a_slot_or_look_nobody_offers_is_refused_and_nothing_is_stored(): void
    {
        $theme = $this->theme();
        foreach ([
            ['header_image', 'light', UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')],
            ['header_image', 'sepia', UploadedFile::fake()->image('a.png')],
            ['avatar', 'light', UploadedFile::fake()->image('a.png')],
            ['header_image', 'light', UploadedFile::fake()->image('big.png')->size(5000)],
        ] as [$slot, $mode, $file]) {
            try {
                ThemeBook::setImage($theme->id, $slot, $mode, $file);
                $this->fail("{$slot}/{$mode} must be refused");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, ThemeImage::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_deleting_the_theme_deletes_its_pictures_and_their_files(): void
    {
        $theme = $this->theme();
        ThemeBook::deactivate();
        ThemeBook::setImage($theme->id, 'header_image', 'light', UploadedFile::fake()->image('a.png'));
        $path = ThemeImage::query()->value('path');
        Storage::disk('public')->assertExists($path);

        ThemeBook::delete($theme->id);

        $this->assertSame(0, ThemeImage::query()->count());
        Storage::disk('public')->assertMissing($path);
    }

    private function file(string $name, string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function lottie(array $change = [], array $drop = []): string
    {
        $json = json_decode(self::KHALED, true);
        foreach ($drop as $key) {
            unset($json[$key]);
        }

        return json_encode(array_replace($json, $change));
    }

    private function refused(string $name, string $content, string $message): void
    {
        $theme = $this->theme();
        try {
            ThemeBook::setImage($theme->id, 'header_image', 'all', $this->file($name, $content));
            $this->fail("{$name} must be refused");
        } catch (ValidationException $e) {
            $this->assertSame(__('themes::admin.' . $message), $e->errors()['image'][0]);
        }
        $this->assertSame(0, ThemeImage::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    private const KHALED = '{"v":"5.7.4","fr":30,"ip":0,"op":150,"w":1080,"h":486,"nm":"mico_header","ddd":0,"assets":[],"layers":[{"ddd":0,"ind":1,"ty":4,"nm":"band","sr":1,"ks":{"o":{"a":0,"k":100},"r":{"a":0,"k":0},"p":{"a":1,"k":[{"t":0,"s":[0,0,0],"i":{"x":0.833,"y":0.833},"o":{"x":0.167,"y":0.167}},{"t":150,"s":[3240,0,0]}]},"a":{"a":0,"k":[0,0,0]},"s":{"a":0,"k":[100,100,100]}},"ao":0,"shapes":[{"ty":"gr","it":[{"ty":"rc","d":1,"s":{"a":0,"k":[4590,490]},"p":{"a":0,"k":[-1012.5,243]},"r":{"a":0,"k":0}},{"ty":"gf","o":{"a":0,"k":100},"r":1,"t":1,"s":{"a":0,"k":[-3307.5,0]},"e":{"a":0,"k":[1282.5,0]},"g":{"p":2,"k":{"a":0,"k":[0,0.7,0.5,0.99,1,1,0.7,0.4]}}},{"ty":"tr","p":{"a":0,"k":[0,0]},"a":{"a":0,"k":[0,0]},"s":{"a":0,"k":[100,100]},"r":{"a":0,"k":0},"o":{"a":0,"k":100}}]}],"ip":0,"op":150,"st":0,"bm":0}]}';

    public function test_an_svg_with_a_script_is_refused_even_when_it_is_named_like_a_picture(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script><rect width="10" height="10"/></svg>';
        foreach (['logo.svg', 'logo.png', 'logo.jpg'] as $name) {
            $this->refused($name, $svg, 'header_svg_unsafe');
        }
    }

    public function test_a_still_svg_is_accepted_and_kept_as_an_svg_whatever_it_was_called(): void
    {
        $theme = $this->theme();
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><defs><linearGradient id="g"><stop offset="0" stop-color="#f0f"/><stop offset="1" stop-color="#fff"/></linearGradient></defs><rect width="10" height="10" fill="url(#g)"/></svg>';
        ThemeBook::setImage($theme->id, 'header_image', 'all', $this->file('looks-like.png', $svg));

        $path = ThemeImage::query()->value('path');
        $this->assertStringEndsWith('.svg', $path, 'it is judged by its content, and stored as what it is');
        $this->assertSame($svg, Storage::disk('public')->get($path));
    }

    public function test_an_animated_svg_is_refused_with_the_message_that_says_so_whatever_way_it_moves(): void
    {
        $open = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="10" height="10">';
        foreach ([
            '<rect width="10" height="10"><animate attributeName="x" from="0" to="5" dur="1s" repeatCount="indefinite"/></rect>',
            '<rect width="10" height="10"><animateTransform attributeName="transform" type="translate" from="0 0" to="5 0" dur="1s"/></rect>',
            '<rect width="10" height="10"><set attributeName="fill" to="red" begin="1s"/></rect>',
            '<style>rect{animation:m 1s infinite}@keyframes m{to{x:5}}</style><rect width="10" height="10"/>',
            '<rect width="10" height="10" style="animation: m 1s infinite"/>',
        ] as $i => $body) {
            $this->refused("a{$i}.svg", $open . $body . '</svg>', 'header_svg_animated');
        }
    }

    public function test_an_svg_that_pulls_or_runs_something_is_refused(): void
    {
        $open = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="10" height="10">';
        foreach ([
            '<rect width="10" height="10" onload="alert(1)"/>',
            '<foreignObject width="10" height="10"><div>x</div></foreignObject>',
            '<image width="10" height="10" xlink:href="https://evil.example/a.png"/>',
            '<use xlink:href="https://evil.example/a.svg#x"/>',
            '<rect width="10" height="10" style="fill:url(https://evil.example/a)"/>',
            '<style>@import "https://evil.example/a.css";</style>',
            // a presentation attribute, not a style: reviewer's probes (anas, 11-27)
            '<rect width="10" height="10" fill="url(https://evil.example/a#g)"/>',
            '<rect width="10" height="10" filter="url(//evil.example/a#f)"/>',
            '<rect width="10" height="10" mask="url( \'https://evil.example/m\')"/>',
            '<rect width="10" height="10" clip-path="url(data:image/svg+xml;base64,AAAA)"/>',
        ] as $i => $body) {
            $this->refused("u{$i}.svg", $open . $body . '</svg>', 'header_svg_unsafe');
        }
        // a processing instruction fetches a style sheet from outside before the root is read
        $this->refused('pi.svg', '<?xml-stylesheet href="https://evil.example/a.css" type="text/css"?>' . $open . '<rect width="10" height="10"/></svg>', 'header_svg_unsafe');
        $this->refused('pi2.svg', $open . '<?xml-stylesheet href="https://evil.example/a.css"?><rect width="10" height="10"/></svg>', 'header_svg_unsafe');
        $this->refused('doctype.svg', '<!DOCTYPE svg [<!ENTITY x "y">]>' . $open . '<rect width="10" height="10"/></svg>', 'header_svg_unsafe');
        $this->refused('notsvg.svg', '<html><body>x</body></html>', 'header_svg_unsafe');
    }

    public function test_an_svg_that_points_to_its_own_ids_is_still_accepted(): void
    {
        $theme = $this->theme();
        $svg = '<?xml version="1.0" encoding="UTF-8"?><svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><defs><linearGradient id="g"><stop offset="0" stop-color="#f0f"/></linearGradient><filter id="f"/></defs><rect width="10" height="10" fill="url(#g)" filter="url(#f)" stroke="url( #g)"/></svg>';
        ThemeBook::setImage($theme->id, 'header_image', 'all', $this->file('own.svg', $svg));
        $this->assertSame(1, ThemeImage::query()->count());
    }

    public function test_the_lottie_file_of_the_mico_header_is_accepted_and_stored_as_json(): void
    {
        $theme = $this->theme();
        ThemeBook::setImage($theme->id, 'header_image', 'all', $this->file('mico_header.txt', $this->lottie()));

        $this->assertStringEndsWith('.json', ThemeImage::query()->value('path'));
        $images = (array) ThemeBook::answer()['images'];
        $this->assertEqualsCanonicalizing(['light', 'dark'], array_keys((array) $images['header_image']), 'the one file is the header of both looks');
        $this->assertSame($images['header_image']['light'], $images['header_image']['dark']);
    }

    public function test_a_lottie_with_code_pictures_text_effects_or_a_wrong_shape_is_refused(): void
    {
        $withExpression = json_decode($this->lottie(), true);
        $withExpression['layers'][0]['ks']['o'] = ['a' => 0, 'k' => 100, 'x' => 'var $bm_rt = time * 100;'];
        $withImage = $this->lottie(['assets' => [['id' => 'image_0', 'w' => 10, 'h' => 10, 'u' => 'https://evil.example/', 'p' => 'a.png', 'e' => 0]]]);
        $withEffect = json_decode($this->lottie(), true);
        $withEffect['layers'][0]['ef'] = [['ty' => 29, 'nm' => 'blur']];
        $withText = json_decode($this->lottie(), true);
        $withText['layers'][0]['ty'] = 5;
        foreach ([
            [json_encode($withExpression), 'header_lottie_forbidden'],
            [$withImage, 'header_lottie_forbidden'],
            [json_encode($withEffect), 'header_lottie_forbidden'],
            [json_encode($withText), 'header_lottie_forbidden'],
            [$this->lottie(['fonts' => ['list' => [['fPath' => 'https://evil.example/f.ttf']]]]), 'header_lottie_forbidden'],
            [$this->lottie([], ['layers']), 'header_lottie_invalid'],
            [$this->lottie(['fr' => 0]), 'header_lottie_invalid'],
            [$this->lottie(['op' => 0]), 'header_lottie_invalid'],
            [$this->lottie(['op' => 30 * 60]), 'header_lottie_invalid'],
            [$this->lottie(['w' => 9000]), 'header_lottie_invalid'],
            ['{"not": "a lottie"}', 'header_lottie_invalid'],
            [str_repeat('{"a":', 80) . '1' . str_repeat('}', 80), 'header_lottie_invalid'],
        ] as $i => [$content, $message]) {
            $this->refused("l{$i}.json", $content, $message);
        }
    }

    public function test_a_lottie_bigger_than_the_ceiling_is_refused(): void
    {
        $big = json_decode($this->lottie(), true);
        $big['nm'] = str_repeat('x', HeaderFile::LOTTIE_MAX_BYTES);
        $this->refused('big.json', json_encode($big), 'header_lottie_invalid');
    }

    public function test_a_pre_composition_is_not_an_image_and_stays_allowed(): void
    {
        $theme = $this->theme();
        $comp = json_decode($this->lottie(), true);
        $comp['assets'] = [['id' => 'comp_0', 'layers' => $comp['layers']]];
        ThemeBook::setImage($theme->id, 'header_image', 'all', $this->file('comp.json', json_encode($comp)));
        $this->assertSame(1, ThemeImage::query()->count());
    }

    public function test_the_one_file_replaces_the_older_pair_and_remove_takes_every_row_and_file_away(): void
    {
        $theme = $this->theme();
        ThemeBook::setImage($theme->id, 'header_image', 'light', UploadedFile::fake()->image('a.png'));
        ThemeBook::setImage($theme->id, 'header_image', 'dark', UploadedFile::fake()->image('b.png'));
        $pair = Storage::disk('public')->allFiles();
        $this->assertCount(2, $pair);

        ThemeBook::setImage($theme->id, 'header_image', 'all', $this->file('h.json', $this->lottie()));

        $this->assertSame(['all'], ThemeImage::query()->pluck('mode')->all(), 'the pair is gone');
        $this->assertCount(1, Storage::disk('public')->allFiles());

        ThemeBook::removeHeaderFile($theme->id);
        $this->assertSame(0, ThemeImage::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertEquals((object) [], ThemeBook::answer()['images']);
    }

    public function test_an_older_pair_of_looks_is_still_answered_as_it_was(): void
    {
        $theme = $this->theme();
        ThemeBook::setImage($theme->id, 'header_image', 'light', UploadedFile::fake()->image('a.png'));
        $this->assertSame(['light'], array_keys((array) ((array) ThemeBook::answer()['images'])['header_image']));
    }

    public function test_a_look_of_its_own_wins_over_the_one_file_for_that_look(): void
    {
        $theme = $this->theme();
        ThemeImage::query()->create(['theme_id' => $theme->id, 'slot' => 'header_image', 'mode' => 'all', 'path' => 'themes/x/all.json']);
        ThemeImage::query()->create(['theme_id' => $theme->id, 'slot' => 'header_image', 'mode' => 'dark', 'path' => 'themes/x/dark.png']);
        ThemeBook::publish($theme->id);

        $images = (array) ((array) ThemeBook::answer()['images'])['header_image'];
        $this->assertStringEndsWith('all.json', $images['light']);
        $this->assertStringEndsWith('dark.png', $images['dark']);
    }

    public function test_a_picture_of_more_than_four_million_pixels_is_refused_and_one_of_exactly_four_million_is_kept(): void
    {
        $theme = $this->theme();
        try {
            ThemeBook::setImage($theme->id, 'header_image', 'light', UploadedFile::fake()->image('big.png', 3000, 2000));
            $this->fail('6 million pixels must be refused');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, ThemeImage::query()->count());

        ThemeBook::setImage($theme->id, 'header_image', 'light', UploadedFile::fake()->image('ok.png', 2000, 2000));
        $this->assertSame(1, ThemeImage::query()->count(), '2000 by 2000 is the ceiling and is kept');
    }

    public function test_the_files_of_a_theme_stay_while_its_delete_is_refused_and_go_once_it_is_done(): void
    {
        $theme = $this->theme();
        ThemeBook::deactivate();
        ThemeBook::setImage($theme->id, 'header_image', 'light', UploadedFile::fake()->image('a.png'));
        $path = ThemeImage::query()->value('path');

        ThemeBook::activate($theme->id);
        try {
            ThemeBook::delete($theme->id);
            $this->fail('the active theme cannot be deleted');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
        Storage::disk('public')->assertExists($path);
        $this->assertSame(1, ThemeImage::query()->count());

        ThemeBook::deactivate();
        ThemeBook::delete($theme->id);
        Storage::disk('public')->assertMissing($path);
    }
}
