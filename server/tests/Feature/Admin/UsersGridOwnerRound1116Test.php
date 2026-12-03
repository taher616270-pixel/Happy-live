<?php

namespace Tests\Feature\Admin;

use App\Admin\Actions\LinkRowAction;
use App\Admin\Support\PanelSlots;
use App\Admin\Support\UserGridColumns;
use App\Admin\Support\UserRowActions;
use App\Models\Admin;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The users list, owner 11-16: the devices are inside the user (the profile's Devices tab), not a column; a user's lines (UID, then the
 * features' own numbers) sit under the name in ONE cell, each on one line; the row's reports are in the three dots, not a column.
 */
class UsersGridOwnerRound1116Test extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function signIn(): void
    {
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-grid-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId(['name' => 'All ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $this->adminRoleId('administrator'), 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($adminId));
    }

    private function user(string $name, string $uid): int
    {
        return DB::table('users')->insertGetId([
            'name' => $name, 'email' => 'qa.grid.' . uniqid() . '@example.test', 'password' => 'x', 'status' => 1, 'uid' => $uid,
            'android_version' => 1, 'ios_version' => 0, 'huawei_version' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function page(): string
    {
        $r = $this->get('/admin/users');
        $r->assertOk();

        return $r->getContent();
    }

    /** @param bool $profileUid the Profile feature is on: its own UID line sits in the card as well (the test's lines are told apart by their own labels) */
    private function slots(bool $profileUid = false): void
    {
        UserGridColumns::flush();
        // the real Profile (when it is on in this tree) has registered its 'uid' line already: it is the one the card then draws, the test adds no second one under that key
        if ($profileUid && ! isset(PanelSlots::all('profile.identity')['uid'])) {
            PanelSlots::register('profile.identity', 'uid', 'qa', ['label' => fn () => 'UID', 'value' => fn ($u) => (string) (8800000 + $u->id), 'order' => 10, 'screens' => ['card']]);
        }
        PanelSlots::register('profile.identity', 'qa_uid', 'qa', ['label' => fn () => 'QA UID', 'value' => fn ($u) => (string) (4593000 + $u->id), 'order' => 10, 'screens' => ['card']]);
        PanelSlots::register('profile.identity', 'qa_special', 'qa', ['label' => fn () => 'QA Special', 'value' => fn ($u) => $u->name === 'Qa Special' ? '777' : null, 'order' => 20, 'screens' => ['card']]);
    }

    private function reportButton(): void
    {
        UserRowActions::register('qa-report', 'qa', fn ($row) => new LinkRowAction('Qa reports', url('admin/qa-report/' . $row->id)), null, 30, null, ['users']);
    }

    public function test_the_list_has_no_devices_column(): void
    {
        $this->signIn();
        $this->slots();
        $this->user('Qa Plain', '4593451');

        $html = $this->page();

        $this->assertStringNotContainsString('tab=devices', $html, 'a devices column links every row to the Devices tab');
        $source = (string) file_get_contents(app_path('Admin/Controllers/UserController.php'));
        $this->assertStringNotContainsString("column('devices'", $source);
        $this->assertNotContains('devices', UserGridColumns::BASE_KEYS);
    }

    public static function profileUidOffOrOn(): array
    {
        return ['the features off' => [false], 'Profile on, its own UID line in the card' => [true]];
    }

    /** @dataProvider profileUidOffOrOn */
    public function test_the_uid_is_one_line_and_the_special_id_sits_under_it_in_the_user_cell(bool $profileUid): void
    {
        $this->signIn();
        $this->slots($profileUid);
        $id = $this->user('Qa Special', '4593451');

        $html = $this->page();

        $this->assertMatchesRegularExpression('~class="auc-uid"><bdi dir="auto"><bdi dir="auto" class="pnl-ident__k">QA UID:</bdi> <bdi dir="ltr" id="auc-id-' . $id . '-\d+">' . (4593000 + $id) . '</bdi>~', $html, 'the word and the number are one run of text');
        $this->assertMatchesRegularExpression('~QA UID:</bdi> <bdi dir="ltr" id="auc-id-' . $id . '-\d+">' . (4593000 + $id) . '</bdi>.*?QA Special:</bdi> <bdi dir="ltr" id="auc-id-' . $id . '-\d+">777</bdi>~s', $html, 'the special id follows the UID inside the same card');
        if ($profileUid) {
            // Profile's own UID line, or the stand-in for it: the word and the number in one run, whatever feature draws it
            $this->assertMatchesRegularExpression('~pnl-ident__k">UID:</bdi> <bdi dir="ltr" id="auc-id-' . $id . '-\d+">\d+</bdi>~', $html, 'the UID line of the card is one run of text');
        }
        // the list shows every user the table holds (other tests leave theirs): one card per user is one card per UID line, the special id adds none
        $this->assertSame(substr_count($html, 'QA UID:'), preg_match_all('~class="auc-card"~', $html), 'one card for the user: the special id is not a column of its own');

        $css = (string) file_get_contents(public_path('css/panel-kit.css'));
        $this->assertMatchesRegularExpression('~\.auc-uid\{[^}]*white-space:nowrap~', $css, 'a narrow cell must not wrap the word from its number');
        $this->assertMatchesRegularExpression('~\.auc-meta\{[^}]*flex-direction:column~', $css, 'each identity line on its own row');
    }

    public function test_a_feature_puts_its_report_in_the_row_menu_and_not_in_a_column(): void
    {
        $this->signIn();
        $this->slots();
        $this->reportButton();
        $id = $this->user('Qa Plain', '4593452');

        $html = $this->page();

        $this->assertMatchesRegularExpression("~class=\"pnl-menu\" role=\"menu\">(?:(?!</div>).)*<a href=\"[^\"]*admin/qa-report/{$id}\">Qa reports</a>~s", $html, 'the report is an entry of the three dots');
        $this->assertSame(1, substr_count($html, 'admin/qa-report/' . $id));
        $this->assertMatchesRegularExpression("~<hr>\\s*<a [^>]*class=[\"']danger [^>]*>[^<]*</a>\\s*<hr>~", $html, 'the delete is set apart from edit and show, in the danger colour');
    }

    public function test_the_row_menu_has_no_divider_before_a_delete_that_is_its_first_entry(): void
    {
        $delete = new class extends \Encore\Admin\Grid\Actions\Delete {
            public function render()
            {
                return "<a class='x'>Delete</a>";
            }
        };

        $edit = new class extends \Encore\Admin\Actions\RowAction {
            public function render()
            {
                return "<a class='e'>Edit</a>";
            }
        };

        $first = view('admin::grid.actions.dropdown', ['default' => [$delete], 'custom' => []])->render();
        $after = view('admin::grid.actions.dropdown', ['default' => [$edit, $delete], 'custom' => []])->render();

        $this->assertStringNotContainsString('<hr', $first, 'a divider above the first entry is a line with nothing over it');
        $this->assertStringContainsString("<hr>", $after);
        $this->assertStringContainsString("class='danger x'", $first);
    }

    public function test_the_link_row_action_escapes_its_label_and_url(): void
    {
        $out = (new LinkRowAction('<b>x</b>', "javascript:alert('1')&x=\"y"))->render();

        $this->assertStringNotContainsString('<b>', $out);
        $this->assertStringNotContainsString("'1'", $out);
        $this->assertStringNotContainsString('"y', $out);
    }

    public function test_the_page_asks_the_same_number_of_queries_for_three_rows_and_for_twelve(): void
    {
        $this->signIn();
        $this->slots();
        $this->reportButton();
        $sql = [];
        DB::listen(function ($q) use (&$sql) {
            $sql[] = preg_replace('~\(\s*\?(?:,\s*\?)*\)~', '(?)', preg_replace('~\d+~', '?', $q->sql));
        });
        // a read measured AFTER one warm read of the same data: a feature's cache that a new user invalidates (and the next read fills) is one query once, not one per row
        $measure = function () use (&$sql): array {
            $this->page();
            $sql = [];
            $this->page();

            return $sql;
        };
        for ($i = 0; $i < 3; $i++) {
            $this->user('Qa Row ' . $i, (string) (4600000 + $i));
        }
        $few = $measure();
        for ($i = 3; $i < 12; $i++) {
            $this->user('Qa Row ' . $i, (string) (4600000 + $i));
        }
        $many = $measure();

        $this->assertSame(count($few), count($many), "the rows are read in one go: more rows, the same queries
only with 12 rows: " . json_encode(array_values(array_diff($many, $few))));
    }
}
