<?php

namespace Modules\VoiceRooms\Tests\Feature\Charisma;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CharismaAppFeatureRowOfficialNameMigrationTest extends TestCase
{
    use DatabaseTransactions;

    private function row(string $slug): object
    {
        return DB::table('app_features')->where('slug', $slug)->first();
    }

    private function plant(string $slug, string $name, string $nameAr, int $status = 1): void
    {
        DB::table('app_features')->where('slug', $slug)->delete();
        DB::table('app_features')->insert(['name' => $name, 'name_ar' => $nameAr, 'slug' => $slug, 'image' => null, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function run_migration(): void
    {
        (require module_path('VoiceRooms', 'Database/Migrations/2026_11_14_120000_set_the_charizma_app_feature_official_name.php'))->up();
    }

    public function test_an_existing_row_is_brought_to_the_official_name_and_its_status_is_kept(): void
    {
        $this->plant('charizma', 'Charizma Feature', 'ميزة الكاريزما', 0);
        $this->plant('zz_other_feature', 'Charizma Feature', 'ميزة الكاريزما');

        $this->run_migration();

        $row = $this->row('charizma');
        $this->assertSame('Charisma', $row->name);
        $this->assertSame('Charisma', $row->name_ar);
        $this->assertSame(0, (int) $row->status);
        $other = $this->row('zz_other_feature');
        $this->assertSame('Charizma Feature', $other->name, 'a row of another slug is never touched');
        $this->assertSame('ميزة الكاريزما', $other->name_ar);
    }

    public function test_a_name_the_admin_set_stays_each_column_on_its_own(): void
    {
        $this->plant('charizma', 'Admin Chose This', 'Charizma Feature');

        $this->run_migration();

        $row = $this->row('charizma');
        $this->assertSame('Admin Chose This', $row->name);
        $this->assertSame('Charisma', $row->name_ar);

        $this->plant('charizma', 'Charizma Feature', 'اسم حرره الأدمن');
        $this->run_migration();
        $row = $this->row('charizma');
        $this->assertSame('Charisma', $row->name);
        $this->assertSame('اسم حرره الأدمن', $row->name_ar);
    }
}
