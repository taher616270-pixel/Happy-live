<?php

namespace Modules\Mall\Tests\Feature\Admin;

use App\Facades\CustomNotification;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * A client admin typed 9999999999999 in the price of a new frame and got "500 SERVER ERROR": wares.price is an unsigned INT
 * (max 4,294,967,295) and the form let any number through to the INSERT. The form (create, edit) and the in-cell edit must
 * answer with a message under the price field instead, and write nothing.
 */
class WarePriceLimitTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::fake(['*' => Http::response([], 200)]);
        CustomNotification::spy();
        Storage::fake('admin');
    }

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'wp-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'wp',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($id);
    }

    private function create(string $name, mixed $price)
    {
        return $this->actingAs($this->admin(), 'admin')->post('/admin/wares', [
            'name' => $name, 'type' => 4, 'get_type' => 4, 'price' => $price, 'expire' => 30, 'enable' => 'on',
            'show_img' => UploadedFile::fake()->image('p.png', 10, 10),
        ]);
    }

    public function test_a_price_above_the_column_is_refused_with_a_message_under_the_price_field_and_no_row(): void
    {
        $name = 'QA-price-big-' . uniqid();

        $response = $this->create($name, '9999999999999');

        $response->assertSessionHasErrors('price');
        $this->assertStringContainsString('4,294,967,295', session('errors')->first('price'));
        $this->assertSame(0, DB::table('wares')->where('name', $name)->count());
    }

    private function msg(string $locale): string
    {
        app()->setLocale($locale);

        return \Modules\Mall\Admin\Controllers\WareController::priceMessages()['max'];
    }

    public function test_the_message_exists_in_arabic_and_english(): void
    {
        $this->assertSame('السعر أكبر من الحد المسموح (4,294,967,295). غيّر الرقم.', $this->msg('ar'));
        $this->assertSame('The price is above the allowed limit (4,294,967,295). Change the number.', $this->msg('en'));
    }

    public function test_a_negative_or_non_numeric_price_is_refused_too(): void
    {
        foreach (['-5', 'abc'] as $bad) {
            $name = 'QA-price-bad-' . uniqid();
            $this->create($name, $bad)->assertSessionHasErrors('price');
            $this->assertSame(0, DB::table('wares')->where('name', $name)->count(), $bad);
        }
    }

    public function test_the_biggest_value_the_column_takes_and_an_ordinary_price_save(): void
    {
        foreach (['4294967295', '250', '12.50'] as $ok) {
            $name = 'QA-price-ok-' . uniqid();
            $this->create($name, $ok)->assertSessionHasNoErrors();
            $this->assertSame(1, DB::table('wares')->where('name', $name)->count(), $ok);
        }
    }

    public function test_the_in_cell_edit_refuses_a_price_above_the_column_and_keeps_the_old_one(): void
    {
        $id = DB::table('wares')->insertGetId([
            'name' => 'QA-price-inline', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4,
            'price' => 100, 'expire' => 7, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $admin = $this->admin();
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        $this->actingAs($admin, 'admin')->putJson("/admin/wares/{$id}", ['_editable' => 1, 'name' => 'price', 'value' => '9999999999999'], $ajax)
            ->assertJson(['status' => false]);
        $this->assertSame(100, (int) DB::table('wares')->where('id', $id)->value('price'));

        $this->actingAs($admin, 'admin')->putJson("/admin/wares/{$id}", ['_editable' => 1, 'name' => 'price', 'value' => '300'], $ajax)
            ->assertJson(['status' => true]);
        $this->assertSame(300, (int) DB::table('wares')->where('id', $id)->value('price'));
    }
}
