<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use App\Models\Admin;
use Modules\AgencyApp\Entities\TargetGeneration;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Concerns\ProvisionsAdminRbac;
use Modules\Targets\Tests\Concerns\PurgesTargetsTable;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * TargetController::downloadTargetExcel/downloadTargetPdf read every
 * generation `targets` has ever held (voice-room/meow-live-backend#154,
 * second adversarial review 2026-09-23) - one of the un-converted readers the
 * first reader pass missed, since the export routes are live (unlike
 * SettingsController::checkActiveTargets). An admin seeing 4 tiers on the
 * grid and 9 in the exported file, growing by however many editing sessions
 * have ever happened.
 */
class TargetExportReadsCurrentLadderOnlyTest extends RegressionTestCase
{
    use PurgesTargetsTable;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        $this->purgeTargetsTable();
    }

    /**
     * The DDL in purgeTargetsTable() ends the base class's transaction, so the two generations this
     * test writes are COMMITTED: without this they outlive the test and become the live ladder of
     * every test that runs after it in the same process (measured 2026-11-11: UnitTargetSystemSwitch
     * WeeklyPeriodTest priced its windows by this test's 1000/2000/3000 ladder and paid 0).
     */
    protected function tearDown(): void
    {
        $this->purgeTargetsTable();

        parent::tearDown();
    }

    private function row(int $d): array
    {
        return ['diamonds' => $d, 'usd' => 50, 'agency_share' => 20, 'db_percentage' => 10,
                'app_profit_percentage' => 20, 'hours' => 0, 'days' => 0, 'moment' => '0', 'reel' => '0'];
    }

    private function adminWithRole(string $roleSlug): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i154_export_' . uniqid(),
            'password' => bcrypt('x'),
            'name' => 'issue 154 export',
            'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId($roleSlug), 'user_id' => $id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    public function test_excel_export_only_includes_the_current_generations_tiers(): void
    {
        if (!Schema::hasTable('admin_users') || !Schema::hasTable('admin_role_users')) {
            $this->markTestSkipped('needs the MySQL admin schema');
        }

        Cache::forever('host_agency', 1);

        TargetGeneration::startNew([$this->row(1000), $this->row(2000)], Carbon::now()->subDay());
        TargetGeneration::startNew([$this->row(1000), $this->row(2000), $this->row(3000)], Carbon::now());

        Excel::fake();

        $admin = $this->adminWithRole('administrator');
        $this->actingAs($admin, 'admin')->get('/admin/download-target-excel');

        Excel::assertDownloaded(
            'target_data_' . now()->format('Y_m_d') . '.xlsx',
            function ($export) {
                return $export->targets->count() === 3
                    && $export->targets->pluck('diamonds')->map(fn ($d) => (int) $d)->sort()->values()->all() === [1000, 2000, 3000];
            }
        );
    }

    /** Adam P3 (11-18): columns[] is a whitelist - the view echoed any attribute of the row it was asked for */
    public function test_the_export_reads_the_known_columns_only_in_the_order_asked(): void
    {
        if (!Schema::hasTable('admin_users') || !Schema::hasTable('admin_role_users')) {
            $this->markTestSkipped('needs the MySQL admin schema');
        }
        Cache::forever('host_agency', 1);
        TargetGeneration::startNew([$this->row(1000)], Carbon::now());
        $admin = $this->adminWithRole('administrator');

        $asked = fn (string $query) => (function () use ($admin, $query) {
            Excel::fake();
            $this->actingAs($admin, 'admin')->get('/admin/download-target-excel' . $query);
            $columns = null;
            Excel::assertDownloaded('target_data_' . now()->format('Y_m_d') . '.xlsx', function ($export) use (&$columns) {
                $columns = $export->selectedColumns;

                return true;
            });

            return $columns;
        })();

        $this->assertSame(['days', 'diamonds'], $asked('?' . http_build_query(['columns' => ['days', 'generation_id', 'created_at', 'diamonds', 'days']])), 'the unknown dropped, each once, in the order asked');
        $all = \Modules\AgencyApp\Services\Earnings\BdEntitlement::addonInstalled()
            ? ['target_no', 'diamonds', 'value', 'host_usd', 'agency_usd', 'bd_usd', 'app_usd', 'hours', 'days']
            : ['target_no', 'diamonds', 'value', 'host_usd', 'agency_usd', 'app_usd', 'hours', 'days'];
        $this->assertSame($all, $asked('?' . http_build_query(['columns' => ['generation_id', 'reel']])), 'none known: all of them');
        $this->assertSame($all, $asked(''), 'none asked: all of them');
        $this->assertSame($all, $asked('?columns=diamonds'), 'not a list: all of them');
        $this->assertSame(['hours'], $asked('?' . http_build_query(['columns' => [['diamonds'], 'hours']])), 'a nested list is not a column');
    }

    /** the leftovers card, item 3: the PDF is a response (it was mPDF's own download: header() and echo past Laravel), the four columns only */
    public function test_the_pdf_is_a_response_named_as_a_download_with_the_four_columns(): void
    {
        if (!Schema::hasTable('admin_users') || !Schema::hasTable('admin_role_users')) {
            $this->markTestSkipped('needs the MySQL admin schema');
        }
        Cache::forever('host_agency', 1);
        TargetGeneration::startNew([$this->row(1000), $this->row(2000)], Carbon::now());
        $admin = $this->adminWithRole('administrator');

        $captured = null;
        \PDF::partialMock()->shouldReceive('loadView')->once()->andReturnUsing(function (string $view, array $data) use (&$captured) {
            $captured = $data;

            return \PDF::getFacadeRoot()->loadHTML('<p>ladder</p>');
        });

        $response = $this->actingAs($admin, 'admin')->get('/admin/download-target-pdf?' . http_build_query(['columns' => ['usd', 'diamonds', 'agency_share']]));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('attachment; filename="target_data_' . now()->format('Y_m_d') . '.pdf"', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', (string) $response->getContent(), 'the body is the file');
        $this->assertSame(['diamonds'], $captured['selectedColumns'], 'the percentage columns are not columns of the export');
        $this->assertSame([1000, 2000], $captured['targets']->pluck('diamonds')->map(fn ($d) => (int) $d)->all());
    }

    /** the engine's failure is logged and the admin reads our words, not its internals */
    public function test_a_pdf_that_fails_is_logged_and_says_so_in_our_words(): void
    {
        if (!Schema::hasTable('admin_users') || !Schema::hasTable('admin_role_users')) {
            $this->markTestSkipped('needs the MySQL admin schema');
        }
        Cache::forever('host_agency', 1);
        $admin = $this->adminWithRole('administrator');

        $reported = [];
        $this->app->make(\Illuminate\Contracts\Debug\ExceptionHandler::class)->reportable(function (\Throwable $e) use (&$reported) {
            $reported[] = $e->getMessage();

            return false;
        });
        \PDF::partialMock()->shouldReceive('loadView')->once()->andThrow(new \RuntimeException('mpdf: /srv/app/storage/tmp is not writable'));

        $response = $this->actingAs($admin, 'admin')->from('/admin/agency-target-settings')->get('/admin/download-target-pdf');

        $response->assertRedirect('/admin/agency-target-settings');
        $response->assertSessionHas('error', __('agency_target_export_failed'));
        $this->assertStringNotContainsString('/srv/app', (string) session('error'));
        $this->assertSame(['mpdf: /srv/app/storage/tmp is not writable'], $reported, 'the engine\'s words are in the log');
    }

    /** the view itself renders the four columns only, escaped, whoever calls it */
    public function test_the_pdf_view_renders_the_known_columns_only(): void
    {
        $row = (object) ['diamonds' => 1000, 'hours' => '<b>5</b>', 'days' => 2, 'generation_id' => 'SECRET-ATTRIBUTE'];
        $html = view('targets::pdf.target_pdf', ['targets' => collect([$row]), 'selectedColumns' => ['generation_id', 'hours']])->render();

        $this->assertStringNotContainsString('SECRET-ATTRIBUTE', $html, 'an attribute the export does not name is not printed');
        $this->assertStringNotContainsString('generation_id', $html, 'nor a column of it, not even its header');
        $this->assertStringContainsString('&lt;b&gt;5&lt;/b&gt;', $html, 'a value is escaped');
        $this->assertStringNotContainsString('<b>5</b>', $html);
    }

    /** Salim 11-18: the export names each level's value at its generation's coin price and the four dollar amounts (the app's the rest) */
    public function test_the_export_names_the_value_and_the_four_dollar_amounts(): void
    {
        if (!Schema::hasTable('admin_users') || !Schema::hasTable('admin_role_users')) {
            $this->markTestSkipped('needs the MySQL admin schema');
        }
        Cache::forever('host_agency', 1);
        $bd = \Modules\AgencyApp\Services\Earnings\BdEntitlement::addonInstalled();
        // 100,000 diamonds at 1,000 coins = $100: the host $9, the agency $1, the BD $0.50 (with the add-on), the app the rest
        TargetGeneration::startNew([$this->row(100000) + ['host_usd' => 9, 'agency_usd' => 1, 'bd_usd' => 0.5]], Carbon::now(), null, 1000);

        $rows = \Modules\Targets\Http\Controllers\Admin\AgencyTargetSettingsController::exportRows();
        $this->assertCount(1, $rows);
        $level = $rows->first();
        $this->assertSame(['100.0000', '9.0000', '1.0000', $bd ? '0.5000' : '0.0000', $bd ? '89.5000' : '90.0000'],
            [$level->export_value, $level->export_host_usd, $level->export_agency_usd, $level->export_bd_usd, $level->export_app_usd]);

        $html = view('targets::pdf.target_pdf', ['targets' => $rows, 'selectedColumns' => ['value', 'host_usd', 'app_usd']])->render();
        $this->assertStringContainsString('$100.0000', $html);
        $this->assertStringContainsString('$9.0000', $html);
        $this->assertStringContainsString(e(__('agency_target_part_host')), $html, 'the host\'s column is named in the pages\' words');

        // a ladder typed in dollars was split at no price: its value and the app's share are not known (a minute on: the new ladder is in force)
        Carbon::setTestNow(Carbon::now()->addMinute());
        try {
            TargetGeneration::startNew([$this->row(200000) + ['host_usd' => 9, 'agency_usd' => 1, 'bd_usd' => 0]], Carbon::now());
            $level = \Modules\Targets\Http\Controllers\Admin\AgencyTargetSettingsController::exportRows()->first();
            $this->assertSame(200000, (int) $level->diamonds, 'the new ladder is the one exported');
            $this->assertNull($level->export_value);
            $this->assertNull($level->export_app_usd);
            $this->assertSame('9.0000', $level->export_host_usd);

            // a level of the percentage model saved no amounts: no dollars at all
            Carbon::setTestNow(Carbon::now()->addMinute());
            TargetGeneration::startNew([$this->row(300000)], Carbon::now(), null, 1000);
            $level = \Modules\Targets\Http\Controllers\Admin\AgencyTargetSettingsController::exportRows()->first();
            $this->assertSame([null, null, null], [$level->export_value, $level->export_host_usd, $level->export_app_usd]);
        } finally {
            Carbon::setTestNow();
        }
    }

    /** the dollars are printed escaped, like every value */
    public function test_the_dollars_are_printed_escaped(): void
    {
        $row = (object) ['diamonds' => 1, 'hours' => 0, 'days' => 0, 'export_host_usd' => '<i>9</i>', 'export_value' => null];
        $html = view('targets::pdf.target_pdf', ['targets' => collect([$row]), 'selectedColumns' => ['host_usd', 'value']])->render();

        $this->assertStringContainsString('$&lt;i&gt;9&lt;/i&gt;', $html);
        $this->assertStringNotContainsString('<i>9</i>', $html);
        $this->assertStringContainsString('—', $html, 'a value not known');
    }
}
