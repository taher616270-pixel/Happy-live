<?php

declare(strict_types=1);

namespace Modules\Themes\Tests\Feature;

use App\Features\FeatureValidator;
use App\Features\ManifestSlots;
use App\Models\AppFeature;
use App\Services\SettingsService;
use App\Support\FeatureSwitch;
use App\Support\VersionPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Themes\Entities\Theme;
use Modules\Themes\Services\DeclaredLooks;
use Modules\Themes\Services\ThemeTemplates;
use Modules\Themes\Services\ThemeBook;
use Tests\TestCase;

/**
 * Themes are named sets of looks (nader, 11-12): each feature declares the pages it draws in several ways (slots.theme_looks), the admin
 * names a theme and picks a look per page, one theme is active and the config answer carries it. What a feature declares NOW decides what
 * the app is told; saved rows are never rewritten by it.
 */
final class ThemeLooksTest extends TestCase
{
    use DatabaseTransactions;

    private const A = 'tl_prof';
    private const B = 'tl_room';

    protected function setUp(): void
    {
        parent::setUp();
        $this->declare([self::A, self::B]);
        $this->switchOf(self::A, 1);
        $this->switchOf(self::B, 1);
        Cache::flush();
        $this->assertNotNull(VersionPayload::value('theme'), 'the Themes module is refused: its signature does not match its files (run: php artisan feature:catalogue themes --sign)');
    }

    protected function tearDown(): void
    {
        FeatureSwitch::useManifests(null);
        parent::tearDown();
    }

    /** @param list<string> $slugs the features that declare looks: tl_prof has the page me, tl_room has the page home */
    private function declare(array $slugs): void
    {
        $manifests = [];
        foreach ($slugs as $slug) {
            $page = $slug === self::A ? 'me' : 'home';
            $manifests[$slug] = [
                'slug' => $slug, 'module' => ucfirst($slug), 'app_switch' => $slug,
                'slots' => ['theme_looks' => [[
                    'point' => "{$slug}.{$page}", 'label' => "{$slug}::looks.{$page}",
                    'looks' => [
                        ['id' => 'classic', 'label' => "{$slug}::looks.classic", 'default' => true],
                        ['id' => 'grid', 'label' => "{$slug}::looks.grid", 'requires_looks' => $slug === self::A ? [self::B . '.home' => ['tabs']] : []],
                        ['id' => 'tabs', 'label' => "{$slug}::looks.tabs"],
                    ],
                ]]],
            ];
        }
        FeatureSwitch::useManifests(fn (): array => $manifests);
        FeatureSwitch::flush();
    }

    private function switchOf(string $slug, int $status): void
    {
        AppFeature::updateOrCreate(['slug' => $slug], ['name' => $slug, 'status' => $status]);
        Cache::forget("app_feature_status_{$slug}");
        FeatureSwitch::flush();
    }

    private function aPoint(): string
    {
        return self::A . '.me';
    }

    private function bPoint(): string
    {
        return self::B . '.home';
    }

    /** the answer is never null (an app reads a missing key as an older server) and an empty object stays an object in the JSON */
    private function assertEmptyTheme(mixed $answer, string $message = ''): void
    {
        $this->assertIsArray($answer, $message);
        $this->assertSame(0, $answer['id'], $message);
        $this->assertSame('{}', json_encode($answer['looks']), $message . ' (looks is an empty object, not a list)');
    }

    public function test_a_closed_themes_switch_tells_the_app_there_is_no_theme(): void
    {
        $theme = ThemeBook::save(null, 'عصري', [$this->aPoint() => 'grid']);
        ThemeBook::activate($theme->id);
        $this->assertSame($theme->id, VersionPayload::value('theme')['id']);

        $this->switchOf('themes', 0);
        $this->assertNull(VersionPayload::value('theme'), 'the themes switch is closed: the part of the feature that is off is not in the answer (the app closes its looks with the same switch)');
        $this->assertEmptyTheme(ThemeBook::answer(), 'and asked directly the answer is empty');
        $this->switchOf('themes', 1);
        $this->assertSame($theme->id, VersionPayload::value('theme')['id']);
    }

    public function test_the_slot_exists_and_its_rules_are_enforced_by_the_feature_validator(): void
    {
        $manifest = fn (array $item): array => ['slug' => 'prof', 'slots' => ['theme_looks' => [$item]]];
        $codes = fn (array $item): array => array_values(array_column(array_filter((new FeatureValidator())->validate($manifest($item)), static fn (array $v): bool => str_starts_with($v['code'], 'theme_look') || $v['code'] === 'unknown_slot'), 'code'));
        $ok = ['point' => 'prof.me', 'label' => 'prof::l.me', 'looks' => [['id' => 'classic', 'label' => 'prof::l.c', 'default' => true], ['id' => 'grid', 'label' => 'prof::l.g']]];

        $this->assertSame([], $codes($ok), 'a well formed declaration passes, and the slot is not unknown');
        $this->assertContains('theme_look_point', $codes(['point' => 'other.me'] + $ok), 'a point starts with the feature own slug');
        $this->assertContains('theme_look_point', $codes(['point' => 'Prof.Me'] + $ok));
        $this->assertContains('theme_look_default', $codes(['looks' => [['id' => 'a', 'label' => 'prof::l.a'], ['id' => 'b', 'label' => 'prof::l.b']]] + $ok), 'no default');
        $this->assertContains('theme_look_default', $codes(['looks' => [['id' => 'a', 'label' => 'prof::l.a', 'default' => true], ['id' => 'b', 'label' => 'prof::l.b', 'default' => true]]] + $ok), 'two defaults');
        $this->assertContains('theme_look_id', $codes(['looks' => [['id' => 'a', 'label' => 'prof::l.a', 'default' => true], ['id' => 'a', 'label' => 'prof::l.a']]] + $ok), 'a duplicate id');
        $this->assertContains('theme_look_label', $codes(['label' => 'free text'] + $ok), 'free text is not a label');
        $this->assertContains('theme_look_preview', $codes(['looks' => [['id' => 'a', 'label' => 'prof::l.a', 'default' => true, 'preview' => '../x.webp']]] + $ok));
    }

    public function test_a_preview_is_a_picture_path_under_the_module_public_folder_and_nothing_else(): void
    {
        $codes = fn (string $preview): array => array_values(array_column(array_filter((new FeatureValidator())->validate(['slug' => 'prof', 'slots' => ['theme_looks' => [[
            'point' => 'prof.me', 'label' => 'prof::l.me',
            'looks' => [['id' => 'classic', 'label' => 'prof::l.c', 'default' => true, 'preview' => $preview]],
        ]]]]), static fn (array $v): bool => $v['code'] === 'theme_look_preview'), 'code'));

        foreach (['looks/prof/me_classic.webp', 'looks/prof/me.png', 'a.jpg', 'looks/prof/me-grid_2.jpeg'] as $ok) {
            $this->assertSame([], $codes($ok), $ok);
        }
        foreach (['../x.webp', 'looks/../x.webp', '/looks/x.webp', 'C:\\x.webp', 'C:/x.webp', 'http://evil.test/x.webp', '//evil.test/x.webp', 'looks/x.svg', 'looks/x.php', 'looks/x.webp.php', 'looks/x y.webp', "looks/x.webp\n", 'looks/.htaccess', ''] as $bad) {
            $this->assertSame(['theme_look_preview'], $codes($bad), json_encode($bad));
        }
    }

    public function test_declared_looks_come_only_from_features_that_are_on(): void
    {
        $features = fn (): array => array_keys(array_filter(DeclaredLooks::all(), static fn (array $d): bool => $d['feature'] !== 'base'));
        $this->assertSame([$this->aPoint(), $this->bPoint()], $features());
        $this->switchOf(self::B, 0);
        $this->assertSame([$this->aPoint()], $features(), 'a closed feature contributes nothing; the pages of the app stay');
        $this->assertSame('classic', DeclaredLooks::all()[$this->aPoint()]['default']);
    }

    public function test_the_pages_of_the_app_itself_are_declared_by_the_themes_feature_and_no_feature_can_take_them(): void
    {
        $file = module_path('Themes', 'Resources/base_looks.json');
        $original = (string) file_get_contents($file);
        file_put_contents($file, json_encode([[
            'point' => 'layout.bottom_bar', 'label' => 'themes::looks.bottom_bar',
            'looks' => [['id' => 'classic', 'label' => 'themes::looks.bottom_bar_classic', 'default' => true], ['id' => 'floating', 'label' => 'themes::looks.bottom_bar_floating']],
        ]]));
        try {
            $all = DeclaredLooks::all();
            $this->assertSame('base', $all['layout.bottom_bar']['feature'], 'the app has no feature.json: the themes feature declares its pages');
            $this->assertTrue(DeclaredLooks::has('layout.bottom_bar', 'floating'));
            $this->assertSame('base', $all[array_key_first($all)]['feature'], 'the pages of the app come first');

            // a feature that declares a point the app already owns is refused by the validator and ignored when read
            $taken = ['point' => 'layout.bottom_bar', 'label' => 'tl_prof::x', 'looks' => [['id' => 'classic', 'label' => 'tl_prof::y', 'default' => true]]];
            $codes = array_column(DeclaredLooks::problems([$taken], ['slug' => 'layout']), 'code');
            $this->assertContains('theme_look_point_base', $codes);

            // a theme can pick the look of a page of the app, with no feature that declares looks switched on
            $this->declare([]);
            $theme = ThemeBook::save(null, 'عائم', ['layout.bottom_bar' => 'floating']);
            ThemeBook::activate($theme->id);
            $this->assertSame(['layout.bottom_bar' => 'floating'], (array) VersionPayload::value('theme')['looks']);
        } finally {
            file_put_contents($file, $original);
        }
    }

    public function test_theme_looks_is_an_official_slot_so_a_feature_declares_looks_and_is_built_without_the_themes_feature(): void
    {
        $this->assertContains('theme_looks', FeatureValidator::SLOTS);

        // with the themes feature gone its own rules are not registered: the slot must still be accepted, never "unknown"
        $property = new \ReflectionProperty(ManifestSlots::class, 'slots');
        $property->setAccessible(true);
        $all = $property->getValue();
        $without = $all;
        unset($without['theme_looks']);
        $property->setValue(null, $without);
        try {
            $codes = array_column((new FeatureValidator())->validate(['slug' => 'prof', 'slots' => ['theme_looks' => [['point' => 'prof.me', 'label' => 'prof::l.me', 'looks' => [['id' => 'classic', 'label' => 'prof::l.c', 'default' => true]]]]]]), 'code');
            $this->assertNotContains('unknown_slot', $codes);
        } finally {
            $property->setValue(null, $all);
        }
    }

    public function test_an_activate_of_a_theme_that_is_gone_is_refused_and_leaves_the_active_one_alone(): void
    {
        $a = ThemeBook::save(null, 'عصري', []);
        ThemeBook::activate($a->id);
        try {
            ThemeBook::activate(99999999);
            $this->fail('a theme that does not exist cannot be made active');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->assertSame($a->id, (int) SettingsService::getSettingValue(ThemeBook::ACTIVE_KEY));
        }
    }

    public function test_a_theme_is_saved_with_the_declared_looks_only(): void
    {
        $theme = ThemeBook::save(null, '  عصري  ', [$this->aPoint() => 'grid']);
        $this->assertSame('عصري', $theme->name);
        $this->assertSame(['grid'], $theme->looks()->pluck('look_id')->all());

        foreach ([[$this->aPoint() => 'nope'], ['ghost.page' => 'classic'], [$this->aPoint() => 'grid', $this->bPoint() => 'x']] as $bad) {
            try {
                ThemeBook::save(null, 'x', $bad);
                $this->fail('an undeclared point or look must be refused');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(1, Theme::query()->count(), 'nothing of the refused posts was written');

        $this->expectException(ValidationException::class);
        ThemeBook::save(null, '   ', []);
    }

    public function test_the_active_theme_is_what_the_config_answer_carries_and_a_change_shows_at_once(): void
    {
        $this->assertEmptyTheme(VersionPayload::value('theme'), 'no theme: the app draws every default');
        $a = ThemeBook::save(null, 'عصري', [$this->aPoint() => 'grid', $this->bPoint() => 'tabs']);
        $b = ThemeBook::save(null, 'نقي', [$this->aPoint() => 'tabs']);

        ThemeBook::activate($a->id);
        $first = VersionPayload::value('theme');
        $this->assertSame(['id' => $a->id, 'name' => 'عصري', 'looks' => [$this->aPoint() => 'grid', $this->bPoint() => 'tabs']], ['id' => $first['id'], 'name' => $first['name'], 'looks' => (array) $first['looks']]);

        ThemeBook::activate($b->id);
        $second = VersionPayload::value('theme');
        $this->assertSame('نقي', $second['name'], 'warm cache, other theme active: the answer is the new one');
        $this->assertNotSame($first['version'], $second['version']);

        // edit the active theme: the cached answer is dropped with the write
        ThemeBook::save($b->id, 'نقي ٢', [$this->aPoint() => 'classic']);
        $this->assertSame(['نقي ٢', [$this->aPoint() => 'classic']], [VersionPayload::value('theme')['name'], (array) VersionPayload::value('theme')['looks']]);
    }

    public function test_a_look_that_stopped_being_declared_is_not_sent_and_its_row_stays(): void
    {
        $theme = ThemeBook::save(null, 'عصري', [$this->aPoint() => 'grid', $this->bPoint() => 'tabs']);
        ThemeBook::activate($theme->id);
        $before = ThemeBook::version();

        $this->switchOf(self::B, 0); // the feature that owns the home page is switched off
        $this->assertSame([$this->aPoint() => 'grid'], (array) VersionPayload::value('theme')['looks'], 'the closed feature look is not sent: the page draws its default');
        $this->assertSame(2, DB::table('f_themes__theme_looks')->where('theme_id', $theme->id)->count(), 'the row is kept');
        $this->assertSame([['point' => $this->bPoint(), 'look' => 'tabs']], ThemeBook::orphans($theme->fresh('looks')), 'the panel warns about it');
        $this->assertNotSame($before, ThemeBook::version(), 'a feature switch moves the version: the app fetches again');

        $this->switchOf(self::B, 1);
        $this->assertSame([$this->aPoint() => 'grid', $this->bPoint() => 'tabs'], (array) VersionPayload::value('theme')['looks'], 'the feature is back: the look is back');
    }

    /**
     * The stored value passes through: the active theme (warm in the cache, like a live server) keeps a look of a feature that is then
     * locked or removed. What the app is told must not carry that look (it draws the classic page), must not crash, and the stored row
     * stays so the look is back when the feature is.
     */
    public function test_a_stored_look_of_a_locked_feature_gives_the_classic_page_not_the_locked_value(): void
    {
        $theme = ThemeBook::save(null, 'عصري', [$this->aPoint() => 'grid', $this->bPoint() => 'tabs']);
        ThemeBook::activate($theme->id);
        $this->assertSame('tabs', ((array) VersionPayload::value('theme')['looks'])[$this->bPoint()], 'setup: the look is sent while its feature is on (and the cache is warm)');

        $only = ThemeBook::save(null, 'واحد', [$this->bPoint() => 'tabs']); // saved while the feature is on: a locked look cannot be saved
        $this->switchOf(self::B, 0);
        $locked = VersionPayload::value('theme');
        $this->assertSame($theme->id, $locked['id'], 'the theme itself is still the active one');
        $this->assertArrayNotHasKey($this->bPoint(), (array) $locked['looks'], 'locked: the page is not told a look, so the app draws its default (classic)');
        $this->assertStringNotContainsString('tabs', json_encode($locked), 'the stored locked value is nowhere in the answer');
        $this->assertArrayHasKey($this->aPoint(), DeclaredLooks::all(), 'the other feature still declares its page');
        $this->assertArrayNotHasKey($this->bPoint(), DeclaredLooks::all(), 'the locked page declares nothing');
        $this->assertSame('tabs', $theme->looks()->where('point', $this->bPoint())->value('look_id'), 'the stored row is untouched');

        // a theme that ONLY wears the locked look: the answer is the empty theme shape, not an error and not the stored look
        ThemeBook::activate($only->id);
        $answer = VersionPayload::value('theme');
        $this->assertSame($only->id, $answer['id']);
        $this->assertSame('{}', json_encode($answer['looks']), 'no look is sent: every page draws the classic one');

        // the same when the feature is gone altogether (module removed, no manifest), not only switched off
        $this->switchOf(self::B, 1);
        $this->declare([self::A]);
        Cache::flush();
        $this->assertSame('{}', json_encode(VersionPayload::value('theme')['looks']), 'a removed feature is the same as a locked one');

        $this->declare([self::A, self::B]);
        Cache::flush();
        $this->assertSame([$this->bPoint() => 'tabs'], (array) VersionPayload::value('theme')['looks'], 'the feature is back: the stored look is back');
    }

    public function test_an_untested_mix_is_warned_about_not_refused(): void
    {
        $this->assertSame([], ThemeBook::mixWarnings([$this->aPoint() => 'classic']));
        $warn = ThemeBook::mixWarnings([$this->aPoint() => 'grid']);
        $this->assertSame([['point' => $this->aPoint(), 'look' => 'grid', 'needs_point' => $this->bPoint(), 'needs' => ['tabs']]], $warn);
        $this->assertSame([], ThemeBook::mixWarnings([$this->aPoint() => 'grid', $this->bPoint() => 'tabs']));
        ThemeBook::save(null, 'مخلوط', [$this->aPoint() => 'grid']); // saving the mix is allowed
        $this->assertSame(1, Theme::query()->count());
    }

    public function test_the_active_theme_cannot_be_deleted_and_a_dangling_active_id_is_no_theme(): void
    {
        $a = ThemeBook::save(null, 'عصري', []);
        $b = ThemeBook::save(null, 'نقي', []);
        ThemeBook::activate($a->id);

        try {
            ThemeBook::delete($a->id);
            $this->fail('the active theme must not be deleted');
        } catch (ValidationException) {
            $this->assertSame(2, Theme::query()->count());
        }
        ThemeBook::delete($b->id);
        $this->assertSame(1, Theme::query()->count());

        // a script or the database removed the active row: no crash, the app draws its defaults
        DB::table('f_themes__themes')->where('id', $a->id)->delete();
        Cache::flush();
        $this->assertEmptyTheme(VersionPayload::value('theme'));
        $this->assertIsString(VersionPayload::value('themes_version'));

        ThemeBook::deactivate();
        $this->assertEmptyTheme(VersionPayload::value('theme'));
    }

    /**
     * Every page a template names is declared by a feature.json or by base_looks.json: a template that names a page nobody declares draws that
     * page's default forever. Features declare their pages on their own branches; the ones not merged yet are listed below, and the list only
     * goes down (the test says so when one is declared: delete it from the list).
     */
    private const PENDING_PAGES = [];

    public function test_every_page_a_template_names_is_declared_by_a_feature_or_by_the_app_pages(): void
    {
        $declared = [];
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $file) {
            $manifest = json_decode((string) file_get_contents($file), true);
            foreach ((array) ($manifest['slots']['theme_looks'] ?? []) as $item) {
                if (is_array($item) && is_string($item['point'] ?? null)) {
                    $declared[$item['point']] = true;
                }
            }
        }
        foreach (DeclaredLooks::baseItems() as $item) {
            $declared[$item['point']] = true;
        }

        $undeclared = [];
        foreach (ThemeTemplates::all() as $template) {
            foreach (array_keys($template['looks']) as $point) {
                if (! isset($declared[$point])) {
                    $undeclared[$point] = true;
                }
            }
        }
        $undeclared = array_keys($undeclared);
        sort($undeclared);
        $pending = self::PENDING_PAGES;
        sort($pending);

        $this->assertSame($pending, $undeclared, 'a template names a page nobody declares (a typo, or a feature that named it otherwise); or a page is declared now: take it out of PENDING_PAGES');
    }

    public function test_every_point_a_template_names_starts_with_the_slug_of_a_feature_or_is_an_app_page(): void
    {
        $slugs = [];
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $file) {
            $manifest = json_decode((string) file_get_contents($file), true);
            $slugs[(string) ($manifest['slug'] ?? '')] = true;
        }
        $appPages = [];
        foreach (DeclaredLooks::baseItems() as $item) {
            $appPages[explode('.', (string) $item['point'])[0]] = true;
        }
        $bad = [];
        foreach (ThemeTemplates::all() as $template) {
            foreach (array_keys($template['looks']) as $point) {
                $head = explode('.', $point)[0];
                if (! isset($slugs[$head]) && ! isset($appPages[$head])) {
                    $bad[$point] = true;
                }
            }
        }
        $this->assertSame([], array_keys($bad), 'a point starts with the slug of the feature that owns the page (gifts.sheet, never gift.sheet)');
        foreach (ThemeTemplates::all() as $template) {
            foreach (array_keys($template['looks']) as $point) {
                $declaredBy = DeclaredLooks::all()[$point]['feature'] ?? null;
                $head = explode('.', $point)[0];
                if ($declaredBy !== null && isset($slugs[$head]) && ! isset($appPages[$head])) {
                    $this->assertSame($head, $declaredBy, "{$point} is declared by '{$declaredBy}', not by the feature whose slug it starts with");
                }
            }
        }
    }

    /** What every ready-made template picks, page by page, written out: a swap of one look for another that the page declares must not pass. */
    private const TEMPLATE_LOOKS = [
        'classic' => [],
        'naqi' => ['profile.me' => 'header_art', 'voice_rooms.home' => 'sticky_tabs', 'voice_rooms.controls' => 'picture_icons', 'voice_rooms.visitors' => 'pill', 'banners_splash.carousel' => 'compact', 'layout.bottom_bar' => 'icons_only', 'layout.shell' => 'party', 'gifts.sheet' => 'modern', 'gifts.button' => 'picture_icons', 'live.controls' => 'picture_icons', 'live.profile_card' => 'picture_icons', 'themes.palette' => 'naqi', 'voice_rooms.top_bar' => 'naqi', 'voice_rooms.comments' => 'naqi', 'voice_rooms.bottom_bar' => 'naqi'],
        'asri' => ['profile.me' => 'grid', 'voice_rooms.home' => 'header_tabs', 'ranking.board' => 'unified', 'voice_rooms.card' => 'flat', 'voice_rooms.header' => 'bar_games', 'layout.bottom_bar' => 'compact', 'auth.welcome' => 'gradient', 'auth.login' => 'gradient', 'gifts.sheet' => 'modern', 'live.controls' => 'side_tools', 'layout.shell' => 'party', 'live.list' => 'list', 'sheet.scene' => 'asri', 'themes.palette' => 'asri', 'voice_rooms.top_bar' => 'asri', 'voice_rooms.comments' => 'asri', 'voice_rooms.bottom_bar' => 'asri'],
        'zujaji' => ['profile.me' => 'chips', 'voice_rooms.home' => 'chip_filters', 'ranking.board' => 'unified', 'voice_rooms.card' => 'glass', 'voice_rooms.header' => 'slim', 'layout.bottom_bar' => 'floating', 'auth.welcome' => 'gradient', 'auth.login' => 'gradient', 'gifts.sheet' => 'zujaji', 'layout.shell' => 'party', 'live.list' => 'grid', 'themes.palette' => 'zujaji', 'voice_rooms.top_bar' => 'zujaji', 'voice_rooms.comments' => 'zujaji', 'voice_rooms.bottom_bar' => 'zujaji'],
        'mico' => ['profile.me' => 'mico', 'voice_rooms.home' => 'mico', 'ranking.board' => 'unified', 'voice_rooms.card' => 'mico', 'voice_rooms.header' => 'mico', 'layout.bottom_bar' => 'mico', 'layout.shell' => 'audio_social', 'voice_rooms.room_layout' => 'mico', 'sheet.scene' => 'mico', 'themes.palette' => 'mico', 'voice_rooms.top_bar' => 'mico', 'voice_rooms.comments' => 'mico', 'voice_rooms.bottom_bar' => 'mico'],
        // the template made for Nuo Live (its own server only): the pages the themes module declares itself
        'nuo' => ['profile.me' => 'nuo', 'layout.bottom_bar' => 'nuo', 'layout.shell' => 'party', 'ranking.board' => 'naddy', 'themes.palette' => 'nuo', 'themes.mode' => 'light', 'voice_rooms.header_image' => 'header', 'voice_rooms.home' => 'nuo', 'voice_rooms.header' => 'nuo', 'voice_rooms.top_bar' => 'nuo', 'voice_rooms.comments' => 'nuo', 'gifts.sheet' => 'nuo'],
        'snapy' => ['profile.me' => 'snapy', 'layout.bottom_bar' => 'snapy', 'layout.shell' => 'party', 'ranking.board' => 'classic', 'themes.palette' => 'snapy', 'themes.mode' => 'light', 'voice_rooms.home' => 'snapy', 'voice_rooms.card' => 'snapy', 'voice_rooms.header' => 'snapy', 'voice_rooms.top_bar' => 'snapy', 'voice_rooms.comments' => 'snapy', 'voice_rooms.bottom_bar' => 'snapy', 'gifts.sheet' => 'snapy'],
    ];

    public function test_every_template_picks_exactly_the_looks_written_here(): void
    {
        $got = [];
        foreach (ThemeTemplates::all() as $template) {
            $looks = $template['looks'];
            ksort($looks);
            $got[$template['key']] = $looks;
        }
        $want = self::TEMPLATE_LOOKS;
        foreach ($want as $key => $looks) {
            ksort($want[$key]);
        }
        ksort($got);
        ksort($want);
        $this->assertSame($want, $got, 'a template picks a look that is not written here (or a swapped one): change the preset and this list together');
    }

    public function test_every_look_a_template_picks_is_one_the_page_declares(): void
    {
        $looksOf = [];
        $items = DeclaredLooks::baseItems();
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $file) {
            $manifest = json_decode((string) file_get_contents($file), true);
            foreach ((array) ($manifest['slots']['theme_looks'] ?? []) as $item) {
                $items[] = $item;
            }
        }
        foreach ($items as $item) {
            if (is_array($item) && is_string($item['point'] ?? null)) {
                $looksOf[$item['point']] = array_map(static fn ($l): string => (string) ($l['id'] ?? ''), (array) ($item['looks'] ?? []));
            }
        }

        $unknown = [];
        foreach (ThemeTemplates::all() as $template) {
            foreach ($template['looks'] as $point => $look) {
                // a page nobody declares yet is the other test's business (PENDING_PAGES); here a declared page must offer the look picked
                if (isset($looksOf[$point]) && ! in_array($look, $looksOf[$point], true)) {
                    $unknown[] = "{$template['name']}: {$point} = {$look} (offers: " . implode(', ', $looksOf[$point]) . ')';
                }
            }
        }

        $this->assertSame([], $unknown, 'a template picks a look its page does not declare (it would be dropped when the theme is made)');
    }

    public function test_every_ready_made_template_is_well_formed_and_there_are_exactly_the_seven(): void
    {
        $templates = ThemeTemplates::all();
        $keys = array_column($templates, 'key');
        sort($keys);
        $this->assertSame(['asri', 'classic', 'mico', 'naqi', 'nuo', 'snapy', 'zujaji'], $keys);
        foreach ($templates as $t) {
            $this->assertSame(['key', 'name', 'looks'], array_keys($t), 'a template is a name and a look per page, nothing else');
            $this->assertNotSame('', trim($t['name']));
            $this->assertDoesNotMatchRegularExpression('/\d/u', $t['name'], 'a name, never a number');
            foreach ($t['looks'] as $point => $look) {
                $this->assertMatchesRegularExpression(DeclaredLooks::POINT, $point);
                $this->assertMatchesRegularExpression(DeclaredLooks::ID, $look);
            }
        }
    }

    public function test_the_mico_template_picks_the_mico_look_of_every_page_that_declares_one(): void
    {
        $mico = collect(ThemeTemplates::all())->firstWhere('key', 'mico');
        $voiceRooms = json_decode((string) file_get_contents(base_path('Modules/VoiceRooms/feature.json')), true);
        $micoPoints = [];
        foreach ($voiceRooms['slots']['theme_looks'] as $item) {
            if (in_array('mico', array_column($item['looks'], 'id'), true)) {
                $micoPoints[] = $item['point'];
            }
        }
        sort($micoPoints);
        $this->assertSame(['voice_rooms.bottom_bar', 'voice_rooms.card', 'voice_rooms.comments', 'voice_rooms.header', 'voice_rooms.home', 'voice_rooms.room_layout', 'voice_rooms.top_bar'], $micoPoints);
        foreach ($micoPoints as $point) {
            $this->assertSame('mico', $mico['looks'][$point] ?? null, "{$point} declares a mico look: the mico template picks it");
        }
        $entry = collect(DeclaredLooks::baseItems())->firstWhere('point', 'layout.bottom_bar');
        $this->assertSame(['id', 'label'], array_keys(collect($entry['looks'])->firstWhere('id', 'mico')), 'mico is a look like the others: every admin sees it, no client-only mark');
    }
}
