<?php

namespace Modules\Family\Tests\Feature\Users;

use Modules\Family\Entities\Family;
use App\Services\LetterAvatarService;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Backfilling the families' letter avatars is the families feature's command; the base command does not know the
 * families (`all` is everything of its own).
 */
class FamilyLetterAvatarBackfillMovedTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $fake = new class extends LetterAvatarService {
            public function generate(string $folder, ?string $name, int|string $seed): ?string
            {
                return "{$folder}/letter-{$seed}.png";
            }
        };
        $this->app->instance(LetterAvatarService::class, $fake);
    }

    private function family(string $name, ?string $image): int
    {
        return DB::table('families')->insertGetId(['name' => $name, 'image' => $image, 'user_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_features_command_gives_a_picture_only_to_families_without_one(): void
    {
        $bare = $this->family('Bare', null);
        $empty = $this->family('Empty', '');
        $has = $this->family('Has', 'families/mine.png');

        $this->artisan('family:letter-avatar-backfill')->assertExitCode(0);

        $this->assertSame("families/letter-{$bare}.png", Family::find($bare)->image);
        $this->assertSame("families/letter-{$empty}.png", Family::find($empty)->image);
        $this->assertSame('families/mine.png', Family::find($has)->image, 'a family with a picture is untouched');
    }

    public function test_dry_run_writes_nothing(): void
    {
        $bare = $this->family('Bare', null);

        $this->artisan('family:letter-avatar-backfill --dry-run')->assertExitCode(0);

        $this->assertNull(Family::find($bare)->image);
    }

    public function test_the_base_command_no_longer_touches_families(): void
    {
        $bare = $this->family('Bare', null);

        $this->artisan('letter-avatar:backfill --entity=all --chunk=50')->assertExitCode(0);
        $this->artisan('letter-avatar:backfill --entity=family')->assertExitCode(0);

        $this->assertNull(Family::find($bare)->image);
        $this->assertStringNotContainsString('Family', (string) file_get_contents(base_path('app/Console/Commands/BackfillLetterAvatars.php')));
    }
}
