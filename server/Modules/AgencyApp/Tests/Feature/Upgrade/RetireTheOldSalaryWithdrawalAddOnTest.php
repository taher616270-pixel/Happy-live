<?php

namespace Modules\AgencyApp\Tests\Feature\Upgrade;

use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Database\UpgradeTasks\RetireTheOldSalaryWithdrawalAddOn;
use Tests\TestCase;

/**
 * Owner 11-13: the old salary withdrawal add-on is removed. On a server that had it, the agencies upgrade closes its app_features row (never
 * deletes it) and switches SalaryWithdrawal off in modules_statuses.json, once. It refuses (so it is not recorded and runs again on the next
 * upgrade) while the withdrawal feature does not answer `withdrawal.old_move_blockers`, or answers an old request still open.
 */
final class RetireTheOldSalaryWithdrawalAddOnTest extends TestCase
{
    use DatabaseTransactions;

    private const LONG_AGO = '2026-01-01 00:00:00';

    private string $statusesFile = '';

    private mixed $statusesWas = null;

    private string $realStatusesBefore = '';

    /** @var array<string, mixed> the feature calls as they were: the test's own answer is taken back */
    private array $callsWere = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('app_features')) {
            $this->markTestSkipped('app_features is not there');
        }
        $real = base_path('modules_statuses.json');
        $this->realStatusesBefore = is_file($real) ? (string) hash_file('sha256', $real) : '';
        $this->statusesFile = storage_path('framework/testing-agencies-statuses-' . bin2hex(random_bytes(4)) . '.json');
        @mkdir(dirname($this->statusesFile), 0777, true);
        file_put_contents($this->statusesFile, json_encode(['AgencyApp' => true, 'SalaryWithdrawal' => true, 'Chat' => false]));
        $this->statusesWas = config('modules.activators.file.statuses-file');
        config(['modules.activators.file.statuses-file' => $this->statusesFile]);
        $this->callsWere = $this->calls();
        DB::table('app_features')->where('slug', 'salary_withdrawal')->delete();
        // the add-on's menu rows are planted by the cases that need them (a server that had it); none of a seeded test database stays
        DB::table('admin_menu')->whereIn('uri', RetireTheOldSalaryWithdrawalAddOn::MENU_URIS)->delete();
    }

    protected function tearDown(): void
    {
        $this->restoreCalls($this->callsWere);
        config(['modules.activators.file.statuses-file' => $this->statusesWas]);
        @unlink($this->statusesFile);
        $real = base_path('modules_statuses.json');
        $this->assertSame($this->realStatusesBefore, is_file($real) ? (string) hash_file('sha256', $real) : '', 'the test changed the real modules_statuses.json');
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function calls(): array
    {
        return (new \ReflectionProperty(FeatureCalls::class, 'calls'))->getValue();
    }

    private function restoreCalls(array $calls): void
    {
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $calls);
    }

    /** the withdrawal feature's answer, as the owner of the old move registers it */
    private function blockers(?array $answer): void
    {
        $calls = $this->calls();
        unset($calls[RetireTheOldSalaryWithdrawalAddOn::BLOCKERS_CALL]);
        $this->restoreCalls($calls);
        if ($answer !== null) {
            FeatureCalls::register(RetireTheOldSalaryWithdrawalAddOn::BLOCKERS_CALL, 'withdrawal', fn () => $answer);
        }
    }

    private function switchRow(int $status): void
    {
        DB::table('app_features')->insert(['name' => 'Salary Withdrawal', 'slug' => 'salary_withdrawal', 'status' => $status, 'created_at' => self::LONG_AGO, 'updated_at' => self::LONG_AGO]);
    }

    private function row(): ?object
    {
        return DB::table('app_features')->where('slug', 'salary_withdrawal')->first();
    }

    private function statuses(): array
    {
        return json_decode((string) file_get_contents($this->statusesFile), true);
    }

    public function test_with_nothing_open_the_row_is_closed_never_deleted_and_the_module_switched_off_once(): void
    {
        $this->assertTrue(\App\Support\FeatureSwitch::ownerOn('withdrawal'), 'precondition: the withdrawal feature is on here');
        $this->blockers(['count' => 0, 'amount' => '0.00']);
        $this->switchRow(1);
        $others = DB::table('app_features')->where('slug', '!=', 'salary_withdrawal')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

        $this->assertSame(2, (new RetireTheOldSalaryWithdrawalAddOn())->run());

        $this->assertSame(0, (int) $this->row()->status);
        $this->assertSame(1, DB::table('app_features')->where('slug', 'salary_withdrawal')->count(), 'closed, never deleted');
        $this->assertSame(['AgencyApp' => true, 'SalaryWithdrawal' => false, 'Chat' => false], $this->statuses(), 'only the entry of the folder that is gone changes');
        $this->assertSame($others, DB::table('app_features')->where('slug', '!=', 'salary_withdrawal')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(), 'no other switch is touched');

        $this->assertSame(0, (new RetireTheOldSalaryWithdrawalAddOn())->run(), 'a second run finds nothing to close');
    }

    public function test_an_old_request_still_open_refuses_and_leaves_everything_as_it_was(): void
    {
        $this->blockers(['count' => 2, 'amount' => '35.50']);
        $this->switchRow(1);

        try {
            (new RetireTheOldSalaryWithdrawalAddOn())->run();
            $this->fail('the add-on was retired with two old requests open');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('2 old salary withdrawal request(s) (35.50 USD)', $e->getMessage());
        }

        $this->assertSame(1, (int) $this->row()->status);
        $this->assertSame(self::LONG_AGO, (string) $this->row()->updated_at);
        $this->assertTrue($this->statuses()['SalaryWithdrawal']);
    }

    public function test_nobody_answering_the_question_refuses_fail_closed(): void
    {
        $this->blockers(null);
        $this->switchRow(1);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('withdrawal.old_move_blockers');
        try {
            (new RetireTheOldSalaryWithdrawalAddOn())->run();
        } finally {
            $this->assertSame(1, (int) $this->row()->status);
            $this->assertTrue($this->statuses()['SalaryWithdrawal']);
        }
    }

    public function test_an_answer_that_is_not_a_count_refuses(): void
    {
        $this->switchRow(1);
        foreach ([['amount' => '1'], ['count' => '0'], ['count' => -1]] as $answer) {
            $this->blockers($answer);
            try {
                (new RetireTheOldSalaryWithdrawalAddOn())->run();
                $this->fail('retired on the answer ' . json_encode($answer));
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('not a count', $e->getMessage());
            }
            $this->assertSame(1, (int) $this->row()->status);
        }
    }

    public function test_a_server_that_never_had_the_add_on_has_nothing_to_close_and_is_not_asked(): void
    {
        $this->blockers(null);
        file_put_contents($this->statusesFile, json_encode(['AgencyApp' => true]));

        $this->assertSame(0, (new RetireTheOldSalaryWithdrawalAddOn())->run());
        $this->assertNull($this->row());
        $this->assertSame(['AgencyApp' => true], $this->statuses());
    }

    public function test_a_stale_switch_file_entry_with_no_open_row_is_put_off_without_asking(): void
    {
        // a fresh install of the agencies feature on a copy of a development switch file: nobody answers the question, nothing is open
        $this->blockers(null);

        $this->assertSame(1, (new RetireTheOldSalaryWithdrawalAddOn())->run());
        $this->assertNull($this->row());
        $this->assertSame(['AgencyApp' => true, 'SalaryWithdrawal' => false, 'Chat' => false], $this->statuses());
    }

    public function test_a_row_the_owner_had_already_closed_is_not_written_over_but_the_module_entry_is_switched_off(): void
    {
        $this->blockers(['count' => 0, 'amount' => '0.00']);
        $this->switchRow(0);

        $this->assertSame(1, (new RetireTheOldSalaryWithdrawalAddOn())->run());
        $this->assertSame(self::LONG_AGO, (string) $this->row()->updated_at);
        $this->assertFalse($this->statuses()['SalaryWithdrawal']);
    }

    /**
     * The menu as the add-on left it on a server that had it (its migrations 2026_08_19_190000 and 2026_10_22_230000): the section
     * Withdrawals, its two leaves, a role linked to each and the add-on's records of them; with $otherChild a row of another feature in the
     * same section.
     *
     * @return array{section: int, leaves: list<int>, other: ?int}
     */
    private function plantTheOldMenu(bool $otherChild = false): array
    {
        $section = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 9100, 'title' => RetireTheOldSalaryWithdrawalAddOn::MENU_SECTION, 'icon' => 'fa-money', 'uri' => null]);
        $leaves = [];
        foreach (['Withdrawal Settings' => 'withdrawal-settings', 'Withdrawal Methods' => 'withdraw-types'] as $title => $uri) {
            $leaves[] = $id = (int) DB::table('admin_menu')->insertGetId(['parent_id' => $section, 'order' => 9101 + count($leaves), 'title' => $title, 'icon' => '•', 'uri' => $uri]);
            DB::table('feature_panel_rows')->updateOrInsert(['feature_slug' => 'salary_withdrawal', 'kind' => 'menu', 'ref_key' => $uri], ['ref_id' => $id, 'created_at' => now()]);
        }
        $other = $otherChild ? (int) DB::table('admin_menu')->insertGetId(['parent_id' => $section, 'order' => 9103, 'title' => 'Withdrawal Requests', 'icon' => '•', 'uri' => 'qa-withdrawal-requests-' . bin2hex(random_bytes(3))]) : null;
        foreach ([$section, ...$leaves, ...array_filter([$other])] as $id) {
            DB::table('admin_role_menu')->insert(['role_id' => 1, 'menu_id' => $id]);
        }

        return ['section' => $section, 'leaves' => $leaves, 'other' => $other];
    }

    /** @return list<array<string, mixed>> every menu row but these */
    private function menuBut(array $ids): array
    {
        return DB::table('admin_menu')->whereNotIn('id', $ids)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
    }

    public function test_its_menu_rows_go_with_their_role_links_and_records_and_its_section_when_left_empty(): void
    {
        $this->blockers(['count' => 0, 'amount' => '0.00']);
        $this->switchRow(1);
        $menu = $this->plantTheOldMenu();
        $planted = [$menu['section'], ...$menu['leaves']];
        $rest = $this->menuBut($planted);

        $this->assertSame(2 + 3, (new RetireTheOldSalaryWithdrawalAddOn())->run(), 'the row, the switch file entry, two leaves and their section');

        $this->assertSame(0, DB::table('admin_menu')->whereIn('id', $planted)->count());
        $this->assertSame(0, DB::table('admin_role_menu')->whereIn('menu_id', $planted)->count(), 'no role is left linked to a row that is gone');
        $this->assertSame(0, DB::table('feature_panel_rows')->where(['feature_slug' => 'salary_withdrawal', 'kind' => 'menu'])->count());
        $this->assertSame($rest, $this->menuBut($planted), 'no other menu row is touched');
        $this->assertSame(0, (new RetireTheOldSalaryWithdrawalAddOn())->run(), 'a second run finds nothing');
    }

    public function test_a_section_another_feature_still_fills_stays(): void
    {
        $this->blockers(['count' => 0, 'amount' => '0.00']);
        $this->switchRow(1);
        $menu = $this->plantTheOldMenu(otherChild: true);

        $this->assertSame(2 + 2, (new RetireTheOldSalaryWithdrawalAddOn())->run(), 'the two leaves only');

        $this->assertSame(0, DB::table('admin_menu')->whereIn('id', $menu['leaves'])->count());
        $this->assertSame(2, DB::table('admin_menu')->whereIn('id', [$menu['section'], $menu['other']])->count(), 'the section and the other row stay');
        $this->assertSame(2, DB::table('admin_role_menu')->whereIn('menu_id', [$menu['section'], $menu['other']])->count(), 'their role links stay');
    }

    /**
     * Hind's review of 6b: the "other" row above has a random uri no mutant would name, so a MENU_URIS that also held a live uri survived. Here the section
     * holds the uris the old Withdrawals section really holds beside the two leaves (the withdrawal add-on's screens and the reset of balances): each stays.
     */
    public function test_the_live_withdrawal_screens_in_the_same_section_stay(): void
    {
        $this->blockers(['count' => 0, 'amount' => '0.00']);
        $this->switchRow(1);
        $menu = $this->plantTheOldMenu();
        $live = [];
        foreach (['withdrawal-requests', 'withdrawal-requests-log', 'withdrawals-log', 'reset-balance'] as $i => $uri) {
            $live[$uri] = (int) DB::table('admin_menu')->insertGetId(['parent_id' => $menu['section'], 'order' => 9110 + $i, 'title' => 'QA ' . $uri, 'icon' => '•', 'uri' => $uri]);
            DB::table('admin_role_menu')->insert(['role_id' => 1, 'menu_id' => $live[$uri]]);
        }

        $this->assertSame(2 + 2, (new RetireTheOldSalaryWithdrawalAddOn())->run(), 'the row, the switch file entry and the two leaves: no live screen');

        $this->assertSame(0, DB::table('admin_menu')->whereIn('id', $menu['leaves'])->count());
        foreach ($live as $uri => $id) {
            $this->assertSame(1, DB::table('admin_menu')->where('id', $id)->where('uri', $uri)->count(), "the live screen {$uri} was taken with the old add-on");
            $this->assertSame(1, DB::table('admin_role_menu')->where('menu_id', $id)->count(), "the role link of {$uri} was taken");
        }
        $this->assertSame(1, DB::table('admin_menu')->where('id', $menu['section'])->count(), 'the section still holds live screens');
    }

    public function test_a_withdrawals_section_its_rows_were_never_in_stays_even_empty(): void
    {
        $this->blockers(['count' => 0, 'amount' => '0.00']);
        $menu = $this->plantTheOldMenu();
        $elsewhere = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 9200, 'title' => RetireTheOldSalaryWithdrawalAddOn::MENU_SECTION, 'icon' => 'fa-money', 'uri' => null]);

        (new RetireTheOldSalaryWithdrawalAddOn())->run();

        $this->assertSame(0, DB::table('admin_menu')->where('id', $menu['section'])->count());
        $this->assertSame(1, DB::table('admin_menu')->where('id', $elsewhere)->count(), 'only the section its leaves were in');
    }

    public function test_a_refusal_leaves_its_menu_rows_as_they_were(): void
    {
        $this->blockers(['count' => 1, 'amount' => '5.00']);
        $this->switchRow(1);
        $menu = $this->plantTheOldMenu();
        $planted = [$menu['section'], ...$menu['leaves']];

        try {
            (new RetireTheOldSalaryWithdrawalAddOn())->run();
            $this->fail('retired with an old request open');
        } catch (\RuntimeException) {
        }

        $this->assertSame(3, DB::table('admin_menu')->whereIn('id', $planted)->count());
        $this->assertSame(2, DB::table('feature_panel_rows')->where(['feature_slug' => 'salary_withdrawal', 'kind' => 'menu'])->count());
    }

    public function test_the_agencies_feature_declares_the_task(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/AgencyApp/feature.json')), true);

        $this->assertContains(RetireTheOldSalaryWithdrawalAddOn::class, $manifest['slots']['data']['upgrade_tasks'] ?? []);
    }
}
