<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Admin\Support\PanelSlots;
use App\Features\AppIconsSpec;
use App\Models\Admin;
use App\Support\AppIconFile;
use App\Support\AppIcons;
use App\Support\AppIconsContract;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Settings > App icons: what an admin may upload in place of an icon of the app, what the app is told about it, and what is refused. The bottom bar's
 * icons (base.nav.slot_N.active / .inactive) stand for every icon here: a feature's are declared the same way (slots.app_icons) and stored by the same code.
 */
class AppIconsTest extends TestCase
{
    use DatabaseTransactions, IsolatesAppSettingsFile, ProvisionsAdminRbac;

    private const KEY = 'base.nav.slot_1.active';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->backupAppSettingsFiles((string) json_encode(['colors_updated_at' => 1793280987, 'icons_updated_at' => 1793280987]));
        Cache::flush();
        PanelSlots::register('default_screen.option', 'icons_test', 'icons_test', ['label' => 'First tab', 'enabled' => fn () => true, 'nav_tab' => 1]);
        AppIcons::flush();
    }

    protected function tearDown(): void
    {
        PanelSlots::forget('default_screen.option', 'icons_test');
        AppIcons::flush();
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    private function admin(): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-icons-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private static function png(int $w = 192, int $h = 192): string
    {
        $im = imagecreatetruecolor($w, $h);
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
    }

    private static function webp(int $w = 192, int $h = 192): string
    {
        $im = imagecreatetruecolor($w, $h);
        ob_start();
        imagewebp($im);

        return (string) ob_get_clean();
    }

    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24"><path d="M2 2h20v20H2z" fill="#000"/></svg>';

    private function upload(string $bytes, string $name = 'icon.png', string $mime = 'image/png'): \Illuminate\Testing\TestResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'icn');
        file_put_contents($path, $bytes);
        $file = new UploadedFile($path, $name, $mime, null, true);

        return $this->actingAs($this->admin(), 'admin')->post('/admin/app-icons/update', ['icons' => [self::KEY => $file]]);
    }

    private function settingsAnswer(): array
    {
        // the route sits behind sign-in, which is not what is tested here: the controller behind it
        return app(\App\Http\Controllers\VersionController::class)->settings()->getData(true)['data'];
    }

    // ── what is taken ───────────────────────────────────────────────────────────

    public function test_a_png_is_kept_and_the_app_is_told_its_link_and_the_version(): void
    {
        $before = AppIcons::version();
        $this->upload(self::png())->assertRedirect();

        $row = DB::table('app_icons')->where('key', self::KEY)->first();
        $this->assertNotNull($row);
        $this->assertSame('base', $row->feature);
        $this->assertSame('image/png', $row->mime);
        $this->assertSame(192, (int) $row->width);
        $this->assertTrue(Storage::disk(\App\Services\Media\MediaFileService::webDisk())->exists($row->path));

        $answer = $this->settingsAnswer();
        $url = $answer['app_icons'][self::KEY];
        $this->assertMatchesRegularExpression('#^https?://.+\.png\?v=\d+$#', $url, 'an absolute link that ends with the real extension, then ?v=');
        $this->assertSame(1, count($answer['app_icons']), 'the uploads only: the bundled pictures are not listed');
        $this->assertGreaterThan($before, $answer['icons_version']);
    }

    public function test_the_icons_are_an_empty_object_when_nothing_was_uploaded(): void
    {
        $raw = app(\App\Http\Controllers\VersionController::class)->settings()->getContent();
        $this->assertStringContainsString('"app_icons":{}', (string) $raw, 'an object, not []: the app tells {} (clear) from a missing field (an old server)');
    }

    public function test_a_phone_with_an_older_icons_version_is_told_by_app_check_and_one_with_the_current_is_not(): void
    {
        $this->upload(self::png())->assertRedirect();
        $now = AppIcons::version();
        $this->app['auth']->forgetGuards();
        $stale = $this->postJson('api/config/app-check', ['icons_time' => $now - 5, 'OS' => 'Android', 'version' => 50, 'version_name' => '1.0.50'])->assertOk()->json('cache_update.icons');
        $current = $this->postJson('api/config/app-check', ['icons_time' => $now, 'OS' => 'Android', 'version' => 50, 'version_name' => '1.0.50'])->assertOk()->json('cache_update.icons');

        $this->assertTrue($stale);
        $this->assertFalse($current);
    }

    public function test_a_webp_is_taken_and_a_second_upload_replaces_the_file(): void
    {
        $this->upload(self::png())->assertRedirect();
        $first = DB::table('app_icons')->where('key', self::KEY)->value('path');
        $this->upload(self::webp(), 'icon.webp', 'image/webp')->assertRedirect();

        $this->assertSame(1, DB::table('app_icons')->where('key', self::KEY)->count());
        $second = DB::table('app_icons')->where('key', self::KEY)->value('path');
        $this->assertNotSame($first, $second);
        $this->assertFalse(Storage::disk(\App\Services\Media\MediaFileService::webDisk())->exists($first), 'the replaced file does not stay');
    }

    public function test_use_the_default_removes_the_row_and_the_file_and_moves_the_version(): void
    {
        $this->upload(self::png())->assertRedirect();
        $path = DB::table('app_icons')->where('key', self::KEY)->value('path');
        $version = AppIcons::version();

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin(), 'admin')->post('/admin/app-icons/reset', ['key' => self::KEY])->assertRedirect();

        $this->assertSame(0, DB::table('app_icons')->where('key', self::KEY)->count());
        $this->assertFalse(Storage::disk(\App\Services\Media\MediaFileService::webDisk())->exists($path));
        $this->assertGreaterThan($version, AppIcons::version());
        $this->assertSame([], $this->settingsAnswer()['app_icons']);
    }

    // ── what is refused ─────────────────────────────────────────────────────────

    public function test_a_key_no_icon_carries_stores_nothing(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'icn');
        file_put_contents($path, self::png());
        $this->actingAs($this->admin(), 'admin')->post('/admin/app-icons/update', ['icons' => ['base.nav.slot_1.nonsense' => new UploadedFile($path, 'a.png', 'image/png', null, true), 'evil.menu.icon' => new UploadedFile($path, 'a.png', 'image/png', null, true)]])->assertRedirect();
        $this->actingAs($this->admin(), 'admin')->post('/admin/app-icons/reset', ['key' => 'evil.menu.icon'])->assertNotFound();

        $this->assertSame(0, DB::table('app_icons')->count());
    }

    public function test_an_icon_of_a_tab_that_no_feature_put_in_the_bar_cannot_be_written(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'icn');
        file_put_contents($path, self::png());
        $this->actingAs($this->admin(), 'admin')->post('/admin/app-icons/update', ['icons' => ['base.nav.slot_6.active' => new UploadedFile($path, 'a.png', 'image/png', null, true)]])->assertRedirect();

        $this->assertSame(0, DB::table('app_icons')->count());
    }

    public static function badUploads(): array
    {
        return [
            'not square' => [fn () => self::png(192, 96)],
            'a program with a png name' => [fn () => "MZ\x90\x00\x03\x00\x00\x00" . str_repeat('A', 400)],
            'an svg where only png and webp are taken' => [fn () => self::SVG],
            'a file over the limit' => [fn () => self::png() . str_repeat("\0", 70 * 1024)],
        ];
    }

    #[DataProvider('badUploads')]
    public function test_a_file_that_is_not_a_square_png_or_webp_within_the_limits_is_refused_whatever_its_name_says(\Closure $bytes): void
    {
        $this->upload($bytes(), 'icon.png', 'image/png')->assertRedirect();

        $this->assertSame(0, DB::table('app_icons')->count());
    }
    // ── what hides behind a good-looking file ───────────────────────────────────

    private static function pngChunk(string $type, string $data): string
    {
        return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    }

    private function storedBytes(): ?string
    {
        $path = DB::table('app_icons')->where('key', self::KEY)->value('path');

        return $path ? Storage::disk(\App\Services\Media\MediaFileService::webDisk())->get($path) : null;
    }

    public function test_what_follows_the_end_of_a_png_is_not_kept(): void
    {
        $png = self::png();
        $this->upload($png . "<?php system(\$_GET['c']); ?>", 'x.php.png')->assertRedirect();

        $stored = $this->storedBytes();
        $this->assertNotNull($stored, 'the picture itself is kept');
        $this->assertStringNotContainsString('<?php', $stored);
        $this->assertSame($png, $stored);
    }

    public function test_an_animated_png_is_refused_wherever_its_control_chunk_sits(): void
    {
        $png = self::png();
        $text = self::pngChunk('tEXt', 'Comment' . "\0" . str_repeat('A', 700));
        $apng = substr($png, 0, 33) . $text . self::pngChunk('acTL', pack('NN', 2, 0)) . substr($png, 33);

        $this->upload($apng)->assertRedirect();

        $this->assertSame(0, DB::table('app_icons')->count());
    }

    public static function animatedWebps(): array
    {
        $vp8x = fn (string $flags) => 'VP8X' . pack('V', 10) . $flags . "\0\0\0" . "\xBF\0\0" . "\xBF\0\0";
        $riff = fn (string $body) => 'RIFF' . pack('V', 4 + strlen($body)) . 'WEBP' . $body;
        $pad = 'JUNK' . pack('V', 100) . str_repeat("\0", 100);

        return [
            'an ANIM chunk after a long chunk' => [$riff($vp8x("\x02") . $pad . 'ANIM' . pack('V', 6) . "\0\0\0\0\0\0")],
            'the animation flag of VP8X alone' => [$riff($vp8x("\x02") . $pad)],
            'an ANMF frame chunk' => [$riff($vp8x("\x00") . $pad . 'ANMF' . pack('V', 4) . "\0\0\0\0")],
        ];
    }

    #[DataProvider('animatedWebps')]
    public function test_an_animated_webp_is_refused_wherever_its_marker_sits(string $webp): void
    {
        $this->upload($webp, 'icon.webp', 'image/webp')->assertRedirect();

        $this->assertSame(0, DB::table('app_icons')->count());
    }

    public function test_what_follows_a_webp_is_not_kept(): void
    {
        $webp = self::webp();
        $this->upload($webp . '<?php echo 1; ?>', 'icon.webp', 'image/webp')->assertRedirect();

        $this->assertSame($webp, $this->storedBytes());
    }

    public static function hugeSvgs(): array
    {
        $svg = fn (string $w, string $h) => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="' . $w . '" height="' . $h . '"><path d="M0 0h24v24H0z"/></svg>';

        return ['an exponent' => [$svg('1e12', '1e12')], 'a long number' => [$svg('99999999', '99999999')], 'just over the cap' => [$svg('4097', '4097')]];
    }

    /** the judging is by AppIconFile, before anything is written: a stated size is bounded, a plain one still passes */
    #[DataProvider('hugeSvgs')]
    public function test_an_svg_that_states_a_huge_size_is_refused(string $svg): void
    {
        $this->expectException(\InvalidArgumentException::class);
        AppIconFile::inspect($svg, ['svg'], 24);
    }

    public function test_an_svg_of_a_plain_size_passes_the_same_judging(): void
    {
        $this->assertSame(24, AppIconFile::inspect(self::SVG, ['svg'], 24)['width']);
    }

    public function test_the_name_of_an_unknown_key_is_escaped_in_the_message(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'icn');
        file_put_contents($path, self::png());
        $evil = '<img src=x onerror=alert(1)>';
        $this->actingAs($this->admin(), 'admin')->post('/admin/app-icons/update', ['icons' => [$evil => new UploadedFile($path, 'a.png', 'image/png', null, true)]])->assertRedirect();

        $message = (string) json_encode(session('toastr')?->all());
        $this->assertStringContainsString('not saved', $message);
        $this->assertStringNotContainsString('<img', $message);
    }

    // ── who may write ───────────────────────────────────────────────────────────

    public static function writes(): array
    {
        return ['update' => ['update'], 'reset' => ['reset']];
    }

    /** the controller itself: the denied page of the panel ends the process inside a request, which a test cannot survive */
    #[DataProvider('writes')]
    public function test_an_admin_without_the_settings_permission_writes_nothing_and_the_version_stays(string $action): void
    {
        $this->upload(self::png())->assertRedirect();
        $this->app['auth']->forgetGuards();
        $version = AppIcons::version();
        $rows = DB::table('app_icons')->count();

        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-viewer-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $slug = 'viewer-' . uniqid();
        $roleId = (int) DB::table('admin_roles')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->actingAs(Admin::findOrFail($id), 'admin');

        $path = tempnam(sys_get_temp_dir(), 'icn');
        file_put_contents($path, self::png());
        $files = $action === 'update' ? ['icons' => [self::KEY => new UploadedFile($path, 'a.png', 'image/png', null, true)]] : [];
        $request = \Illuminate\Http\Request::create('/admin/app-icons/' . $action, 'POST', $action === 'reset' ? ['key' => self::KEY] : [], [], $files);
        try {
            app(\App\Http\Controllers\AppIconsController::class)->{$action}($request);
            $this->fail('the controller let an admin without edit-settings through');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertSame($rows, DB::table('app_icons')->count());
        $this->assertSame($version, AppIcons::version());
    }

    // ── the bottom bar: the old answer is still served ──────────────────────────

    public function test_the_colours_answer_still_lists_the_bar_for_the_builds_that_read_it_from_there(): void
    {
        $this->upload(self::png())->assertRedirect();

        $this->app['auth']->forgetGuards();
        $icons = $this->getJson('/api/colors')->assertOk()->json('data.nav_icons');

        $this->assertCount(7, $icons);
        $this->assertStringContainsString('.png', $icons[0]['active']);
        $this->assertSame('', $icons[0]['inactive']);
    }

    public function test_the_migration_copies_the_old_bar_uploads_and_is_idempotent(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'nav_icon_active_2'], ['value' => 'images/' . str_repeat('c', 32) . '.png', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('settings')->updateOrInsert(['key' => 'nav_icon_3'], ['value' => 'images/' . str_repeat('d', 32) . '.webp', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('app_icons')->delete();
        $migration = require base_path('database/migrations/2026_11_12_000200_app_icons_take_the_bottom_bar_uploads.php');

        $migration->up();
        $migration->up();

        $this->assertSame('images/' . str_repeat('c', 32) . '.png', DB::table('app_icons')->where('key', 'base.nav.slot_2.active')->value('path'));
        $this->assertNull(DB::table('app_icons')->where('key', 'base.nav.slot_2.inactive')->value('path'), 'a state with no upload of its own and no single icon stays empty');
        $this->assertSame(2, DB::table('app_icons')->whereIn('key', ['base.nav.slot_3.active', 'base.nav.slot_3.inactive'])->count(), 'the old single icon stands for both states');
        $this->assertSame(3, DB::table('app_icons')->count());
    }

    // ── what a feature may declare ──────────────────────────────────────────────

    private static function item(array $over = []): array
    {
        return $over + ['key' => 'vip.menu.icon', 'label_key' => 'vip::app_icons.menu_icon', 'surface' => 'menu', 'tint' => 'none', 'formats' => ['webp', 'png']];
    }

    public function test_a_manifest_with_app_icons_is_valid_for_the_validator_and_one_with_a_bad_item_is_not(): void
    {
        $manifest = fn (array $icons) => ['contract' => '2.1', 'slug' => 'vip', 'kind' => 'feature', 'version' => '1.0.0', 'name' => ['key' => 'vip::feature.name'], 'description' => ['key' => 'vip::feature.description'], 'slots' => ['app_icons' => $icons]];

        $good = (new \App\Features\FeatureValidator(null, null, false))->validate($manifest([self::item()]));
        $bad = (new \App\Features\FeatureValidator(null, null, false))->validate($manifest([self::item(['key' => 'wallet.menu.icon'])]));

        $this->assertSame([], array_values(array_filter($good, fn ($v) => $v['code'] === 'app_icons' || $v['code'] === 'unknown_slot')));
        $this->assertNotSame([], array_values(array_filter($bad, fn ($v) => $v['code'] === 'app_icons')));
    }

    // ── the ratchet and the contract ────────────────────────────────────────────

    #[\PHPUnit\Framework\Attributes\Group('monorepo')]
    public function test_the_number_of_icons_the_features_declare_never_goes_down(): void
    {
        $count = 0;
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $file) {
            $count += count((array) (json_decode((string) file_get_contents($file), true)['slots']['app_icons'] ?? []));
        }
        $floor = (int) json_decode((string) file_get_contents(base_path('tests/Fixtures/app-icons-floor.json')), true)['declared'];

        $this->assertGreaterThanOrEqual($floor, $count, 'an icon that was declared is not removed: raise tests/Fixtures/app-icons-floor.json when features declare more');
    }

    #[\PHPUnit\Framework\Attributes\Group('monorepo')]
    public function test_the_contract_file_is_what_the_manifests_say(): void
    {
        $this->assertSame(
            AppIconsContract::render(AppIconsContract::build(base_path())),
            str_replace("\r\n", "\n", (string) file_get_contents(base_path(AppIconsContract::FILE))),
            'run php tools/app-icons-contract.php and commit docs/app-icons.json'
        );
    }

    public function test_the_page_draws_for_an_administrator_and_lists_the_tab(): void
    {
        $this->actingAs($this->admin(), 'admin')->get('/admin/settings?tab=appIconsSettings')->assertOk()->assertSee('appIconsSettings', false);
    }

    // ── icons with a ratio and rows (the frames of a ranking) ──────────────────

    private const WEALTH = 'vip.rank.frame_wealth';

    private const CHARM = 'vip.rank.frame_charm';

    private const PLAIN = 'vip.menu.icon';

    /** declares three icons the way a feature would: two in the row "wealth/charm" (ratio 3:1, 300..1500 wide, 192 KB) and one plain square */
    private function declareFrames(): void
    {
        $base = ['feature' => 'vip', 'surface' => 'rank', 'tint' => 'none', 'formats' => ['png', 'webp'], 'default' => null, 'asset' => null, 'rtl_flip' => false, 'group' => null,
            'size' => 192, 'max_kb' => 64, 'ratio' => null, 'min_width' => null, 'max_width' => null, 'row' => null];
        $entries = [
            self::CHARM => ['key' => self::CHARM, 'label' => 'Charm frame', 'order' => 2, 'row' => 'vip::app_icons.row_ranking', 'ratio' => [3, 1], 'min_width' => 300, 'max_width' => 1500, 'max_kb' => 192, 'size' => 900] + $base,
            self::PLAIN => ['key' => self::PLAIN, 'label' => 'Menu', 'surface' => 'menu', 'order' => 5] + $base,
            self::WEALTH => ['key' => self::WEALTH, 'label' => 'Wealth frame', 'order' => 1, 'row' => 'vip::app_icons.row_ranking', 'ratio' => [3, 1], 'min_width' => 300, 'max_width' => 1500, 'max_kb' => 192, 'size' => 900] + $base,
        ];
        $declared = new \ReflectionProperty(AppIcons::class, 'declared');
        $declared->setValue(null, array_merge(AppIcons::declared(), $entries));
    }

    private function uploadTo(string $key, string $bytes): void
    {
        $path = tempnam(sys_get_temp_dir(), 'icn');
        file_put_contents($path, $bytes);
        $this->actingAs($this->admin(), 'admin')->post('/admin/app-icons/update', ['icons' => [$key => new UploadedFile($path, 'frame.png', 'image/png', null, true)]])->assertRedirect();
    }

    public function test_a_ratio_icon_keeps_a_1500_wide_3_to_1_picture_which_a_square_icon_would_refuse(): void
    {
        $this->declareFrames();
        $this->uploadTo(self::WEALTH, self::png(1500, 500));

        $row = DB::table('app_icons')->where('key', self::WEALTH)->first();
        $this->assertNotNull($row);
        $this->assertSame([1500, 500], [(int) $row->width, (int) $row->height]);
        $this->assertArrayHasKey(self::WEALTH, $this->settingsAnswer()['app_icons']);
    }

    public function test_a_square_is_refused_by_a_ratio_icon_with_the_ratio_line_and_nothing_is_stored(): void
    {
        $this->declareFrames();
        $this->uploadTo(self::WEALTH, self::png(600, 600));

        $this->assertSame(0, DB::table('app_icons')->count());
        $message = (string) json_encode(session('toastr')?->all(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('The ratio is wrong: 3:1 is required', $message);
    }

    public function test_a_too_narrow_picture_of_the_right_ratio_is_refused_with_the_width_line(): void
    {
        $this->declareFrames();
        $this->uploadTo(self::WEALTH, self::png(150, 50));

        $this->assertSame(0, DB::table('app_icons')->count());
        $this->assertStringContainsString('from 300 to 1500 pixels wide', (string) json_encode(session('toastr')?->all()));
    }

    public function test_the_plain_icon_beside_them_still_wants_its_square(): void
    {
        $this->declareFrames();
        $this->uploadTo(self::PLAIN, self::png(600, 200));
        $this->assertSame(0, DB::table('app_icons')->count());

        $this->uploadTo(self::PLAIN, self::png(192, 192));
        $this->assertSame(1, DB::table('app_icons')->where('key', self::PLAIN)->count());
    }

    public function test_the_icons_of_one_row_are_one_section_in_order_and_the_plain_one_is_its_own(): void
    {
        $this->declareFrames();
        $block = collect(AppIcons::groups())->first(fn ($g) => in_array(self::PLAIN, array_column($g['icons'], 'key'), true));

        $this->assertNotNull($block);
        $sections = collect($block['sections'])->filter(fn ($sec) => array_intersect(array_column($sec['icons'], 'key'), [self::WEALTH, self::CHARM, self::PLAIN]) !== [])->values();
        $this->assertCount(2, $sections);
        $row = $sections->firstWhere('row', 'vip::app_icons.row_ranking');
        $this->assertSame([self::WEALTH, self::CHARM], array_column($row['icons'], 'key'), 'the order of the icons decides');
        $this->assertNull($sections->firstWhere('row', null)['title']);
    }

    public function test_the_page_draws_the_row_title_and_a_slot_with_its_own_label_for_each_icon_of_the_row(): void
    {
        $this->declareFrames();
        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/settings?tab=appIconsSettings')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'data-icons-row="vip::app_icons.row_ranking"'));
        $this->assertStringContainsString('name="icons[' . self::WEALTH . ']"', $html);
        $this->assertStringContainsString('name="icons[' . self::CHARM . ']"', $html);
        $this->assertStringContainsString('3:1 picture, 300 to 1500 pixels wide, up to 192 KB', $html);
        $this->assertLessThan(strpos($html, 'name="icons[' . self::CHARM . ']"'), strpos($html, 'name="icons[' . self::WEALTH . ']"'));
    }

    public function test_the_use_the_default_button_is_per_slot_of_a_row(): void
    {
        $this->declareFrames();
        $this->uploadTo(self::WEALTH, self::png(600, 200));
        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/settings?tab=appIconsSettings')->assertOk()->getContent();

        $this->assertStringContainsString('id="icon-reset-' . md5(self::WEALTH) . '"', $html);
        $this->assertStringNotContainsString('id="icon-reset-' . md5(self::CHARM) . '"', $html, 'the second slot has no upload to reset');
    }

    public function test_a_hidden_in_base_icon_is_stored_and_told_to_the_app_but_not_listed_on_the_base_page(): void
    {
        $this->declareFrames();
        $declared = new \ReflectionProperty(AppIcons::class, 'declared');
        $all = $declared->getValue();
        $all[self::WEALTH]['hidden_in_base'] = true;
        $declared->setValue(null, $all);

        AppIcons::store(self::WEALTH, $this->fileOf(self::png(600, 200)));
        $this->assertSame(1, DB::table('app_icons')->where('key', self::WEALTH)->count(), 'it is stored');
        $this->assertArrayHasKey(self::WEALTH, $this->settingsAnswer()['app_icons'], 'the app is told');
        $this->assertContains(self::WEALTH, array_keys(AppIcons::declared()));

        $listed = array_merge(...array_map(fn ($g) => array_column($g['icons'], 'key'), AppIcons::groups()));
        $this->assertNotContains(self::WEALTH, $listed);
        $this->assertContains(self::CHARM, $listed, 'its neighbour that is not hidden stays');
        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/settings?tab=appIconsSettings')->assertOk()->getContent();
        $this->assertStringNotContainsString('name="icons[' . self::WEALTH . ']"', $html);
        $this->assertStringContainsString('name="icons[' . self::CHARM . ']"', $html);
    }

    public function test_a_hidden_in_base_icon_can_still_be_reset(): void
    {
        $this->declareFrames();
        $declared = new \ReflectionProperty(AppIcons::class, 'declared');
        $all = $declared->getValue();
        $all[self::WEALTH]['hidden_in_base'] = true;
        $declared->setValue(null, $all);
        AppIcons::store(self::WEALTH, $this->fileOf(self::png(600, 200)));

        AppIcons::reset(self::WEALTH);

        $this->assertSame(0, DB::table('app_icons')->count());
    }

    // ── an icon hidden in the base is the owner feature's to write, not the settings page's ──

    private function fileOf(string $bytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'icn');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, 'frame.png', 'image/png', null, true);
    }

    private function settingsOnlyAdmin(): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-settings-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $slug = 'settings-only-' . uniqid();
        $roleId = (int) DB::table('admin_roles')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->where('slug', 'edit-settings')->value('id')
            ?? DB::table('admin_permissions')->insertGetId(['name' => 'Edit settings', 'slug' => 'edit-settings', 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function hideWealth(): void
    {
        $this->declareFrames();
        $declared = new \ReflectionProperty(AppIcons::class, 'declared');
        $all = $declared->getValue();
        $all[self::WEALTH]['hidden_in_base'] = true;
        $declared->setValue(null, $all);
    }

    /** the controller itself (a denied page of the panel ends the process in a request): the admin holds edit-settings and nothing else */
    private function callAs(Admin $admin, string $action, array $input, array $files = []): void
    {
        $this->actingAs($admin, 'admin');
        $request = \Illuminate\Http\Request::create('/admin/app-icons/' . $action, 'POST', $input, [], $files);
        app(\App\Http\Controllers\AppIconsController::class)->{$action}($request);
    }

    public function test_a_holder_of_edit_settings_only_cannot_store_an_icon_hidden_in_base_but_stores_a_plain_one(): void
    {
        $this->hideWealth();
        $admin = $this->settingsOnlyAdmin();
        $version = AppIcons::version();

        $this->callAs($admin, 'update', [], ['icons' => [self::WEALTH => $this->fileOf(self::png(600, 200))]]);
        $this->assertSame(0, DB::table('app_icons')->count(), 'the hidden icon was not written');
        $this->assertSame($version, AppIcons::version());
        $this->assertStringContainsString('This icon is set from the page of its feature', (string) json_encode(session('toastr')?->all()));

        $this->callAs($admin, 'update', [], ['icons' => [self::PLAIN => $this->fileOf(self::png(192, 192))]]);
        $this->assertSame(1, DB::table('app_icons')->where('key', self::PLAIN)->count(), 'a plain icon passes');
    }

    public function test_one_form_naming_a_hidden_and_a_plain_icon_keeps_the_plain_one_only(): void
    {
        $this->hideWealth();

        $this->callAs($this->settingsOnlyAdmin(), 'update', [], ['icons' => [self::WEALTH => $this->fileOf(self::png(600, 200)), self::PLAIN => $this->fileOf(self::png(192, 192))]]);

        $this->assertSame([self::PLAIN], DB::table('app_icons')->pluck('key')->all());
    }

    public function test_a_holder_of_edit_settings_only_cannot_reset_an_icon_hidden_in_base_but_resets_a_plain_one(): void
    {
        $this->hideWealth();
        AppIcons::store(self::WEALTH, $this->fileOf(self::png(600, 200)));
        AppIcons::store(self::PLAIN, $this->fileOf(self::png(192, 192)));
        $admin = $this->settingsOnlyAdmin();

        try {
            $this->callAs($admin, 'reset', ['key' => self::WEALTH]);
            $this->fail('the reset of a hidden icon went through');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertSame(1, DB::table('app_icons')->where('key', self::WEALTH)->count(), 'the hidden icon stays');

        $this->callAs($admin, 'reset', ['key' => self::PLAIN]);
        $this->assertSame(0, DB::table('app_icons')->where('key', self::PLAIN)->count());
    }
}
