<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** An account let in with the first-login flag down and no birthday or gender is found, and called back only with --apply. */
final class FirstInfoReportTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_dry_run_changes_nothing_and_apply_raises_the_flag_only_on_the_incomplete_ones(): void
    {
        $incomplete = User::factory()->create(['is_first_login' => 0, 'name' => 'Qa Twenty Two']);
        DB::table('users')->where('id', $incomplete->id)->update(['gender_chosen' => 0]);
        $raised = User::factory()->create(['is_first_login' => 1]);

        $this->artisan('profile:first-info-report')->expectsOutputToContain('would raise the flag on')->assertSuccessful();
        $this->assertSame(0, (int) DB::table('users')->where('id', $incomplete->id)->value('is_first_login'), 'a dry run touches nothing');

        $this->artisan('profile:first-info-report', ['--apply' => true])->assertSuccessful();
        $this->assertSame(1, (int) DB::table('users')->where('id', $incomplete->id)->value('is_first_login'));
        $this->assertSame(1, (int) DB::table('users')->where('id', $raised->id)->value('is_first_login'));
    }
}
