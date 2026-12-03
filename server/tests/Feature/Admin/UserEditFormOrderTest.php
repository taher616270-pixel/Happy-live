<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Admin\Support\PanelSlots;
use App\Admin\Support\UserFormFields;
use App\Models\Admin;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The edit form of a user (admin/users/{id}/edit and the dialog of his page): a fixed order of sections - the picture in the narrow column,
 * then the name and what says who he is, the email and what finds him, the password, the details (the gender), the pictures last - so an
 * add-on's field enters at its place; no "View" button on top; and the gender the panel saves is the gender that is read back.
 */
class UserEditFormOrderTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    private function administrator(): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-fo-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function person(?int $gender = null): int
    {
        return (int) DB::table('users')->insertGetId([
            'name' => 'Zed Person', 'email' => 'zed-' . uniqid() . '@example.test', 'gender' => $gender,
            'created_at' => now(), 'updated_at' => now(), 'lan' => 'en',
        ]);
    }

    /** an add-on's field: a text input named $name, in $section */
    private function register(string $key, string $name, string $section, int $order = 10): void
    {
        PanelSlots::register(UserFormFields::PLACE, $key, 'qa', [
            'apply' => fn ($form) => $form->text($name, $name),
            'screens' => ['users'], 'section' => $section, 'order' => $order,
        ]);
    }

    public function test_the_fields_come_in_the_fixed_order_and_the_picture_is_the_narrow_column(): void
    {
        $id = $this->person();
        // registered in the wrong order on purpose: the section decides, not the registration
        $this->register('qa_cover', 'qa_cover', 'profile');
        $this->register('qa_number', 'qa_number', 'contact');
        $this->register('qa_bio', 'qa_bio', 'identity');
        $this->register('qa_photo', 'qa_photo', 'media');
        try {
            $html = $this->actingAs($this->administrator(), 'admin')->get("/admin/users/{$id}/edit")->assertOk()->getContent();
            $at = fn (string $input): int|false => strpos($html, 'name="' . $input . '"');

            $this->assertNotFalse($at('qa_photo'));
            $order = ['qa_photo', 'name', 'qa_bio', 'email', 'qa_number', 'password', 'gender', 'qa_cover'];
            $positions = array_map($at, $order);
            $this->assertNotContains(false, $positions, 'every field is on the page: ' . implode(',', $order));
            $sorted = $positions;
            sort($sorted);
            $this->assertSame($sorted, $positions, 'photo, name, bio under it, email, the number after it, password, gender, cover last');
            $this->assertStringContainsString('pnl-fcols pnl-fcols--aside', $html, 'the picture has a narrow column of its own');
        } finally {
            foreach (['qa_cover', 'qa_number', 'qa_bio', 'qa_photo'] as $key) {
                PanelSlots::forget(UserFormFields::PLACE, $key);
            }
        }
    }

    public function test_no_picture_field_means_one_column(): void
    {
        $id = $this->person();
        $html = $this->actingAs($this->administrator(), 'admin')->get("/admin/users/{$id}/edit")->assertOk()->getContent();

        $this->assertStringNotContainsString('pnl-fcols--aside', $html);
        $this->assertLessThan(strpos($html, 'name="email"'), strpos($html, 'name="name"'));
        $this->assertLessThan(strpos($html, 'name="password"'), strpos($html, 'name="email"'));
    }

    public function test_the_edit_page_has_no_view_button_on_top(): void
    {
        $id = $this->person();
        $html = $this->actingAs($this->administrator(), 'admin')->get("/admin/users/{$id}/edit")->assertOk()->getContent();

        $this->assertStringNotContainsString('/admin/users/' . $id . '" class="btn', $html);
        $this->assertDoesNotMatchRegularExpression('/<a[^>]+href="[^"]*\/admin\/users\/' . $id . '"[^>]*>\s*(<i[^>]*><\/i>)?\s*' . preg_quote(__('View'), '/') . '/u', $html, 'the View tool is off');
    }

    /** the values the app itself sends and reads: 0 = female, 1 = male (ProfileNameRequest: integer, in:0,1) */
    public function test_the_panel_saves_the_gender_it_shows_and_reads_it_back(): void
    {
        $admin = $this->administrator();
        $id = $this->person();

        foreach ([[1, 'male'], [0, 'female'], [1, 'male']] as [$value, $word]) {
            $this->actingAs($admin, 'admin')->put("/admin/users/{$id}", ['name' => 'Zed Person', 'gender' => (string) $value, '_method' => 'PUT'])->assertStatus(302);

            $this->assertSame($value, (int) DB::table('users')->where('id', $id)->value('gender'), "the panel saved {$word}");
            $this->assertSame($value, UserPayload::value(null, 'gender', \App\Models\User::findOrFail($id), null), "the app reads {$word}");

            $page = $this->actingAs($admin, 'admin')->get("/admin/users/{$id}/edit")->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/name="gender"[^>]*value="' . $value . '"[^>]*checked|checked[^>]*name="gender"[^>]*value="' . $value . '"/', $page, "the form shows {$word} ticked");
        }
    }

    public function test_a_user_without_a_gender_has_none_ticked_and_saving_the_form_does_not_make_him_female(): void
    {
        $admin = $this->administrator();
        $id = $this->person();
        $page = $this->actingAs($admin, 'admin')->get("/admin/users/{$id}/edit")->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/name="gender"[^>]*checked/', $page);

        $this->actingAs($admin, 'admin')->put("/admin/users/{$id}", ['name' => 'Renamed', '_method' => 'PUT'])->assertStatus(302);
        $this->assertNull(DB::table('users')->where('id', $id)->value('gender'), 'a form saved without a gender leaves it as it was');
    }
}
