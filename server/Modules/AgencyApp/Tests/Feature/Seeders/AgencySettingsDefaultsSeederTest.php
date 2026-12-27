<?php

namespace Modules\AgencyApp\Tests\Feature\Seeders;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Database\Seeders\AgencySettingsDefaultsSeeder;
use Tests\TestCase;

class AgencySettingsDefaultsSeederTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_fresh_install_gets_a_target_ratio_that_sums_to_100(): void
    {
        DB::table('settings')->whereIn('key', array_keys(AgencySettingsDefaultsSeeder::DEFAULTS))->delete();

        $this->seed(AgencySettingsDefaultsSeeder::class);

        $ratio = DB::table('settings')->whereIn('key', ['diamonds', 'hours', 'days'])->pluck('value')->map(fn ($v) => (int) $v)->sum();
        $this->assertSame(100, $ratio);
        foreach (AgencySettingsDefaultsSeeder::DEFAULTS as $key => $value) {
            $this->assertSame($value, DB::table('settings')->where('key', $key)->value('value'), $key);
        }
    }

    public function test_it_never_overwrites_what_the_owner_set(): void
    {
        DB::table('settings')->where('key', 'diamonds')->delete();
        DB::table('settings')->insert(['key' => 'diamonds', 'value' => '60', 'created_at' => now(), 'updated_at' => now()]);

        $this->seed(AgencySettingsDefaultsSeeder::class);

        $this->assertSame('60', DB::table('settings')->where('key', 'diamonds')->value('value'));
    }
}
