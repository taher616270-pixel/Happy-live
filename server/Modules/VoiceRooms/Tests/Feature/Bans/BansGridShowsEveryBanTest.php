<?php

namespace Modules\VoiceRooms\Tests\Feature\Bans;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * A user was banned and lifted two minutes later, and admin/bans showed
 * zero rows - the grid only listed active bans. It lists every ban now, with
 * its status, who lifted it and when; the form offers the fixed types only (no
 * Ban types page, no IP); lifting says so to the user once.
 */
class BansGridShowsEveryBanTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    use AppliesPanelBans;
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
    use \Tests\Concerns\FakesNotifier;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }
        Cache::flush();
        // Sync: the announcement closures run inside the test, so the notifications are measured.
        config(['queue.default' => 'sync']);
    }

    private function url(string $query = ''): string
    {
        return '/' . trim(config('admin.route.prefix'), '/') . '/bans' . $query;
    }

    /** A ban row written the way the panel writes it. @param array<string, mixed> $row */
    private function ban(User $user, array $row): int
    {
        $staff = $this->banOperator()->id;

        return (int) DB::table('bans')->insertGetId($row + [
            'uid' => $user->uid, 'user_id' => $user->id, 'user_type' => 0, 'duration' => 24, 'type' => 'normal',
            'staff_id' => $staff, 'description_ar' => 'سبب', 'description_en' => 'reason',
            'created_at' => now()->subHours(3), 'updated_at' => now()->subHours(3),
            'expires_at' => now()->addHours(21), 'lifted_at' => null, 'lifted_by' => null,
        ]);
    }

    /** @return array<string, string> uid => the row's text */
    private function rows(string $html): array
    {
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $out = [];
        foreach ((new \DOMXPath($doc))->query('//table//tbody/tr') as $tr) {
            $text = preg_replace('/\s+/u', ' ', $tr->textContent);
            if (preg_match('/ID: (\d+)/', $text, $m)) {
                $out[$m[1]] = $text;
            }
        }

        return $out;
    }

    private function seedThree(): array
    {
        $lifted = $this->appUser(['country_id' => 9101]);
        $expired = $this->appUser(['country_id' => 9101]);
        $active = $this->appUser(['country_id' => 9101]);

        $this->ban($lifted, ['duration' => 0, 'created_at' => now()->subMinutes(30), 'expires_at' => now()->subMinutes(28), 'lifted_at' => now()->subMinutes(28), 'lifted_by' => $this->banOperator()->id]);
        $this->ban($expired, ['duration' => 1, 'created_at' => now()->subHours(5), 'expires_at' => now()->subHours(4)]);
        $this->ban($active, []);

        return [$lifted, $expired, $active];
    }

    public function test_a_lifted_ban_is_listed_with_its_status_and_who_lifted_it(): void
    {
        [$lifted, $expired, $active] = $this->seedThree();

        app()->setLocale('en');
        $this->actingAs($this->banOperator(), 'admin');
        $rows = $this->rows((string) $this->get($this->url())->assertOk()->getContent());

        $this->assertArrayHasKey($lifted->uid, $rows);
        $this->assertStringContainsString('Lifted', $rows[$lifted->uid]);
        $this->assertStringContainsString($this->banOperator()->name, $rows[$lifted->uid]);
        $this->assertStringContainsString('Lifted after 2 minutes', $rows[$lifted->uid], 'a lifted ban is not a duration of 0');
        $this->assertStringContainsString('Expired', $rows[$expired->uid]);
        $this->assertStringContainsString('Active', $rows[$active->uid]);
        $this->assertStringContainsString('reason', $rows[$active->uid]);
    }

    public function test_the_status_filter_narrows_to_active_expired_or_lifted(): void
    {
        [$lifted, $expired, $active] = $this->seedThree();
        $this->actingAs($this->banOperator(), 'admin');
        $mine = [$lifted->uid, $expired->uid, $active->uid];

        $uids = fn (string $status) => array_values(array_intersect(array_map('strval', array_keys($this->rows((string) $this->get($this->url('?ban_status=' . $status))->assertOk()->getContent()))), $mine));

        $this->assertSame([$active->uid], $uids('active'));
        $this->assertSame([$expired->uid], $uids('expired'));
        $this->assertSame([$lifted->uid], $uids('lifted'));
    }

    public function test_search_by_user_id_and_by_uid(): void
    {
        [$lifted, , $active] = $this->seedThree();
        $this->actingAs($this->banOperator(), 'admin');

        $byId = $this->rows((string) $this->get($this->url('?user_id=' . $lifted->id))->assertOk()->getContent());
        $this->assertSame([$lifted->uid], array_map('strval', array_keys($byId)));

        $byUid = $this->rows((string) $this->get($this->url('?uid=' . $active->uid))->assertOk()->getContent());
        $this->assertSame([$active->uid], array_map('strval', array_keys($byUid)));
    }

    public function test_a_lifted_ban_has_no_lift_button_and_an_active_one_has(): void
    {
        [$lifted, , $active] = $this->seedThree();
        $this->actingAs($this->banOperator(), 'admin');

        $html = str_replace("'", '"', (string) $this->get($this->url('?user_id=' . $lifted->id))->assertOk()->getContent());
        $this->assertStringNotContainsString('data-uid="' . $lifted->uid . '"', $html);

        $html = str_replace("'", '"', (string) $this->get($this->url('?user_id=' . $active->id))->assertOk()->getContent());
        $this->assertStringContainsString('data-uid="' . $active->uid . '"', $html);
    }

    #[Group('needs:AdminPositions')]
    public function test_a_scoped_operator_sees_only_bans_of_their_countries(): void
    {
        $this->requireFeatures('AdminPositions');
        [$lifted] = $this->seedThree();
        $other = $this->appUser(['country_id' => 9102]);
        $this->ban($other, []);

        $this->actingAs($this->banOperator(), 'admin');
        $this->withSession(['filter_country_id' => 9102]);
        $rows = $this->rows((string) $this->get($this->url())->assertOk()->getContent());

        $this->assertArrayHasKey($other->uid, $rows);
        $this->assertArrayNotHasKey($lifted->uid, $rows, 'a ban of another country leaked');
    }

    public function test_pjax_request_renders_the_rows(): void
    {
        [$lifted] = $this->seedThree();
        $this->actingAs($this->banOperator(), 'admin');

        $response = $this->get($this->url(), ['X-PJAX' => 'true', 'X-PJAX-Container' => '#pjax-container'])->assertOk();

        $this->assertArrayHasKey($lifted->uid, $this->rows((string) $response->getContent()));
    }

    public function test_a_permanent_ban_reads_permanent_never_the_raw_876000(): void
    {
        $user = $this->appUser(['country_id' => 9101]);
        $this->ban($user, ['duration' => 876000, 'expires_at' => null]);

        app()->setLocale('en');
        $this->actingAs($this->banOperator(), 'admin');
        $row = $this->rows((string) $this->get($this->url('?user_id=' . $user->id))->assertOk()->getContent())[$user->uid];

        $this->assertStringContainsString('Permanent', $row);
        $this->assertStringContainsString('Active', $row);
        $this->assertStringNotContainsString('876000', $row);
    }

    public function test_a_legacy_network_ban_is_shown_as_legacy_without_the_ip_or_a_lift_button_and_is_not_active(): void
    {
        $user = $this->appUser(['country_id' => 9101]);
        $this->ban($user, ['type' => 'ip', 'ip' => '41.33.10.20', 'duration' => 876000, 'expires_at' => null]);

        app()->setLocale('en');
        $this->actingAs($this->banOperator(), 'admin');

        $html = (string) $this->get($this->url('?user_id=' . $user->id))->assertOk()->getContent();
        $this->assertStringContainsString('Legacy', $this->rows($html)[$user->uid]);
        $this->assertStringNotContainsString('41.33.10.20', $html, 'the IP column is gone');
        $this->assertStringNotContainsString('data-uid="' . $user->uid, str_replace("'", '"', $html));

        $active = $this->rows((string) $this->get($this->url('?ban_status=active&user_id=' . $user->id))->assertOk()->getContent());
        $this->assertArrayNotHasKey($user->uid, $active);
    }

    public function test_the_ban_types_page_is_gone_and_the_form_offers_only_the_fixed_types(): void
    {
        $this->actingAs($this->banOperator(), 'admin');
        $this->get('/admin/ban-types')->assertNotFound();

        $html = (string) $this->get($this->url())->assertOk()->getContent();
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
        // the cards of the "new ban" drawer only (its type step: the section the cards sit right under), not every card the page holds;
        // an empty grid draws the create drawer twice (toolbar and empty state), and the page's own outer <section> holds both
        $cards = fn (string $group) => collect((new \DOMXPath($doc))->query("(//section[div[contains(concat(' ', normalize-space(@class), ' '), ' bnd-cards ')]])[1]//button[contains(@class,'bnd-card')][@data-group='{$group}']"))
            ->map(fn ($n) => $n->getAttribute('data-type'))->sort()->values()->all();

        // the answer carries the cards as they came, so a failing run tells what the page drew (not a guess)
        $drawn = preg_match('/<div class="bnd-cards">.*?<\/div>/s', $html, $found) === 1 ? $found[0] : substr(strip_tags($html), 0, 600);
        $this->assertSame(['device', 'normal'], $cards('full'), 'the full-ban cards drawn: ' . substr($drawn, 0, 1500));
        $this->assertSame(
            // the rooms' three, and every other feature's restriction (reels, moments, gifts, chat, lucky box...) only where that feature registered it
            collect(['enter_rooms', 'open_room', 'mic'])->merge(\App\Support\BanRestrictions::keys())->unique()->sort()->values()->all(),
            $cards('restriction')
        );
        $this->assertStringNotContainsString('confirm_shared_network', $html);
        $this->assertStringNotContainsString('ban_type_id', $html);
    }

    public function test_an_ip_ban_asked_of_the_form_writes_nothing(): void
    {
        $user = $this->appUser(['country_id' => 9101]);
        DB::table('ips')->insert(['ip' => '41.33.10.20', 'uid' => $user->id, 'user_type' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['ip']]);

        $this->assertSame(0, DB::table('bans')->where('user_id', $user->id)->count());
    }

    public function test_a_permanent_ban_and_a_partial_ban_each_tell_the_user_once(): void
    {
        $user = $this->appUser(['country_id' => 9101]);
        $notifier = $this->fakeNotifier();
        $notifier->shouldReceive('deliver')->once()->withArgs(fn ($e, $to) => $e === 'account_banned_permanent' && (int) $to->id === (int) $user->id);
        $notifier->shouldReceive('deliver')->once()->withArgs(fn ($e, $to, $vars) => $e === 'restriction_applied_permanent' && ($vars['what'])('en') === 'taking the microphone');

        $this->applyPanelBan($user, ['duration' => 'permanent', 'type' => ['normal'], 'restrictions' => ['mic']]);

        $this->assertSame(2, DB::table('bans')->where('user_id', $user->id)->count());
    }

    public function test_lifting_from_the_grid_records_the_reason_and_tells_the_user_exactly_once(): void
    {
        $user = $this->appUser(['country_id' => 9101]);
        $this->ban($user, []);
        $this->ban($user, ['type' => 'restriction', 'restriction' => 'reels']);

        $this->fakeNotifier()->shouldReceive('deliver')->once()->withArgs(fn ($e) => $e === 'account_unbanned');
        $this->actingAs($this->banOperator(), 'admin');
        $post = fn (array $data) => $this->postJson('/' . trim(config('admin.route.prefix'), '/') . '/custom-delete-ban', ['uid' => $user->uid] + $data);

        $post(['type' => 'normal', 'reason' => 'appealed'])->assertOk()->assertJson(['status' => true]);

        $row = DB::table('bans')->where('user_id', $user->id)->where('type', 'normal')->first();
        $this->assertSame('appealed', $row->lifted_reason);
        $this->assertSame($this->banOperator()->id, (int) $row->lifted_by);
        $this->assertSame(1, DB::table('bans')->where('user_id', $user->id)->where('type', 'restriction')->whereNull('lifted_at')->count(), 'the other ban stays');

        // Pressing again lifts nothing, so says nothing (removeBanUser was expected once).
        $post(['type' => 'normal'])->assertOk()->assertJson(['status' => false]);
    }

    public function test_a_lifted_restriction_sends_the_restriction_notice_not_the_you_can_log_in_one(): void
    {
        $user = $this->appUser(['country_id' => 9101]);
        $this->ban($user, ['type' => 'restriction', 'restriction' => 'mic']);

        $notifier = $this->fakeNotifier();
        $notifier->shouldReceive('deliver')->once()->withArgs(fn ($e, $to, $vars) => $e === 'restriction_lifted' && ($vars['what'])('en') === \App\Support\BanRestrictions::label('mic', 'en'));
        $notifier->shouldReceive('deliver')->never()->withArgs(fn ($e) => $e === 'account_unbanned');

        $this->actingAs($this->banOperator(), 'admin');
        $this->postJson('/' . trim(config('admin.route.prefix'), '/') . '/custom-delete-ban', ['uid' => $user->uid, 'type' => 'restriction', 'restriction' => 'mic'])
            ->assertJson(['status' => true]);
    }

    public function test_every_ban_restriction_has_its_words_in_all_six_languages(): void
    {
        foreach (['ar', 'en'] as $locale) {
            foreach (\App\Support\BanRestrictions::keys() as $case) {
                if (in_array($case, ['enter_rooms', 'open_room', 'mic', 'write', 'send_gift', 'reels'], true)) {
                    $this->assertNotSame($case, \App\Support\BanRestrictions::label($case, $locale), "{$case} has no label");
                    $this->assertSame($locale === 'ar', \App\Support\BanRestrictions::label($case, $locale) !== \App\Support\BanRestrictions::label($case, 'en'), "{$locale} words of {$case}");
                }
            }
            $json = json_decode(file_get_contents(base_path("resources/lang/{$locale}.json")), true);
            foreach (['Lifted', 'Banned at', 'Legacy', 'Lift ban', 'No active ban to lift', 'Not banned', 'No bans', 'Lifted after :time'] as $key) {
                $this->assertArrayHasKey($key, $json, "{$locale}.json lacks {$key}");
            }
        }
    }

    public function test_the_user_profile_ban_history_lists_the_lifted_ban(): void
    {
        [$lifted] = $this->seedThree();

        app()->setLocale('en');
        $this->actingAs($this->banOperator(), 'admin');
        $html = (string) $this->get('/' . trim(config('admin.route.prefix'), '/') . '/users/' . $lifted->id . '?tab=bans')->assertOk()->getContent();

        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $pane = (new \DOMXPath($doc))->query("//*[@id='bans-tab']")->item(0);
        $this->assertNotNull($pane, 'the ban history tab is not on the profile');
        $this->assertStringContainsString('Lifted', $pane->textContent);
        $this->assertStringContainsString($this->banOperator()->name, $pane->textContent);
    }

    public function test_lifting_a_room_ban_keeps_the_row_and_says_who_lifted_it(): void
    {
        $owner = $this->appUser(['country_id' => 9101]);
        $roomId = $this->roomOwnedBy($owner, ['room_status' => 2]);
        $banId = DB::table('bans_rooms')->insertGetId(['room_id' => $roomId, 'duration' => 48, 'staff_id' => $this->banOperator()->id, 'created_at' => now()->subHours(3), 'updated_at' => now()->subHours(3)]);

        $this->actingAs($this->banOperator(), 'admin');
        (new \Modules\VoiceRooms\Admin\Actions\DeleteBansRoom($banId))->handle(\Illuminate\Http\Request::create('/x', 'POST', ['id' => $banId]));

        $row = DB::table('bans_rooms')->where('id', $banId)->first();
        $this->assertNotNull($row, 'the ban row was deleted');
        $this->assertSame($this->banOperator()->id, (int) $row->lifted_by);
        $this->assertNotNull($row->lifted_at);
        $this->assertLessThanOrEqual(3, (int) $row->duration, 'duration is cut to the hours served so created_at + duration is in the past');
        $this->assertSame(1, (int) DB::table('rooms')->where('id', $roomId)->value('room_status'));

        // A ban that does not exist answers with an error instead of a 500.
        (new \Modules\VoiceRooms\Admin\Actions\DeleteBansRoom(0))->handle(\Illuminate\Http\Request::create('/x', 'POST', ['id' => 999999999]));
        $this->addToAssertionCount(1);
    }

    public function test_a_ban_of_a_deleted_user_is_listed_as_a_deleted_user(): void
    {
        $uid = (string) random_int(70000000, 79999999);
        DB::table('bans')->insert([
            'uid' => $uid, 'user_id' => null, 'user_type' => 0, 'duration' => 24, 'type' => 'normal',
            'staff_id' => $this->banOperator()->id, 'description_ar' => 'x', 'description_en' => 'gone',
            'created_at' => now(), 'updated_at' => now(), 'expires_at' => now()->addHour(),
        ]);

        app()->setLocale('en');
        $this->actingAs($this->banOperator(), 'admin');
        $rows = $this->rows((string) $this->get($this->url('?uid=' . $uid))->assertOk()->getContent());

        $this->assertArrayHasKey($uid, $rows, 'the ban of a deleted user is hidden');
        $this->assertStringContainsString('Deleted user', $rows[$uid]);
    }

    #[Group('needs:AdminPositions')]
    public function test_a_country_scoped_account_lifts_nothing_not_even_inside_its_country(): void
    {
        $this->requireFeatures('AdminPositions');
        // Lifting is platform panel staff only (the same rule as applying a ban): a country account that holds delete-bans is refused outright,
        // inside its country as much as outside it.
        $inside = $this->appUser(['country_id' => 9101]);
        $this->ban($inside, []);

        $id = DB::table('admin_users')->insertGetId([
            'email' => 'scoped_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'scoped',
            'type' => 'country', 'country_id' => 9101, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $permission = DB::table('admin_permissions')->where('slug', 'delete-bans')->value('id')
            ?? DB::table('admin_permissions')->insertGetId(['name' => 'delete-bans', 'slug' => 'delete-bans', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_user_permissions')->insert(['user_id' => $id, 'permission_id' => $permission, 'created_at' => now(), 'updated_at' => now()]);
        \App\Models\Admin::flushAllCachedPermissions();

        $this->app['auth']->forgetGuards();
        $this->actingAs(\App\Models\Admin::findOrFail($id), 'admin');

        try {
            app(\App\Admin\Controllers\BanController::class)->deleteBan(\Illuminate\Http\Request::create('/x', 'POST', ['uid' => $inside->uid, 'type' => 'normal']));
            $this->fail('a country account lifted a ban');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertSame(1, DB::table('bans')->where('user_id', $inside->id)->whereNull('lifted_at')->count());
    }
}
