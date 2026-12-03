<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature\Regression;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Exceptions\GiftNotSendableException;
use Modules\Gifts\Repositories\GiftRepository;
use Modules\Gifts\Services\GiftContext;
use Modules\Gifts\Services\GiftPayment;
use Modules\Gifts\Services\SendGiftService;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The owner saved a gift (EEE) with no price, then edited it and set one: the panel showed the price and the app showed 0.
 *
 * Why the app showed 0: the app keeps the gift catalogue in an HTTP cache of its own and drops it only when app-check says the gifts changed
 * (cache_update.gifts, the app's copy against the stamp gifts_update_at). GiftObserver moved that stamp for the on/off switch and the animation only,
 * so a price edit reached the panel and the server's own cache but never the phones.
 *
 * What a gift with no price does: the sender is charged nothing and every receiver is credited nothing (a diamond is a share of the price), so nobody
 * gets coins out of it; but it is a gift that is free to send, and nobody decided that. A gift is sold for at least one coin: the form refuses less, a send of
 * less is refused, and the catalogue does not offer it.
 */
final class GiftPriceReachesThePhonesAndIsNeverZeroTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function stamp(): int
    {
        return (int) settings()->get('gifts_update_at');
    }

    public function test_a_price_change_moves_the_stamp_the_phones_compare_with_theirs(): void
    {
        $gift = Gift::factory()->create(['enable' => 1, 'price' => 0]);
        settings()->set('gifts_update_at', 1);

        $gift->update(['price' => 500]);

        $this->assertGreaterThan(1, $this->stamp(), 'a price edit must tell the phones the catalogue changed');
    }

    public function test_every_field_a_phone_shows_moves_the_stamp_and_a_field_it_does_not_show_does_not(): void
    {
        $changes = ['name' => 'Rose2', 'e_name' => 'Rose two', 'price' => 777, 'sort' => 9, 'vip_level' => 3, 'img' => 'gifts/new.png', 'show_img' => 'gifts/new.svga', 'show_img2' => 'gifts/two.svga', 'image_type' => 'svga', 'music_gift' => 1, 'enable' => 0];
        foreach ($changes as $field => $value) {
            $gift = Gift::factory()->create(['enable' => 1]);
            settings()->set('gifts_update_at', 1);

            $gift->update([$field => $value]);

            $this->assertGreaterThan(1, $this->stamp(), "a change of {$field} must move the stamp");
        }

        $gift = Gift::factory()->create(['enable' => 1]);
        settings()->set('gifts_update_at', 1);
        $gift->update(['use_count' => 40]);
        $this->assertSame(1, $this->stamp(), 'a counter no phone shows leaves the stamp alone');
    }

    public function test_a_gift_with_no_price_is_not_sent_for_coins_and_charges_nothing(): void
    {
        $gift = Gift::factory()->create(['price' => 0, 'type' => 2, 'enable' => 1]);
        $sender = User::factory()->create(['coin_balance' => 1000]);

        try {
            app(GiftPayment::class)->charge($sender, $gift, 2, 1, 0);
            $this->fail('a gift that costs nothing was sent for coins');
        } catch (GiftNotSendableException) {
        }

        $this->assertSame(1000, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'));
        $this->assertSame(0, DB::table('gift_logs')->where('giftId', $gift->id)->count());
    }

    public function test_what_a_free_gift_would_pay_its_receivers_is_nothing_so_there_is_no_hole_in_the_coins(): void
    {
        \App\Support\FeatureCalls::register('gift_place.qa_price', 'gifts', fn () => ['id_column' => 'real_id']);
        $gift = Gift::factory()->create(['price' => 0, 'type' => 2, 'enable' => 1]);
        $sender = User::factory()->create();
        $receiver = User::factory()->create(['total_diamond_received' => 0]);

        DB::transaction(fn () => (new SendGiftService())->send(GiftContext::at('qa_price', 5, []), $gift, 3, $sender, new EloquentCollection([$receiver])));

        $rows = DB::table('gift_logs')->where('giftId', $gift->id)->get();
        $this->assertSame([0.0], $rows->pluck('giftPrice')->map(fn ($v) => (float) $v)->unique()->values()->all(), 'the row books no value');
        $this->assertSame(0.0, (float) $rows->sum('receiver_obtain'), 'and the receiver obtains nothing from it');
    }

    public function test_the_catalogue_does_not_offer_a_gift_with_no_price(): void
    {
        $free = Gift::factory()->create(['price' => 0, 'enable' => 1, 'name' => 'FREE-ONE']);
        $sold = Gift::factory()->create(['price' => 10, 'enable' => 1, 'name' => 'SOLD-ONE']);
        \App\Support\TaggedCache::flush(['gifts']);

        $ids = app(GiftRepository::class)->getByCategory(null, null)->pluck('id')->all();

        $this->assertContains($sold->id, $ids);
        $this->assertNotContains($free->id, $ids);
    }

    public function test_the_gift_form_refuses_no_price_and_zero_and_accepts_one(): void
    {
        \App\Models\AppFeature::query()->updateOrCreate(['slug' => 'gifts'], ['status' => 1, 'name' => 'gifts']);
        \Illuminate\Support\Facades\Cache::forget('app_feature_status_gifts');
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-gift-price-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-GIFT-PRICE', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($adminId), 'admin');
        $category = (int) DB::table('gift_categories')->insertGetId(['title' => json_encode(['en' => 'Hearts']), 'type' => 'normal', 'sort' => 1, 'created_at' => now(), 'updated_at' => now()]);

        foreach (['', '0'] as $price) {
            $this->post('/admin/gifts', ['name' => 'PRICELESS', 'price' => $price, 'gift_category_id' => $category, 'sort' => 1, 'enable' => 'on']);
            $this->assertSame(0, Gift::query()->where('name', 'PRICELESS')->count(), "a price of '{$price}' was accepted");
        }

        $this->post('/admin/gifts', ['name' => 'PRICED', 'price' => '1', 'gift_category_id' => $category, 'sort' => 1, 'enable' => 'on']);
        $this->assertSame(1, Gift::query()->where('name', 'PRICED')->count(), 'a price of 1 is the least that is accepted');
    }
}
