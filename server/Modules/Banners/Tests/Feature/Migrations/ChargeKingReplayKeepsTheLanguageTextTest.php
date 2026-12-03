<?php

namespace Modules\Banners\Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The replay that folds the split `charge_king` banner type back into `charge_event` reaches the per-language text columns of the
 * legacy `general_roles` rows by a column name built from the language code (no per-language field is named in the code). It must
 * restore every language that still holds the split text, leave one the admin edited, and be safe to run twice.
 */
class ChargeKingReplayKeepsTheLanguageTextTest extends TestCase
{
    private function replay(): object
    {
        return require base_path('Modules/Banners/Database/Replays/2026_09_27_090000_retire_the_charge_king_rank_rewards.php');
    }

    public function test_the_split_text_goes_back_per_language_and_an_edited_one_stays(): void
    {
        if (Schema::hasTable('general_roles')) {
            $this->markTestSkipped('a real general_roles exists here; the replay is exercised on a table this test creates only where there is none');
        }

        Schema::create('general_roles', function ($table) {
            $table->increments('id');
            $table->string('type');
            $table->string('url')->nullable();
            $table->string('desc_en')->nullable();
            $table->string('desc_ar')->nullable();
            $table->string('desc_tr')->nullable();
            $table->timestamps();
        });

        try {
            $this->exercise();
        } finally {
            Schema::dropIfExists('general_roles');
        }
    }

    private function exercise(): void
    {
        DB::table('general_roles')->insert([
            ['type' => 'charge_event', 'url' => '/recharge-bonus-view', 'desc_en' => 'Recharge Bonus', 'desc_ar' => 'نص اتعدّل', 'desc_tr' => 'Yükleme Bonusu'],
            ['type' => 'charge_king', 'url' => '/charge-king-view', 'desc_en' => 'Charge King', 'desc_ar' => 'ملك الشحن', 'desc_tr' => 'Şarj Kralı'],
        ]);

        $this->replay()->up();
        $this->replay()->up();

        $row = DB::table('general_roles')->where('type', 'charge_event')->first();
        $this->assertSame('/charge-king-view', $row->url);
        $this->assertSame('Charge King', $row->desc_en);
        $this->assertSame('Şarj Kralı', $row->desc_tr);
        $this->assertSame('نص اتعدّل', $row->desc_ar, 'a text the admin edited is not overwritten');
        $this->assertFalse(DB::table('general_roles')->where('type', 'charge_king')->exists());
    }
}
