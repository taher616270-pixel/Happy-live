<?php

declare(strict_types=1);

namespace Modules\Themes\Tests\Feature;

use App\Models\AppFeature;
use App\Support\FeatureSwitch;
use App\Support\VersionPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Modules\Themes\Services\DeclaredLooks;
use Modules\Themes\Services\ThemeBook;
use Modules\Themes\Services\ThemeTemplates;
use Tests\TestCase;

/**
 * The theme made for one client (Nuo Live, Snapy Live): its colours and its pages are a PACKAGE that comes with the template. The admin never chooses them one by one
 * (the form does not offer them and a post of them is refused), the template is offered only on that client's server, and the app really receives the package.
 */
final class ClientThemesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        AppFeature::updateOrCreate(['slug' => 'themes'], ['name' => 'themes', 'status' => 1]);
        Cache::forget('app_feature_status_themes');
        FeatureSwitch::flush();
        Cache::flush();
    }

    private function template(string $key): array
    {
        $t = collect(ThemeTemplates::all())->firstWhere('key', $key);
        $this->assertNotNull($t, "the template {$key} exists");

        return $t;
    }

    /** The looks of a template the way the panel's from-template route keeps them: the ones a feature that is on offers (a look not offered yet is left out, that page draws its default). */
    private function offered(array $looks): array
    {
        $declared = DeclaredLooks::all();

        return array_filter($looks, static fn (string $look, string $point): bool => isset($declared[$point]['looks'][$look]), ARRAY_FILTER_USE_BOTH);
    }

    /** @return array<string,array{0:string}> */
    public static function clients(): array
    {
        return ['nuo' => ['nuo'], 'snapy' => ['snapy']];
    }

    /** @dataProvider clients */
    public function test_a_theme_made_from_a_client_template_hands_the_app_the_whole_package(string $client): void
    {
        $nuo = $this->template($client);
        $theme = ThemeBook::save(null, $nuo['name'], $this->offered($nuo['looks']), fromTemplate: true);
        ThemeBook::activate($theme->id);

        $answer = VersionPayload::value('theme');
        $this->assertNotNull($answer, 'the config answer carries a theme');
        $this->assertSame($theme->id, $answer['id']);
        $looks = (array) $answer['looks'];
        $this->assertSame($client, $looks['themes.palette'] ?? null, 'the colours reach the app-check answer');
        $this->assertSame($client, $looks['profile.me'] ?? null, 'and the profile page');
        $this->assertSame('light', $looks['themes.mode'] ?? null, 'the light appearance reaches the app');
        $this->assertSame($client, $looks['layout.bottom_bar'] ?? null, 'and the bar');
        $want = ['layout.bottom_bar', 'layout.shell', 'profile.me', 'themes.mode', 'themes.palette'];
        $this->assertSame('party', $looks['layout.shell'] ?? null, 'the rooms tab is the party, the live its own tab');
        if ($client === 'nuo') {
            $this->assertSame('nuo', $looks['voice_rooms.home'] ?? null, 'the Nuo home');
            $this->assertSame('nuo', $looks['voice_rooms.header'] ?? null, 'and its header');
            $this->assertSame('header', $looks['voice_rooms.header_image'] ?? null, 'and the header picture of the theme');
            $want = array_merge($want, ['gifts.sheet', 'voice_rooms.comments', 'voice_rooms.header', 'voice_rooms.header_image', 'voice_rooms.home', 'voice_rooms.top_bar']);
            sort($want);
        }
        if ($client === 'snapy') {
            $this->assertSame('snapy', $looks['voice_rooms.home'] ?? null, 'the Snapy home');
            $this->assertSame('snapy', $looks['voice_rooms.card'] ?? null, 'its card');
            $this->assertSame('snapy', $looks['voice_rooms.header'] ?? null, 'and its header');
            $want = array_merge($want, ['gifts.sheet', 'voice_rooms.bottom_bar', 'voice_rooms.card', 'voice_rooms.comments', 'voice_rooms.header', 'voice_rooms.home', 'voice_rooms.top_bar']);
            sort($want);
        }
        if (isset(DeclaredLooks::all()['ranking.board']['looks']['naddy']) && $client === 'nuo') {
            $this->assertSame('naddy', $looks['ranking.board'] ?? null, 'the Naddy Star ranking page, by name');
            $want[] = 'ranking.board';
        }
        if (isset(DeclaredLooks::all()['ranking.board']) && $client === 'snapy') {
            $this->assertSame('classic', $looks['ranking.board'] ?? null, 'the V-One ranking page is the classic one, by name');
            $want[] = 'ranking.board';
        }
        sort($want);
        $this->assertSame($want, collect(array_keys($looks))->sort()->values()->all(), 'and the appearance, and nothing else');
    }

    public function test_every_template_is_offered_on_every_server_and_no_preset_is_kept_for_a_client(): void
    {
        $keys = array_column(ThemeTemplates::all(), 'key');
        foreach (['classic', 'naqi', 'asri', 'zujaji', 'mico', 'nuo', 'snapy'] as $key) {
            $this->assertContains($key, $keys, "{$key} is offered, whatever server this is");
        }
        foreach (glob(module_path('Themes', 'Resources/presets') . '/*.json') as $file) {
            $this->assertArrayNotHasKey('only_for', json_decode((string) file_get_contents($file), true), basename($file) . ' is for everyone');
        }
        $this->assertFalse(method_exists(ThemeTemplates::class, 'forThisClient'), 'there is no filter by client any more');
    }

    public function test_the_v_one_template_keeps_the_classic_ranking_page_by_name_not_by_default(): void
    {
        $looks = $this->template('snapy')['looks'];
        $this->assertSame('classic', $looks['ranking.board'] ?? null, "V-One's own ranking page was not liked (owner, 2026-11-27): the template says classic out loud, so a default that changes later does not change it");
        $this->assertSame('unified', $this->template('mico')['looks']['ranking.board'] ?? null, 'the other templates are not touched');
    }

    public function test_the_snapy_template_is_named_v_one_like_the_app_it_follows_and_its_key_stays(): void
    {
        $this->assertSame('V-One', $this->template('snapy')['name']);
        $this->assertSame('snapy', $this->template('snapy')['looks']['voice_rooms.home'], 'the key and the looks of the template stay: themes were made with them');
        $old = ['en' => ['Nuo (', 'Nuo:', 'Snapy (', 'Snapy:'], 'ar' => ['نو (', 'نو:', 'سنابي (', 'سنابي:']];
        foreach (['en', 'ar'] as $lang) {
            $texts = require module_path('Themes', "Resources/lang/{$lang}/looks.php");
            foreach (['bottom_bar_snapy', 'profile_me_snapy', 'palette_snapy', 'bottom_bar_nuo', 'profile_me_nuo', 'palette_nuo'] as $key) {
                foreach ($old[$lang] as $name) {
                    $this->assertStringNotContainsString($name, (string) $texts[$key], "{$lang} {$key} names the reference app, not the client");
                }
            }
            foreach ($texts as $key => $text) {
                $this->assertDoesNotMatchRegularExpression('/made for|معمول ل/u', (string) $text, "{$lang} {$key}: a public template says only its name");
            }
            $this->assertStringContainsString('V-One', (string) $texts['palette_snapy']);
            $this->assertStringContainsString('Naddy Star', (string) $texts['palette_nuo']);
        }
    }

    public function test_the_appearance_point_defaults_to_follow_and_a_light_save_from_the_form_is_kept(): void
    {
        $this->assertSame('follow', DeclaredLooks::all()['themes.mode']['default'], 'a theme that says nothing follows the phone');
        $this->assertArrayHasKey('themes.mode', DeclaredLooks::offered(), 'it is a choice of the form, not a package look');
        $this->assertArrayHasKey('light', DeclaredLooks::offered()['themes.mode']['looks']);

        $theme = ThemeBook::save(null, 'فاتح', ['themes.mode' => 'light']);
        $this->assertSame(['themes.mode' => 'light'], $theme->fresh()->looks->pluck('look_id', 'point')->all(), 'the form saves light');
        ThemeBook::save($theme->id, 'فاتح', ['themes.mode' => 'follow']);
        $this->assertSame('follow', $theme->fresh()->looks->pluck('look_id', 'point')->all()['themes.mode'] ?? 'follow');
    }

    public function test_the_nuo_template_is_named_naddy_star_and_the_form_never_offers_the_three_snapy_rooms_looks(): void
    {
        $this->assertSame('Naddy Star', $this->template('nuo')['name'], 'the reference app it follows');
        $this->assertSame('Naddy Star', collect(ThemeTemplates::all())->firstWhere('key', 'nuo')['name']);

        $offered = DeclaredLooks::offered();
        foreach (['voice_rooms.home', 'voice_rooms.card', 'voice_rooms.header'] as $point) {
            $this->assertArrayHasKey($point, $offered, "{$point} stays a choice of the form");
            $this->assertArrayNotHasKey('snapy', $offered[$point]['looks'], "the snapy look of {$point} comes with the template only");
            $this->assertArrayHasKey('mico', $offered[$point]['looks'], 'the others are offered as before');
            $this->assertTrue(DeclaredLooks::has($point, 'snapy'), 'and it is declared, so the template can pick it');
        }
        foreach (['voice_rooms.home', 'voice_rooms.header'] as $point) {
            $this->assertArrayNotHasKey('nuo', $offered[$point]['looks'], "the nuo look of {$point} comes with the template only");
            $this->assertTrue(DeclaredLooks::has($point, 'nuo'), 'and it is declared too');
        }
    }

    public function test_the_form_never_offers_the_package_one_by_one(): void
    {
        $offered = DeclaredLooks::offered();
        $this->assertArrayNotHasKey('themes.palette', $offered, 'no colours choice: the point is not shown at all');
        $this->assertArrayHasKey('profile.me', $offered, 'the profile page choice stays');
        $this->assertArrayHasKey('layout.bottom_bar', $offered);
        foreach (['nuo', 'snapy'] as $client) {
            $this->assertArrayNotHasKey($client, $offered['profile.me']['looks'], "but not the {$client} page");
            $this->assertArrayNotHasKey($client, $offered['layout.bottom_bar']['looks'], "nor the {$client} bar");
            $this->assertTrue(DeclaredLooks::has('themes.palette', $client));
        }
        $this->assertArrayHasKey('mico', $offered['profile.me']['looks'], 'the others are offered as before');
        $this->assertArrayNotHasKey('audio_social', $offered['layout.shell']['looks'], 'the four-tab bar comes with the template, never as a choice of the form');
        $this->assertArrayHasKey('keep_alive', $offered['layout.shell']['looks'], 'the other shell looks stay offered');
        $this->assertArrayHasKey('party', $offered['layout.shell']['looks'], 'the party shell is a choice of the form too');
        $this->assertTrue(DeclaredLooks::has('layout.shell', 'audio_social'), 'and the look is declared, so a template can pick it');
    }

    public function test_a_post_of_a_package_look_is_refused_and_a_saved_form_keeps_the_package(): void
    {
        foreach (['themes.palette' => 'nuo', 'profile.me' => 'nuo', 'layout.bottom_bar' => 'nuo', 'themes.palette ' => 'snapy', 'profile.me ' => 'snapy', 'layout.bottom_bar ' => 'snapy'] as $point => $look) {
            $point = trim($point);
            try {
                ThemeBook::save(null, 'forged', [$point => $look]);
                $this->fail("{$point}={$look} posted by a form must be refused");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }

        $nuo = $this->template('nuo');
        $theme = ThemeBook::save(null, $nuo['name'], $this->offered($nuo['looks']), fromTemplate: true);
        // the admin renames it and leaves every page on its default: the form posts nothing for the pages it cannot show
        ThemeBook::save($theme->id, 'نو الجديد', []);
        $kept = $theme->fresh()->looks->pluck('look_id', 'point')->all();
        $this->assertSame(['gifts.sheet' => 'nuo', 'layout.bottom_bar' => 'nuo', 'profile.me' => 'nuo', 'themes.palette' => 'nuo', 'voice_rooms.comments' => 'nuo', 'voice_rooms.header' => 'nuo', 'voice_rooms.home' => 'nuo', 'voice_rooms.top_bar' => 'nuo'], collect($kept)->sortKeys()->all(), 'the package survives a save of the form');
        // and a page changed on purpose to another look replaces the package look of that page only
        ThemeBook::save($theme->id, 'نو الجديد', ['profile.me' => 'mico']);
        $kept = $theme->fresh()->looks->pluck('look_id', 'point')->all();
        $this->assertSame('mico', $kept['profile.me']);
        $this->assertSame('nuo', $kept['themes.palette']);
    }

    public function test_every_point_has_one_default_and_every_label_has_a_text_in_arabic_and_english(): void
    {
        foreach (DeclaredLooks::baseItems() as $item) {
            $defaults = array_filter($item['looks'], static fn (array $l): bool => ($l['default'] ?? false) === true);
            $this->assertCount(1, $defaults, "{$item['point']} has exactly one default look (without it the point is dropped from every answer)");
            $this->assertArrayHasKey($item['point'], DeclaredLooks::all(), "{$item['point']} is declared");
            // read each language file itself: trans() falls back to the other language, so a text missing in Arabic would still look translated
            foreach (['ar', 'en'] as $lang) {
                $texts = require module_path('Themes', "Resources/lang/{$lang}/looks.php");
                foreach (array_merge([$item['label']], array_column($item['looks'], 'label')) as $label) {
                    $key = substr($label, strlen('themes::looks.'));
                    $this->assertTrue(isset($texts[$key]) && $texts[$key] !== '', "{$label} has a text in the {$lang} file (not by falling back to the other language)");
                }
            }
        }
    }
}
