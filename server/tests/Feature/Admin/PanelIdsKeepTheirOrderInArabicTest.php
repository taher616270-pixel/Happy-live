<?php

namespace Tests\Feature\Admin;

use App\Admin\Presenters\UserPresenter;
use App\Models\User;
use App\Models\Admin;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * In an Arabic page a label next to a number came out reversed ("603 ID:", "8831952 UID:"): the label and its number sit in a right-to-left line, so the colon and the number swap sides.
 * The pair is one bidi-isolated unit whose direction follows the label ("ID: 603" for a Latin label, the Arabic order for an Arabic one) and the number is always left-to-right.
 */
class PanelIdsKeepTheirOrderInArabicTest extends TestCase
{
    use DatabaseTransactions;

    private const PAIR = '~<bdi dir="auto">(?:<bdi[^>]*>)?[^<]*(?:UID|ID):(?:</bdi>)? ?(?:<bdi dir="ltr")~u';

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('ar');
    }

    public function test_the_user_cell_isolates_label_and_number(): void
    {
        $user = User::factory()->create();
        $html = Blade::render('<x-panel.user-cell :user="$u" />', ['u' => $user]);

        $this->assertMatchesRegularExpression(self::PAIR, $html, $html);
        $this->assertStringContainsString('<bdi dir="ltr">' . $user->uid . '</bdi>', $html);
        $this->assertMatchesRegularExpression(self::PAIR, Blade::render('<x-panel.user-cell :user="null" uid="77" />'));
    }

    public function test_the_identity_lines_isolate_label_and_number(): void
    {
        $html = Blade::render('<x-panel.user-identity id="603" :extra="[[\'UID\', \'U118060\']]" />');

        $this->assertSame(2, preg_match_all(self::PAIR, $html), $html);
    }

    public function test_the_user_card_in_the_users_list_isolates_label_and_number(): void
    {
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-ids-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($adminId));
        $html = app(UserPresenter::class)->adminUserCard(User::factory()->create());

        $this->assertMatchesRegularExpression(self::PAIR, $html, $html);
    }
}
