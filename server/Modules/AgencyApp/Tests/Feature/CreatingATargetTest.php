<?php

namespace Modules\AgencyApp\Tests\Feature;

use Modules\AgencyApp\Entities\TargetGeneration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Creating a target threw a 500 for a week and the panel showed nothing useful.
 *
 * The form stopped sending `moment` and `reel` on 2026-09-07 when reels and
 * moments were pulled out of salary tiers, but the columns stayed NOT NULL with
 * no default — so the INSERT failed on two columns nobody was writing any more.
 *
 * This test inserts the way the form does: the columns the form actually posts,
 * and nothing else. It fails against the old schema and passes against the new.
 */
class CreatingATargetTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Exactly what the target form posts today — no `moment`, no `reel`.
     * `level` is not posted by the generation path: startNew numbers it.
     */
    private const FORM_FIELDS = [
        'diamonds' => 100000,
        'usd' => 80,
        'agency_share' => 10,
        'db_percentage' => 5,
        'hours' => 0,
        'days' => 0,
        'app_profit_percentage' => 5,
    ];

    public function test_a_target_can_be_created_with_only_the_fields_the_form_sends(): void
    {
        TargetGeneration::startNew([self::FORM_FIELDS], now());

        $this->assertDatabaseHas('targets', ['level' => 1, 'diamonds' => 100000]);
    }

    public function test_the_vestigial_columns_no_longer_block_an_insert(): void
    {
        foreach (['moment', 'reel'] as $column) {
            if (!Schema::hasColumn('targets', $column)) {
                // A fresh install may not carry the 2023 columns at all; nothing
                // to guard then.
                continue;
            }

            $info = collect(DB::select('SHOW COLUMNS FROM targets'))
                ->firstWhere('Field', $column);

            $this->assertTrue(
                $info->Null === 'YES' || $info->Default !== null,
                "`{$column}` is required with no default — every target insert "
                . 'will fail on it, which is exactly the 500 this fixes.'
            );
        }
    }

    public function test_the_pdf_still_has_something_to_explode(): void
    {
        // downloadTargetPdf does explode(',', $target->moment). A NULL there
        // would throw inside the PDF instead of at the insert — moving the
        // failure rather than removing it — so the default is '' not null.
        $generation = TargetGeneration::startNew([self::FORM_FIELDS], now());

        $row = DB::table('targets')->where('generation_id', $generation->id)->first();

        foreach (['moment', 'reel'] as $column) {
            if (!Schema::hasColumn('targets', $column)) {
                continue;
            }
            $this->assertNotNull(
                $row->{$column},
                "`{$column}` came back null; the PDF explodes it."
            );
        }
    }

    public function test_the_app_share_is_the_remainder_whatever_the_caller_passes(): void
    {
        // Owner 2026-09-07: the four shares are a whole. Target::saving derives
        // the app's share from the other three, so a caller-supplied value
        // (here 5, when 100 - 40 - 10 - 5 = 45) never reaches the column.
        $generation = TargetGeneration::startNew([
            ['diamonds' => 100000, 'usd' => 40, 'agency_share' => 10, 'db_percentage' => 5, 'app_profit_percentage' => 5],
            ['diamonds' => 200000, 'usd' => 45, 'agency_share' => 10, 'db_percentage' => 5, 'app_profit_percentage' => 5],
        ], now());

        $this->assertSame(
            ['45.00', '40.00'],
            $generation->tiers()->pluck('app_profit_percentage')->map(fn ($v) => number_format((float) $v, 2, '.', ''))->all()
        );
    }
}
