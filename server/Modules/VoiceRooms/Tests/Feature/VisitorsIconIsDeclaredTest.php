<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Models\Admin;
use App\Support\AppIcons;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The visitors icon of a room card is an icon the admin may swap (Settings > App icons): the feature declares it with a label and the default
 * picture the panel shows, the panel takes an upload under that key, and the app is told the link. The app asks for the same key
 * (`visitorsIconKey` in features/room/presentation/room_card/visitors_count.dart).
 */
final class VisitorsIconIsDeclaredTest extends TestCase
{
    use DatabaseTransactions, IsolatesAppSettingsFile, ProvisionsAdminRbac;

    private const KEY = 'voice_rooms.card.visitors';

    protected function setUp(): void
    {
        parent::setUp();
        // the disk of this process only: the real one is shared by the test processes the CI runs side by side
        Storage::fake(\App\Services\Media\MediaFileService::webDisk());
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->backupAppSettingsFiles((string) json_encode(['colors_updated_at' => 1793280987, 'icons_updated_at' => 1793280987]));
        Cache::flush();
        PanelSlots::register('default_screen.option', 'visitors_icon_test', 'visitors_icon_test', ['label' => 'First tab', 'enabled' => fn () => true, 'nav_tab' => 1]);
        AppIcons::flush();
    }

    protected function tearDown(): void
    {
        PanelSlots::forget('default_screen.option', 'visitors_icon_test');
        AppIcons::flush();
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    private function admin(): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-visitors-icon-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    public function test_the_key_is_declared_by_the_rooms_with_a_label_and_a_default_picture(): void
    {
        $entry = AppIcons::entry(self::KEY);

        $this->assertNotNull($entry, self::KEY . ' is not declared');
        $this->assertSame('voice_rooms', $entry['feature']);
        $this->assertSame('card', $entry['surface']);
        $this->assertSame('none', $entry['tint']);
        $this->assertSame('Visitors icon (room card)', $entry['label']);
        $this->assertSame('app-icons/voice_rooms/visitors.webp', $entry['default']);
        $this->assertArrayHasKey(self::KEY, AppIcons::declared(), 'the panel lists it');
    }

    public function test_the_default_file_ships_with_the_feature_as_a_square_webp(): void
    {
        $file = module_path('VoiceRooms', 'Resources/public/app-icons/voice_rooms/visitors.webp');

        $this->assertFileExists($file);
        [$w, $h] = getimagesize($file);
        $this->assertSame(192, $w);
        $this->assertSame(192, $h);
        $this->assertLessThanOrEqual(64 * 1024, filesize($file));
    }

    public function test_the_label_is_translated_in_arabic(): void
    {
        $this->assertSame('أيقونة الزوار (بطاقة الغرفة)', trans('voice_rooms::app_icons.card_visitors', [], 'ar'));
    }

    public function test_an_upload_under_the_key_is_kept_and_the_app_is_told_the_link(): void
    {
        $im = imagecreatetruecolor(192, 192);
        $path = tempnam(sys_get_temp_dir(), 'vis');
        imagepng($im, $path);
        $file = new UploadedFile($path, 'v.png', 'image/png', null, true);

        $this->actingAs($this->admin(), 'admin')->post('/admin/app-icons/update', ['icons' => [self::KEY => $file]])->assertRedirect();

        $row = DB::table('app_icons')->where('key', self::KEY)->first();
        $this->assertNotNull($row);
        $this->assertSame('voice_rooms', $row->feature);
        $answer = app(\App\Http\Controllers\VersionController::class)->settings()->getData(true)['data'];
        $this->assertMatchesRegularExpression('#^https?://.+\.png\?v=\d+$#', $answer['app_icons'][self::KEY]);
    }
}
