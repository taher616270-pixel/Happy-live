<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Tests\Concerns\SavesTheLadderOnTheTargetPage;
use Modules\Targets\Entities\Target;
use Modules\Targets\Entities\TargetGeneration;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Issue #154: the ladder is insert-only by generation. An edit never writes a row that already priced someone: it writes a new
 * generation, and the old one stays readable, untouched, by its id.
 *
 * The agencies split, card 6: the ladder changes on the target page only (TargetController, its pending edits and Confirm are gone).
 * Was test_editing_a_tier_stages_a_pending_edit_without_touching_the_row - removed with the pending edits (the page saves the whole
 * ladder at once); test_confirming_a_pending_edit_creates_a_new_generation_and_leaves_the_old_one_frozen and
 * test_adding_a_tier_from_the_real_route_appears_in_current_ladder_and_prices_a_host - the same claims through the page.
 */
class TargetEditGeneratesNewGenerationTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use SavesTheLadderOnTheTargetPage;
    use \Modules\Targets\Tests\Concerns\PurgesTargetsTable;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['targets', 'target_generations', 'admin_users'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }

        // A blank ladder. The tiers are insert-only by trigger, and a committing ladder test before this one (AdamProofTest's locks)
        // leaves a ladder that priced paid hosts, so a plain DELETE is refused (r8, 11-18). The purge takes the trigger off and puts it
        // back - DDL, which commits: the test's transaction is closed first and a fresh one opened after, so this test still rolls back.
        DB::rollBack();
        $this->purgeTargetsTable();
        DB::beginTransaction();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    }

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'nour154-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'nour', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    private function level(int $diamonds, string $host): array
    {
        return ['diamonds' => $diamonds, 'host_usd' => $host, 'agency_usd' => '0.20', 'bd_usd' => '0', 'usd' => 0, 'agency_share' => 0,
                'db_percentage' => 0, 'app_profit_percentage' => 0, 'hours' => 0, 'days' => 0, 'moment' => '', 'reel' => ''];
    }

    public function test_an_edit_on_the_page_creates_a_new_generation_and_leaves_the_old_one_frozen(): void
    {
        $generation = TargetGeneration::startNew([$this->level(1000, '0.40'), $this->level(2000, '0.50')], Carbon::now()->subDay());
        $editedTier = Target::currentLadder()->firstWhere('diamonds', 1000);
        $untouchedTier = Target::currentLadder()->firstWhere('diamonds', 2000);

        $this->editLevelOnTheTargetPage($this->admin(), 1000, [null, '0.77'])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(2, TargetGeneration::query()->count(), 'the edit creates exactly one new generation');

        $newLadder = Target::currentLadder();
        $this->assertCount(2, $newLadder);
        $this->assertSame('0.7700', (string) $newLadder->firstWhere('diamonds', 1000)->host_usd, 'the new generation carries the edited value');
        $this->assertSame('0.5000', (string) $newLadder->firstWhere('diamonds', 2000)->host_usd, 'an untouched level is carried over verbatim');

        // THE OLD ROWS THEMSELVES - not just currentLadder() - are frozen.
        $this->assertSame('0.4000', (string) Target::find($editedTier->id)->host_usd, 'the old generation\'s edited row never changes');
        $this->assertSame('0.5000', (string) Target::find($untouchedTier->id)->host_usd);
        $this->assertSame($generation->id, Target::find($editedTier->id)->generation_id);
    }

    public function test_adding_a_level_on_the_page_appears_in_the_current_ladder_and_prices_a_host(): void
    {
        TargetGeneration::startNew([$this->level(1000, '0.40')], Carbon::now()->subDay());

        $this->addLevelOnTheTargetPage($this->admin(), 5000, '3.00', '1')->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(0, DB::table('targets')->whereNull('generation_id')->count(), 'no orphan row is ever inserted');

        $ladder = Target::currentLadder();
        $this->assertCount(2, $ladder, 'the existing level is carried over alongside the new one');
        $newTier = $ladder->firstWhere('diamonds', 5000);
        $this->assertNotNull($newTier, 'the new level is in the live ladder');
        $this->assertSame('3.0000', (string) $newTier->host_usd);

        // the real earnings engine reaches the new level
        $matched = (new \Modules\AgencyApp\Services\Earnings\RegularTarget())->getTarget(5000);
        $this->assertNotNull($matched, 'the engine reaches the new level');
        $this->assertSame($newTier->id, $matched->id);
    }
}
