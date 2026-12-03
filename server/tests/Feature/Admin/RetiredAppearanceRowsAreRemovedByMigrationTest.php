<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RetiredAppearanceRowsAreRemovedByMigrationTest extends TestCase
{
    use DatabaseTransactions;

    private const OWN = 'images/0123456789abcdef0123456789abcdef.jpg';
    private const SHARED = 'images/fedcba9876543210fedcba9876543210.png';

    private function migrate(): void
    {
        $file = glob(database_path('migrations/*_remove_the_retired_appearance_settings.php'))[0];
        (require $file)->up();
    }

    private function row(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function has(string $key): bool
    {
        return DB::table('settings')->where('key', $key)->exists();
    }

    public function test_the_retired_rows_and_their_pictures_go_and_the_live_ones_stay(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put(self::OWN, 'x');
        Storage::disk('public')->put(self::SHARED, 'x');
        Storage::disk('public')->put('images/keep.jpg', 'x');
        // real files a hand-typed path points at: only a name this server's uploader gave is ever deleted
        Storage::disk('public')->put('images/not-an-upload-name.jpg', 'x');
        Storage::disk('public')->put('backgrounds/' . basename(self::OWN), 'x');

        foreach (['app_palette' => 'violet_night', 'brand_primary' => '#112233', 'brand_background' => '#223344', 'brand_card' => '#334455',
            'brand_header_bg' => '#445566', 'brand_nav_bg' => '#556677', 'brand_ink' => '#667788', 'brand_border' => '#778899',
            'brand_background_type' => 'image', 'brand_background_image' => self::SHARED, 'brand_image' => self::SHARED,
            'palette_primary' => '#ABCDEF', 'primary_color' => '#111111', 'some_feature_note' => 'brand_region_body is a name only'] as $key => $value) {
            $this->row($key, $value);
        }
        $this->row('brand_region_body', json_encode(['type' => 'image', 'image' => self::OWN, 'colors' => []]));
        $this->row('brand_region_header', json_encode(['type' => 'image', 'image' => '../../.env']));
        $this->row('brand_region_extra1', json_encode(['type' => 'image', 'image' => 'images/not-an-upload-name.jpg']));
        $this->row('brand_region_extra2', json_encode(['type' => 'image', 'image' => 'backgrounds/' . basename(self::OWN)]));
        $this->row('brand_region_nav', json_encode(['type' => 'image', 'image' => self::SHARED]));
        $this->row('feature_row_holding_a_shared_path', 'x ' . self::SHARED);

        $this->migrate();

        foreach (['app_palette', 'brand_primary', 'brand_background', 'brand_card', 'brand_header_bg', 'brand_nav_bg', 'brand_ink', 'brand_border',
            'brand_background_type', 'brand_background_image', 'brand_image', 'brand_region_body', 'brand_region_header', 'brand_region_nav'] as $gone) {
            $this->assertFalse($this->has($gone), $gone);
        }
        foreach (['palette_primary', 'primary_color', 'some_feature_note', 'feature_row_holding_a_shared_path'] as $kept) {
            $this->assertTrue($this->has($kept), $kept);
        }

        Storage::disk('public')->assertMissing(self::OWN);
        Storage::disk('public')->assertExists(self::SHARED);
        Storage::disk('public')->assertExists('images/keep.jpg');
        Storage::disk('public')->assertExists('images/not-an-upload-name.jpg');
        Storage::disk('public')->assertExists('backgrounds/' . basename(self::OWN));
    }

    public function test_a_picture_an_admin_uses_as_an_avatar_is_not_deleted(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put(self::OWN, 'x');
        $this->row('brand_region_body', json_encode(['type' => 'image', 'image' => self::OWN]));
        DB::table('admin_users')->insert(['email' => 'qa-avatar-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 'avatar' => self::OWN, 'created_at' => now(), 'updated_at' => now()]);

        $this->migrate();

        $this->assertFalse($this->has('brand_region_body'));
        Storage::disk('public')->assertExists(self::OWN);
    }
}
