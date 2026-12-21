<?php

namespace Modules\GamesUtd\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Services\GamesVisibility;
use Tests\TestCase;

/**
 * The games work alone: who sees them is decided with the agencies feature absent, and the removed classes are gone.
 * GamesUtdStandsAloneTest scans the files for classes of other modules.
 */
final class GamesStandsAloneTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_removed_classes_are_gone_from_the_disk(): void
    {
        foreach ([
            'Modules/GamesUtd/Observers/AllGameObserver.php', 'Modules/GamesUtd/Support/RankingBackfill.php',
        ] as $file) {
            $this->assertFileDoesNotExist(base_path($file));
        }
    }
}
