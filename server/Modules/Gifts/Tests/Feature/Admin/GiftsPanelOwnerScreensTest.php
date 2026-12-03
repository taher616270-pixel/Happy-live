<?php

namespace Modules\Gifts\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Gifts\Support\GiftLedger\LedgerNames;
use Modules\Gifts\Support\GiftsMenuLayout;
use Tests\Concerns\DetectsAdminExceptionPanel;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The owner opened the gifts screen of a fresh install (2026-11-08) and found no way to add a gift: the grid called disableCreateButton() and drew
 * its only "create" link inside the tab of a category, so on "All" (the only tab of an empty server) there was none. The same screen had no search,
 * no filter, a header "enable" that read "possible/disabled", and Gift Settings / the lucky reports stood outside the Gifts section of the sidebar.
 *
 * The permission was never the cause: the position "admin" holds create-gift from the install (read below).
 */
class GiftsPanelOwnerScreensTest extends TestCase
{
    use DatabaseTransactions;
    use DetectsAdminExceptionPanel;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\AppFeature::query()->updateOrCreate(['slug' => 'gifts'], ['status' => 1, 'name' => 'gifts']);
        \Illuminate\Support\Facades\Cache::forget('app_feature_status_gifts');
        config(['app.debug' => true]);
        app()->setLocale('en');

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-gifts-panel-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-GIFTS-PANEL', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs(Admin::find($adminId), 'admin');
    }

    private function category(string $title, string $type = 'normal', int $sort = 1): int
    {
        return (int) DB::table('gift_categories')->insertGetId([
            'title' => json_encode(['en' => $title]), 'type' => $type, 'sort' => $sort, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function page(string $uri): string
    {
        $response = $this->get($uri);
        $response->assertStatus(200);
        $this->assertNoAdminExceptionPanel($response, $uri);

        return $response->getContent();
    }

    public function test_the_list_has_an_add_a_gift_button_on_every_tab_even_when_it_is_empty(): void
    {
        $this->assertStringContainsString('gifts/create', $this->page('/admin/gifts'));
        $this->assertStringContainsString('Add a gift', $this->page('/admin/gifts'));

        $cat = $this->category('QA-Hearts');
        $html = $this->page('/admin/gifts?filter=' . $cat);
        $this->assertStringContainsString('gifts/create?category=' . $cat, $html, 'the button of a category tab opens the form on that category');
    }

    public function test_there_is_a_tab_per_category_after_all_and_a_search_and_filters(): void
    {
        $a = $this->category('QA-Tab-A', 'normal', 1);
        $b = $this->category('QA-Tab-B', 'normal', 2);
        $html = $this->page('/admin/gifts');

        $this->assertMatchesRegularExpression('/<span>All<\/span>.*<span>QA-Tab-A<\/span>.*<span>QA-Tab-B<\/span>/s', $html, 'All first, then a tab per category in order');
        $this->assertStringContainsString('Search by gift name', $html);
        $this->assertStringContainsString('gift_category_id', $html, 'the category filter');
        $this->assertStringNotContainsString('possible/disabled', $html);
    }

    public function test_an_empty_category_tab_is_an_empty_list_not_a_filter_and_clear_filters_stays_on_the_tab(): void
    {
        $a = $this->category('QA-Empty-Tab', 'normal', 1);
        $this->category('QA-Other-Tab', 'normal', 2);

        $html = $this->page('/admin/gifts?filter=' . $a);
        $this->assertStringContainsString('pnl-tabs', $html, 'the strip is the kit one');
        $this->assertStringNotContainsString('class="nav nav-tabs"', $html);
        $this->assertStringNotContainsString('No results match', $html, 'the open tab is where the admin is, not a filter');

        $searched = $this->page('/admin/gifts?filter=' . $a . '&__search__=zzz-nothing');
        $this->assertStringContainsString('No results match', $searched, 'a real search is still a filter');
        $this->assertMatchesRegularExpression('/href="[^"]*filter=' . $a . '(&|")/', $searched, 'Clear filters keeps the tab');
        $this->assertStringNotContainsString('__search__=zzz', $this->clearHref($searched));
    }

    public function test_the_open_category_tab_is_the_only_one_marked_active(): void
    {
        $a = $this->category('QA-Active-Tab', 'normal', 1);
        $this->category('QA-Idle-Tab', 'normal', 2);

        $html = $this->page('/admin/gifts?filter=' . $a);
        $this->assertMatchesRegularExpression('/class="[^"]*pnl-tab is-active[^"]*"[^>]*><span>QA-Active-Tab<\/span>/', $html);
        $this->assertDoesNotMatchRegularExpression('/is-active[^>]*><span>(All|QA-Idle-Tab)<\/span>/', $html);

        $all = $this->page('/admin/gifts');
        $this->assertMatchesRegularExpression('/is-active[^>]*><span>All<\/span>/', $all, 'with no filter the All tab is the open one');
    }

    public function test_the_gift_summary_tabs_are_the_kit_strip_drawn_before_the_grid_and_the_open_one_is_marked(): void
    {
        $html = $this->page('/admin/gift-summary?filter=monthly_ranking');
        $this->assertStringNotContainsString('class="nav nav-tabs"', $html);
        $strip = strpos($html, 'class="pnl-tabs');
        $this->assertNotFalse($strip);
        $this->assertLessThan(strpos($html, '<table') ?: PHP_INT_MAX, $strip, 'tabs come before the grid');
        $this->assertMatchesRegularExpression('/pnl-tab is-active[^>]*><span>Monthly Ranking<\/span>/', $html, 'the open tab is marked');
    }

    private function clearHref(string $html): string
    {
        return preg_match('/<a[^>]*href="([^"]*)"[^>]*>\s*Clear filters/i', $html, $m) ? html_entity_decode($m[1]) : '';
    }

    public function test_a_tab_lists_only_its_category_and_the_search_and_status_filters_narrow_it(): void
    {
        $a = $this->category('QA-Tab-A', 'normal', 1);
        $b = $this->category('QA-Tab-B', 'normal', 2);
        $row = fn (string $name, int $cat, int $enable) => DB::table('gifts')->insert(['name' => $name, 'gift_category_id' => $cat, 'type' => 1, 'enable' => $enable, 'price' => 5, 'sort' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $row('QA-rose', $a, 1);
        $row('QA-tulip', $a, 0);
        $row('QA-car', $b, 1);

        $inA = $this->page('/admin/gifts?filter=' . $a);
        $this->assertStringContainsString('QA-rose', $inA);
        $this->assertStringContainsString('QA-tulip', $inA);
        $this->assertStringNotContainsString('QA-car', $inA);

        $found = $this->page('/admin/gifts?__search__=rose');
        $this->assertStringContainsString('QA-rose', $found);
        $this->assertStringNotContainsString('QA-car', $found);

        $off = $this->page('/admin/gifts?enable=0');
        $this->assertStringContainsString('QA-tulip', $off);
        $this->assertStringNotContainsString('QA-rose', $off);
    }

    public function test_the_order_of_a_gift_is_edited_in_its_cell(): void
    {
        $a = $this->category('QA-Tab-A');
        $id = DB::table('gifts')->insertGetId(['name' => 'QA-order', 'gift_category_id' => $a, 'type' => 1, 'enable' => 1, 'price' => 5, 'sort' => 4, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertStringContainsString('editable', $this->page('/admin/gifts'), 'the sort cell is editable');
        $this->put('/admin/gifts/' . $id, ['sort' => 2, '_edit_inline' => 1], ['X-Requested-With' => 'XMLHttpRequest'])->assertStatus(200);
        $this->assertSame(2, (int) DB::table('gifts')->where('id', $id)->value('sort'));
    }

    public function test_the_status_switch_changes_the_status_and_nothing_else(): void
    {
        $cat = $this->category('QA-Switch');
        $id = DB::table('gifts')->insertGetId(['name' => 'QA-switch', 'gift_category_id' => $cat, 'type' => 1, 'enable' => 1, 'price' => 9, 'sort' => 3, 'img' => 'a.png', 'created_at' => now(), 'updated_at' => now()]);

        $html = $this->page('/admin/gifts');
        $this->assertStringContainsString('data-ajax-toggle', $html, 'the kit switch of the list');
        $this->assertStringContainsString('data-url="' . admin_url('gifts/' . $id) . '"', $html);

        $this->putJson('/admin/gifts/' . $id, ['enable' => 0])->assertOk()->assertJson(['status' => true]);

        $row = DB::table('gifts')->where('id', $id)->first();
        $this->assertSame(0, (int) $row->enable);
        $this->assertSame($cat, (int) $row->gift_category_id, 'the category is not read from a request that does not carry it');
        $this->assertSame(3, (int) $row->sort);
        $this->assertSame('a.png', $row->img);
    }

    /** an employee who holds exactly these slugs (not the wildcard) */
    private function employeeWith(array $slugs): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-gifts-emp-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-EMP', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('qa-gifts-emp-' . uniqid());
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $pid = DB::table('admin_permissions')->where('slug', $slug)->value('id');
            $this->assertNotNull($pid, $slug);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::find($adminId);
    }

    private function gift(string $name, int $cat, array $more = []): int
    {
        return (int) DB::table('gifts')->insertGetId($more + ['name' => $name, 'gift_category_id' => $cat, 'type' => 1, 'enable' => 1, 'price' => 5, 'sort' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function sortOf(int $id): int
    {
        return (int) DB::table('gifts')->where('id', $id)->value('sort');
    }

    public function test_dragging_the_rows_of_a_category_saves_the_new_order(): void
    {
        $cat = $this->category('QA-Drag');
        $a = $this->gift('QA-drag-1', $cat, ['sort' => 1]);
        $b = $this->gift('QA-drag-2', $cat, ['sort' => 2]);
        $c = $this->gift('QA-drag-3', $cat, ['sort' => 3]);
        $foreign = $this->gift('QA-foreign', $this->category('QA-Other'), ['sort' => 9]);
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        $this->post('/admin/gifts/sort-update', ['category_id' => $cat, '_sort' => [['id' => $c, 'sort' => 1], ['id' => $a, 'sort' => 2], ['id' => $b, 'sort' => 3], ['id' => $foreign, 'sort' => 1]]], $ajax)
            ->assertOk()->assertJson(['status' => true]);

        $this->assertSame([2, 3, 1], [$this->sortOf($a), $this->sortOf($b), $this->sortOf($c)], 'the order of the category changed in the table');
        $this->assertSame(9, $this->sortOf($foreign), 'a row of another category is not ordered by this save');

        // a save that names no category is refused, not "saved"
        $this->post('/admin/gifts/sort-update', ['_sort' => [['id' => $a, 'sort' => 1]]], $ajax)->assertStatus(422);
        $this->assertSame(2, $this->sortOf($a));
    }

    public function test_an_employee_who_can_only_browse_cannot_order_toggle_or_edit_a_gift(): void
    {
        $cat = $this->category('QA-Emp');
        $a = $this->gift('QA-emp', $cat, ['price' => 7, 'sort' => 4]);
        $this->actingAs($this->employeeWith(['browse-gift']), 'admin');
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        $this->post('/admin/gifts/sort-update', ['category_id' => $cat, '_sort' => [['id' => $a, 'sort' => 1]]], $ajax)->assertForbidden();
        $this->put('/admin/gifts/' . $a, ['enable' => 0], $ajax)->assertForbidden();
        $this->put('/admin/gifts/' . $a, ['sort' => 1, '_edit_inline' => 1], $ajax)->assertForbidden();
        $this->post('/admin/gifts/clear-cache', [], $ajax)->assertForbidden();

        $row = DB::table('gifts')->where('id', $a)->first();
        $this->assertSame([1, 4, 7], [(int) $row->enable, (int) $row->sort, (int) $row->price]);
    }

    public function test_an_employee_who_can_edit_may_toggle_and_order(): void
    {
        $cat = $this->category('QA-Emp2');
        $a = $this->gift('QA-emp2', $cat, ['sort' => 4]);
        $this->actingAs($this->employeeWith(['browse-gift', 'edit-gift']), 'admin');
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        $this->put('/admin/gifts/' . $a, ['enable' => 0], $ajax)->assertOk();
        $this->assertSame(0, (int) DB::table('gifts')->where('id', $a)->value('enable'));
        $this->post('/admin/gifts/sort-update', ['category_id' => $cat, '_sort' => [['id' => $a, 'sort' => 1]]], $ajax)->assertOk();
        $this->assertSame(1, $this->sortOf($a));
    }

    public function test_the_inline_cell_edits_the_order_only(): void
    {
        $cat = $this->category('QA-Inline');
        $other = $this->category('QA-Inline-2');
        $a = $this->gift('QA-inline', $cat, ['price' => 7, 'sort' => 4]);
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        foreach ([['gift_category_id' => $other], ['price' => 1], ['enable' => 0], ['sort' => 3, 'price' => 1]] as $extra) {
            $this->put('/admin/gifts/' . $a, $extra + ['_edit_inline' => 1], $ajax)->assertStatus(422);
        }
        $row = DB::table('gifts')->where('id', $a)->first();
        $this->assertSame([$cat, 7, 1, 4], [(int) $row->gift_category_id, (int) $row->price, (int) $row->enable, (int) $row->sort]);

        $this->put('/admin/gifts/' . $a, ['sort' => 2, '_edit_inline' => 1], $ajax)->assertOk();
        $this->assertSame(2, $this->sortOf($a));
    }

    public function test_a_gift_the_weekly_job_retired_shows_as_off(): void
    {
        $cat = $this->category('QA-Retired');
        $on = $this->gift('QA-on', $cat, ['enable' => 1]);
        $retired = $this->gift('QA-retired', $cat, ['enable' => 2, 'sort' => 2]);

        $html = $this->page('/admin/gifts?filter=' . $cat);
        $this->assertMatchesRegularExpression('/data-url="[^"]*gifts\/' . $on . '"[^>]*aria-label="[^"]*" checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/data-url="[^"]*gifts\/' . $retired . '"[^>]*aria-label="[^"]*" checked/', $html);
    }

    public function test_a_tab_of_a_category_that_is_not_there_shows_all_and_a_script_in_a_title_is_escaped(): void
    {
        $cat = $this->category('<script>alert(1)</script>');
        $this->gift('QA-visible', $cat);

        $html = $this->page('/admin/gifts?filter=999999');
        $this->assertStringContainsString('QA-visible', $html, 'a category that does not exist falls back to All');
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_a_gift_that_is_switched_off_is_not_charged_in_coins(): void
    {
        $user = \App\Models\User::factory()->create(['coin_balance' => 1000]);
        $gift = new \Modules\Gifts\Entities\Gift(['name' => 'QA-off', 'price' => 10, 'type' => 1, 'vip_level' => 0]);
        $gift->id = 987654;
        $payment = new \Modules\Gifts\Services\GiftPayment(app(\Modules\Gifts\Services\UpdateUserWhenSendGift::class));

        foreach ([0, 2] as $enable) {
            $gift->enable = $enable;
            try {
                $payment->charge($user, $gift, 1, 1, 10);
                $this->fail('a gift with enable ' . $enable . ' was charged');
            } catch (\Modules\Gifts\Exceptions\GiftNotSendableException) {
                $this->assertSame(1000, (int) $user->fresh()->coin_balance, 'nothing was taken');
            }
        }
    }

    public function test_a_page_the_admin_arranged_stays_and_a_page_of_another_feature_keeps_its_place(): void
    {
        if (! \App\Support\SchemaProbe::hasColumn('admin_menu', 'arranged')) {
            $this->markTestSkipped('this server has no admin_menu.arranged');
        }
        DB::table('admin_menu')->whereIn('uri', GiftsMenuLayout::ORDER)->delete();
        DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Gifts')->whereNull('uri')->delete();
        $section = DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 900, 'title' => 'Gifts', 'icon' => 'fa-gift', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);
        $leaf = fn (string $uri, int $order, int $arranged = 0) => DB::table('admin_menu')->insert(['parent_id' => $section, 'order' => $order, 'title' => $uri, 'icon' => 'x', 'uri' => $uri, 'arranged' => $arranged, 'created_at' => now(), 'updated_at' => now()]);

        // one page the admin placed by hand: nothing is moved
        $leaf('gift-settings', 1, 1);
        $leaf('gifts', 2);
        GiftsMenuLayout::arrange();
        $this->assertSame(['gift-settings', 'gifts'], DB::table('admin_menu')->where('parent_id', $section)->orderBy('order')->pluck('uri')->all());

        // a page of another feature in the section sits before the settings
        DB::table('admin_menu')->where('parent_id', $section)->delete();
        $leaf('gift-settings', 1);
        $leaf('qa-other-feature-page', 2);
        $leaf('gifts', 3);
        GiftsMenuLayout::arrange();
        $this->assertSame(['gifts', 'qa-other-feature-page', 'gift-settings'], DB::table('admin_menu')->where('parent_id', $section)->orderBy('order')->pluck('uri')->all());
    }

    public function test_a_switched_off_gift_still_in_the_bag_is_sent_from_the_bag(): void
    {
        $user = \App\Models\User::factory()->create(['coin_balance' => 1000]);
        foreach ([0, 2] as $enable) {
            $gift = \Modules\Gifts\Entities\Gift::factory()->create(['name' => 'QA-bag-off-' . $enable, 'price' => 10, 'type' => 1, 'vip_level' => 0, 'enable' => $enable]);
            DB::table('user_gifts')->insert(['user_id' => $user->id, 'gift_id' => $gift->id, 'quantity' => 3, 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $payment = new \Modules\Gifts\Services\GiftPayment(app(\Modules\Gifts\Services\UpdateUserWhenSendGift::class));

            $payment->charge($user, $gift->fresh(), 'bag', 2, 20);

            $this->assertSame(1, (int) DB::table('user_gifts')->where('user_id', $user->id)->where('gift_id', $gift->id)->value('quantity'), 'the bag paid for it: 3 - 2 = 1 (enable ' . $enable . ')');
            $this->assertSame(1000, (int) $user->fresh()->coin_balance, 'a bag send takes no coins');
        }
    }

    public function test_the_same_gift_is_refused_for_coins(): void
    {
        $user = \App\Models\User::factory()->create(['coin_balance' => 1000]);
        $gift = \Modules\Gifts\Entities\Gift::factory()->create(['name' => 'QA-coin-off', 'price' => 10, 'type' => 1, 'vip_level' => 0, 'enable' => 0]);
        DB::table('user_gifts')->insert(['user_id' => $user->id, 'gift_id' => $gift->id, 'quantity' => 3, 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $payment = new \Modules\Gifts\Services\GiftPayment(app(\Modules\Gifts\Services\UpdateUserWhenSendGift::class));

        try {
            $payment->charge($user, $gift->fresh(), 'coin', 1, 10);
            $this->fail('a switched-off gift was paid for in coins');
        } catch (\Modules\Gifts\Exceptions\GiftNotSendableException) {
            $this->assertSame(1000, (int) $user->fresh()->coin_balance, 'nothing was taken');
            $this->assertSame(3, (int) DB::table('user_gifts')->where('user_id', $user->id)->where('gift_id', $gift->id)->value('quantity'), 'the bag is untouched');
        }
    }

    public function test_a_category_needs_only_its_title_in_the_default_language(): void
    {
        $default = \App\Models\Language::defaultCode();
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        $this->post('/admin/gift-categories', ['title_text' => 'QA-only-title', '_token' => csrf_token()], $ajax);
        $row = DB::table('gift_categories')->where('title', 'like', '%QA-only-title%')->first();
        $this->assertNotNull($row, 'saved with a title and nothing else');
        $this->assertSame('normal', $row->type, 'the type defaults to normal');
        $this->assertNotNull($row->sort, 'the order is numbered');

        $before = DB::table('gift_categories')->count();
        $this->post('/admin/gift-categories', ['title_text' => '   ', 'type' => 'normal', '_token' => csrf_token()], $ajax);
        $this->assertSame($before, DB::table('gift_categories')->count(), 'a category without a title in the default language is not saved');
    }

    public function test_no_arabic_text_of_the_gifts_or_the_lucky_gifts_is_colloquial(): void
    {
        $words = 'مش|دي|ده|اللي|عشان|لسه|كده|مفيش|زرار|بيشتغل|بيقفل|بتتبعت|بيحدد|بيستناها|بيدوس|بتتحكم|بيقلّل|بيقلل|بتدّي|بيراقب|بيرجع|قد إيه|فاضي|فاضية|كتير|أوي|دلوقتي|بتفضل|بتتدار|بيتحكم|بيبعت|بياخد|بيكسب';
        $colloquial = '/(?<![\x{0621}-\x{064A}])(' . $words . ')(?![\x{0621}-\x{064A}])/u';
        $offenders = [];

        $texts = [];
        foreach (['Gifts', 'LuckyGifts'] as $module) {
            $base = base_path("Modules/{$module}/Resources/lang");
            foreach ((array) json_decode((string) file_get_contents($base . '/ar.json'), true) as $key => $value) {
                $texts[$module . ' ar.json ' . mb_substr((string) $key, 0, 30)] = (string) $value;
            }
            foreach (glob($base . '/ar/*.php') ?: [] as $file) {
                foreach ((array) require $file as $key => $value) {
                    $texts[$module . ' ' . basename($file) . ' ' . $key] = (string) $value;
                }
            }
            $listing = json_decode((string) file_get_contents(base_path("Modules/{$module}/market/listing.json")), true);
            array_walk_recursive($listing['t']['ar'], function ($v, $k) use (&$texts, $module) {
                $texts[$module . ' market ' . $k . mb_substr((string) $v, 0, 12)] = (string) $v;
            });
        }
        foreach ($texts as $where => $text) {
            if (preg_match($colloquial, $text, $m) === 1) {
                $offenders[] = $where . ' => ' . $m[1];
            }
        }

        $this->assertSame([], $offenders, 'colloquial Arabic: the texts are simplified Modern Standard Arabic');
    }

    public function test_editing_a_category_with_the_order_left_empty_keeps_its_order_and_a_wrong_type_is_refused(): void
    {
        $default = \App\Models\Language::defaultCode();
        $id = $this->category('QA-Edit-Order', 'normal', 7);
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        $this->put('/admin/gift-categories/' . $id, ['title_text' => 'QA-Edit-Order-2', 'type' => 'normal', 'sort' => '', '_token' => csrf_token()], $ajax);
        $row = DB::table('gift_categories')->where('id', $id)->first();
        $this->assertSame(7, (int) $row->sort, 'an empty order keeps the order the category has');
        $this->assertStringContainsString('QA-Edit-Order-2', (string) $row->title, 'the edit itself was saved');

        $this->put('/admin/gift-categories/' . $id, ['title_text' => 'QA-Edit-Order-3', 'type' => 'zzz', 'sort' => 7, '_token' => csrf_token()], $ajax);
        $row = DB::table('gift_categories')->where('id', $id)->first();
        $this->assertSame('normal', $row->type, 'a type that is not one of the four is not stored');
        $this->assertStringNotContainsString('QA-Edit-Order-3', (string) $row->title);
    }

    public function test_the_form_asks_for_a_category_first_when_there_is_none(): void
    {
        DB::table('gift_categories')->delete();
        $html = $this->page('/admin/gifts/create');

        $this->assertStringContainsString('Make a category first', $html);
        $this->assertStringContainsString('admin/gift-categories', $html);
        $this->assertStringNotContainsString('name="show_img"', $html, 'no form without a category');
    }

    public function test_the_form_has_name_price_category_images_order_and_status_and_the_name_and_the_price_are_required(): void
    {
        $cat = $this->category('QA-Hearts');
        $html = $this->page('/admin/gifts/create?category=' . $cat);

        foreach (['name="name"', 'name="price"', 'name="gift_category_id"', 'name="img"', 'name="show_img"', 'name="sort"', 'name="enable"'] as $field) {
            $this->assertStringContainsString($field, $html, $field);
        }
        $this->assertMatchesRegularExpression('/<option value="' . $cat . '"[^>]*selected/', $html, 'the category of the tab is the chosen one');

        // a gift with a name and a price (at least 1) is saved
        $this->post('/admin/gifts', ['name' => 'QA-only-name', 'price' => '1', 'gift_category_id' => $cat, '_token' => csrf_token()])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('gifts')->where('name', 'QA-only-name')->count());

        // without the price it is not
        $this->post('/admin/gifts', ['name' => 'QA-no-price', 'gift_category_id' => $cat, '_token' => csrf_token()])->assertSessionHasErrors('price');
        $this->assertSame(0, DB::table('gifts')->where('name', 'QA-no-price')->count());

        // and a gift without a name is not
        $this->post('/admin/gifts', ['name' => '', 'price' => '5', 'gift_category_id' => $cat, '_token' => csrf_token()])->assertSessionHasErrors('name');
    }

    public function test_the_detail_page_and_the_list_count_the_times_sent_from_the_log_and_name_the_animation_card(): void
    {
        $cat = $this->category('QA-Uses');
        $id = $this->gift('QA-Used', $cat, ['use_count' => 0, 'show_img' => 'gifts/qa.svga', 'image_type' => 'svga']);
        foreach ([4200, 17] as $units) {
            DB::table('gift_logs')->insert([
                'giftId' => $id, 'giftName' => 'QA-Used', 'giftNum' => $units, 'giftPrice' => 5, 'sender_id' => 1, 'receiver_id' => 2, LedgerNames::OWNER_COLUMN => 2,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $detail = $this->page('/admin/gifts/' . $id);
        $this->assertStringContainsString('4,217', $detail, 'the detail page counts what was sent, the counter column says 0');
        $this->assertStringContainsString('Animation', $detail, 'the animation has its own card');
        $this->assertStringNotContainsString('show_img', $detail);
        $this->assertStringNotContainsString('(img)', $detail);

        $this->assertStringContainsString('4,217', $this->page('/admin/gifts?filter=' . $cat), 'and so does the list');
    }

    public function test_the_position_admin_holds_the_gift_permissions_after_the_install(): void
    {
        foreach (['browse-gift', 'create-gift', 'edit-gift', 'delete-gift', 'browse-gift-categories'] as $slug) {
            $id = DB::table('admin_permissions')->where('slug', $slug)->value('id');
            $this->assertNotNull($id, "{$slug} is planted by the install");
            $this->assertTrue(
                DB::table('permission_types')->where('permission_id', $id)->where('type', 'admin')->exists(),
                "{$slug} belongs to the admin position"
            );
        }
    }

    public function test_the_gifts_section_of_the_sidebar_is_in_order_with_the_settings_last_and_strays_move_in(): void
    {
        DB::table('admin_menu')->whereIn('uri', GiftsMenuLayout::ORDER)->delete();
        DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Gifts')->whereNull('uri')->delete();

        $row = fn (int $parent, string $title, string $uri, int $order) => DB::table('admin_menu')->insertGetId([
            'parent_id' => $parent, 'order' => $order, 'title' => $title, 'icon' => 'fa-gift', 'uri' => $uri, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $section = DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 900, 'title' => 'Gifts', 'icon' => 'fa-gift', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);
        // the order the installer leaves (settings third) and the two strays of the old migrations at the top level
        $row($section, 'Gifts', 'gifts', 1);
        $row($section, 'Gift Categories', 'gift-categories', 2);
        $row($section, 'Gift Settings', 'gift-settings', 3);
        $row($section, 'Gift Summary', 'gift-summary', 4);
        $reports = $row(0, 'Lucky Gifts Reports', 'lucky-gift-reports', 901);
        $lucky = $row($section, 'Lucky Gift Settings', 'lucky-gift-settings', 5);

        GiftsMenuLayout::arrange();

        $this->assertSame(
            ['gifts', 'gift-categories', 'gift-summary', 'lucky-gift-reports', 'lucky-gift-settings', 'gift-settings'],
            DB::table('admin_menu')->where('parent_id', $section)->orderBy('order')->pluck('uri')->all()
        );
        $this->assertSame($section, (int) DB::table('admin_menu')->where('id', $reports)->value('parent_id'), 'the stray row went inside the section');

        $this->assertSame(0, GiftsMenuLayout::arrange(), 'a second run changes nothing');
    }

    public function test_a_section_the_admin_arranged_by_hand_is_left_alone(): void
    {
        if (! \App\Support\SchemaProbe::hasColumn('admin_menu', 'arranged')) {
            $this->markTestSkipped('this server has no admin_menu.arranged');
        }
        DB::table('admin_menu')->whereIn('uri', GiftsMenuLayout::ORDER)->delete();
        DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Gifts')->whereNull('uri')->delete();
        $section = DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 900, 'title' => 'Gifts', 'icon' => 'fa-gift', 'uri' => null, 'arranged' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_menu')->insert(['parent_id' => $section, 'order' => 1, 'title' => 'Gift Settings', 'icon' => 'x', 'uri' => 'gift-settings', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_menu')->insert(['parent_id' => $section, 'order' => 2, 'title' => 'Gifts', 'icon' => 'x', 'uri' => 'gifts', 'created_at' => now(), 'updated_at' => now()]);

        GiftsMenuLayout::arrange();

        $this->assertSame(['gift-settings', 'gifts'], DB::table('admin_menu')->where('parent_id', $section)->orderBy('order')->pluck('uri')->all());
    }
}
