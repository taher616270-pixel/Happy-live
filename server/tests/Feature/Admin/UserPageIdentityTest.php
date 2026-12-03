<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Admin\Support\PanelSlots;
use App\Admin\Support\ProfileFacts;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Concerns\WithoutFeatureSlots;
use Tests\TestCase;

/**
 * The admin's user page (admin/users/{id}) and list: the plain id comes first, then the photo and the name, then the public number a feature
 * adds; the head holds the identity and the presence only, so the email and the registration date are on the page once; the cover of the head is a
 * slot a feature fills.
 */
class UserPageIdentityTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions, WithoutFeatureSlots;

    protected function setUp(): void
    {
        parent::setUp();
        // what the base draws: the identity lines of a feature open on this machine (the runner opens every module) would be counted as the base's
        $this->withoutFeatureSlots(ProfileFacts::IDENTITY);
    }

    private function administrator(): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-up-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function person(string $uid = '7700123'): int
    {
        return (int) DB::table('users')->insertGetId([
            'name' => 'Zed Person', 'email' => 'zed-' . uniqid() . '@example.test', 'uid' => $uid . random_int(10, 99),
            'created_at' => '2026-03-04 05:06:07', 'updated_at' => now(), 'lan' => 'en',
        ]);
    }

    private function page(int $id): string
    {
        return $this->actingAs($this->administrator(), 'admin')->get('/admin/users/' . $id)->assertOk()->getContent();
    }

    public function test_the_id_is_drawn_before_the_name_and_the_head_has_no_details(): void
    {
        $id = $this->person();
        $email = (string) DB::table('users')->where('id', $id)->value('email');
        $html = $this->page($id);

        $head = substr($html, (int) strpos($html, 'pnl-profile__main'), 2500);
        $this->assertGreaterThan(strpos($head, 'pnl-profile__name'), strpos($head, 'pnl-ident__row--id'), 'the identity card is under the name');
        $this->assertMatchesRegularExpression('/pnl-ident__k">ID:<\/bdi> <bdi dir="ltr" class="pnl-num">' . $id . '<\/bdi>/', $head, 'the first line is: ID and the number');
        $this->assertStringNotContainsString('pnl-ident__row--extra', $html, 'no second line without an add-on that gives one');
        $this->assertStringNotContainsString('pnl-profile__num', $html, 'the old chip at the edge is gone');

        $this->assertSame(1, substr_count($html, '>' . $email . '<'), 'the email is shown once (the edit form holds it in an input, which is not a display)');
        $this->assertSame(1, substr_count($html, '2026-03-04'), 'the registration date is on the page once');
    }

    public function test_a_login_blocked_user_shows_the_badge_in_the_head_once_and_no_status_card(): void
    {
        $id = $this->person();
        DB::table('users')->where('id', $id)->update(['status' => 0]);
        $html = $this->page($id);

        $head = substr($html, (int) strpos($html, 'pnl-profile__main'), 3000);
        $this->assertStringContainsString(__('Login blocked'), $head);
        $this->assertSame(1, substr_count($html, __('Login blocked')), 'the state is drawn once');
        $this->assertStringNotContainsString(__('Account status'), $html);
    }

    public function test_an_addon_line_follows_the_id_under_the_name_in_its_own_words(): void
    {
        $id = $this->person('8831952');
        $number = '8831952' . $id;
        PanelSlots::register(ProfileFacts::IDENTITY, 'qa_number', 'qa', ['label' => fn () => 'Public number', 'value' => fn ($u) => '8831952' . $u->id, 'screens' => ['profile']]);
        try {
            $html = $this->page($id);
            $this->assertMatchesRegularExpression('/pnl-ident__row--id.*?<\/div>\s*<div class="pnl-ident__row pnl-ident__row--extra">(?:<bdi dir="auto">)?<bdi dir="auto" class="pnl-ident__k">Public number:<\/bdi> <bdi dir="ltr" class="pnl-num">' . $number . '<\/bdi>/s', $html, 'ID, then the add-on line, one under the other');
            $this->assertGreaterThan(strpos($html, 'pnl-profile__name'), strpos($html, 'pnl-ident__row--extra'), 'under the name');
            $this->assertSame([['Public number', $number]], ProfileFacts::identity(\App\Models\User::findOrFail($id), 'profile'));
            $this->assertSame([], ProfileFacts::identity(\App\Models\User::findOrFail($id), 'card'), 'a screen the entry does not name');
            $this->assertSame([], ProfileFacts::identity(null, 'profile'));
        } finally {
            PanelSlots::forget(ProfileFacts::IDENTITY, 'qa_number');
        }
        $this->assertStringNotContainsString('pnl-ident__row--extra', $this->page($id), 'the add-on gone, the base draws the ID only');
    }

    public function test_a_card_line_isolates_the_value_and_keeps_the_colon_with_its_label(): void
    {
        $id = $this->person('8831952');
        PanelSlots::register(ProfileFacts::IDENTITY, 'qa_card', 'qa', ['label' => fn () => 'UID', 'value' => fn ($u) => '8831952' . $u->id, 'screens' => ['card']]);
        try {
            $this->actingAs($this->administrator(), 'admin');
            $html = (new \App\Admin\Presenters\UserPresenter())->adminUserCard(\App\Models\User::findOrFail($id));
            $this->assertMatchesRegularExpression('/<bdi dir="auto" class="pnl-ident__k">UID:<\/bdi> <bdi dir="ltr" id="auc-id-' . $id . '-1">8831952' . $id . '<\/bdi>/', $html, 'label and its colon are one isolate, the number an LTR isolate');
        } finally {
            PanelSlots::forget(ProfileFacts::IDENTITY, 'qa_card');
        }
    }

    public function test_the_base_texts_name_no_uid_in_the_identity_card(): void
    {
        $id = $this->person();
        $html = $this->page($id);
        $this->assertStringNotContainsString('pnl-ident__row--uid', $html);
        // the identity card only: the page also carries the edit dialog, whose UID field is named UID on purpose
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $cards = (new \DOMXPath($dom))->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' pnl-ident ')]");
        $this->assertGreaterThan(0, $cards->length, 'the page draws the identity card');
        foreach ($cards as $card) {
            $this->assertStringNotContainsString('UID', $card->textContent, 'the identity card says ID, never UID');
        }
    }

    public function test_the_cover_slot_is_drawn_in_the_head_and_a_bad_link_is_dropped(): void
    {
        $id = $this->person();
        $this->assertStringNotContainsString('pnl-profile__cover"><img', $this->page($id), 'no feature, a plain band');

        PanelSlots::register(ProfileFacts::COVER, 'qa_cover', 'qa', ['url' => fn ($u) => 'https://img.example.test/cover-' . $u->id . '.jpg', 'screens' => ['profile']]);
        try {
            $this->assertStringContainsString('<img src="https://img.example.test/cover-' . $id . '.jpg"', $this->page($id));
            PanelSlots::register(ProfileFacts::COVER, 'qa_cover', 'qa', ['url' => fn ($u) => 'javascript:alert(1)']);
            $this->assertStringNotContainsString('javascript:alert', $this->page($id));
        } finally {
            PanelSlots::forget(ProfileFacts::COVER, 'qa_cover');
        }
    }

    public function test_the_list_has_the_id_column_before_the_user_column(): void
    {
        $this->person();
        $html = $this->actingAs($this->administrator(), 'admin')->get('/admin/users')->assertOk()->getContent();
        $thead = substr($html, (int) strpos($html, '<thead'), 1500);
        $this->assertLessThan(strpos($thead, 'column-name'), strpos($thead, 'column-id'), 'the id column is first');
    }

    public function test_the_id_column_is_as_wide_as_its_number_and_starts_at_the_start_edge(): void
    {
        $this->person();
        $html = $this->actingAs($this->administrator(), 'admin')->get('/admin/users')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<th class="column-id"/', $html, 'the header cell of the id column carries the class the rule is written for');
        $this->assertMatchesRegularExpression('/<td data-label="[^"]*" class="column-id"/', $html);
        $this->assertMatchesRegularExpression('/\.pnl-table th\.column-id,\.pnl-table td\.column-id\{width:1%;min-width:4rem;white-space:nowrap;text-align:start\}/', $html, 'one kit rule narrows it, with no share of the table');
        $rule = substr($html, (int) strpos($html, '.pnl-table th.column-id') - 40, 40);
        $this->assertStringContainsString('min-width:721px', $rule, 'on a phone the stacked row keeps its own layout');
    }

    private function withCover(array $entry, callable $run): void
    {
        PanelSlots::register(ProfileFacts::COVER, 'qa_cover', 'qa', $entry + ['screens' => ['profile']]);
        try {
            $run();
        } finally {
            PanelSlots::forget(ProfileFacts::COVER, 'qa_cover');
        }
    }

    public function test_three_cover_pictures_are_a_carousel_with_arrows_and_dots_and_the_first_one_opens(): void
    {
        $id = $this->person();
        $links = ['/storage/images/c1.jpg', 'https://cdn.example.test/c2.jpg', '/storage/images/c3.jpg'];
        $this->withCover(['urls' => fn () => array_merge($links, ['javascript:alert(1)', ''])], function () use ($id, $links): void {
            $html = $this->page($id);
            $band = substr($html, (int) strpos($html, 'pnl-profile__cover'), 4000);

            $this->assertSame(3, substr_count($band, 'pnl-cover__slide" role="group"'), 'a picture per link; the unsafe and the empty one are dropped');
            foreach ($links as $link) {
                $this->assertStringContainsString('<img src="' . $link . '"', $band);
            }
            $this->assertLessThan(strpos($band, 'c2.jpg'), strpos($band, 'c1.jpg'), 'in the order the feature gave');
            $this->assertSame(3, substr_count($band, 'data-cover-dot='));
            $this->assertStringContainsString('data-cover-go="-1"', $band);
            $this->assertStringContainsString('data-cover-go="1"', $band);
            $this->assertStringContainsString('class="pnl-cover__dot is-active" data-cover-dot="0"', $band, 'the first picture is the shown one');
            $this->assertStringNotContainsString('javascript:alert', $html);
        });
    }

    public function test_the_carousel_controls_are_one_look_the_first_arrow_is_disabled_and_rtl_puts_previous_at_the_right(): void
    {
        $id = $this->person();
        $this->withCover(['urls' => fn () => ['/storage/images/c1.jpg', '/storage/images/c2.jpg']], function () use ($id): void {
            $html = $this->actingAs($this->administrator(), 'admin')->get('/admin/users/' . $id . '?locale=ar')->assertOk()->getContent();
            $this->assertStringContainsString('dir="rtl"', $html);
            $this->assertMatchesRegularExpression('/data-cover-go="-1" aria-disabled="true"/', $html, 'on the first picture "previous" is disabled for assistive tech');
            $this->assertDoesNotMatchRegularExpression('/data-cover-go="1" aria-disabled/', $html, 'and "next" is live');
        });

        $css = (string) file_get_contents(public_path('css/panel-kit.css'));
        $this->assertStringContainsString('.pnl-cover__go--prev{inset-inline-start:12px}', $css, 'previous sits at the start edge: the right one in RTL');
        $this->assertStringContainsString('.pnl-cover__go--next{inset-inline-end:12px}', $css, 'next at the end edge: the left one in RTL');
        $this->assertStringContainsString('[dir=rtl] .pnl-cover__go i{transform:scaleX(-1)}', $css, 'the chevrons turn with the direction');
        $this->assertMatchesRegularExpression('/\.pnl-cover__go\[aria-disabled=true\]\{opacity:\.35/', $css, 'a disabled arrow is lighter');
        $this->assertMatchesRegularExpression('/\.pnl-cover__dots\{[^}]*border-radius:999px;background:color-mix\(in srgb,var\(--shadow-ink\) 40%,transparent\)/', $css, 'the dots sit on a dark translucent pill (the shadow ink of the look)');

        $js = (string) file_get_contents(public_path('js/panel-kit.js'));
        $this->assertStringContainsString("g.setAttribute('aria-disabled', 'true')", $js, 'the arrows follow the shown picture');
        $this->assertStringContainsString("if (btn.getAttribute('aria-disabled') === 'true') return;", $js, 'a disabled arrow does nothing');
    }

    public function test_one_picture_has_no_controls_and_no_picture_keeps_the_default_background(): void
    {
        $id = $this->person();
        $this->withCover(['url' => fn () => '/storage/images/only.jpg'], function () use ($id): void {
            $html = $this->page($id);
            $this->assertStringContainsString('<img src="/storage/images/only.jpg"', $html, 'the older single url still works, and a path of the storage passes SafeUrl');
            $this->assertStringNotContainsString('data-cover-go', $html);
            $this->assertStringNotContainsString('pnl-cover__dots', $html);
        });
        $this->withCover(['urls' => fn () => []], function () use ($id): void {
            $html = $this->page($id);
            $this->assertStringNotContainsString('data-pnl-cover', $html);
            $this->assertStringContainsString('class="pnl-profile__cover"></div>', $html, 'the plain band stays; the kit draws its gradient');
        });
    }

    public function test_the_covers_come_from_the_first_entry_that_has_some(): void
    {
        $id = $this->person();
        PanelSlots::register(ProfileFacts::COVER, 'qa_a', 'qa', ['urls' => fn () => [], 'order' => 1]);
        PanelSlots::register(ProfileFacts::COVER, 'qa_b', 'qa', ['urls' => fn () => ['/storage/images/b.jpg'], 'order' => 2]);
        try {
            $this->assertSame(['/storage/images/b.jpg'], ProfileFacts::covers(\App\Models\User::findOrFail($id), 'profile'));
            $this->assertSame([], ProfileFacts::covers(null, 'profile'));
        } finally {
            PanelSlots::forget(ProfileFacts::COVER, 'qa_a');
            PanelSlots::forget(ProfileFacts::COVER, 'qa_b');
        }
    }
}
