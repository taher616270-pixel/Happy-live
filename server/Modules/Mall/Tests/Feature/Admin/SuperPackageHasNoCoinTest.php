<?php

namespace Modules\Mall\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * #682 (owner decision 2026-10-07): a super package built on the admin panel never holds coins; coins live in event rewards
 * only. The option is gone from the form AND the store/update refuse a coin item sent by hand (the hidden option is not the guard).
 */
class SuperPackageHasNoCoinTest extends TestCase
{
    use \Modules\Mall\Tests\Support\RequiresFeatures;

    protected array $needsFeatures = ['Profile'];

    use ProvisionsAdminRbac, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        \Modules\Mall\Tests\Support\FixturePackageRewardKinds::install(fn ($end) => $this->beforeApplicationDestroyed($end));
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }
        if (! \Illuminate\Support\Facades\Schema::hasTable('super_package_rewards')) {
            $this->markTestSkipped('needs the feature that owns the super package installed');
        }

        Cache::flush();
        DB::table('admin_users')->where('id', 1)->delete();
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-682-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA 682', 'type' => 'employee',
            ...(\Illuminate\Support\Facades\Schema::hasColumn('admin_users', 'country_id') ? ['country_id' => 0] : []), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::findOrFail($id), 'admin');
    }

    private function package(): int
    {
        return (int) DB::table('super_package_rewards')->insertGetId(['title' => 'QA-682-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function items(int $package): int
    {
        return DB::table('package_rewards')->where('super_package_id', $package)->count();
    }

    public function test_the_create_form_has_no_coin_option_and_says_where_coins_live(): void
    {
        $html = $this->get('/admin/super-package-rewards/create')->assertOk()->getContent();

        $this->assertStringContainsString(__('Coins are in event rewards only'), $html);
        $this->assertStringNotContainsString('value="coin"', $html);
        $this->assertStringNotContainsString('name="target3"', $html, 'the coin amount field is still on the form');
        $this->assertStringContainsString('value="vip"', $html, 'the other types are untouched');
    }

    public static function coinSpellings(): array
    {
        return ['coin' => ['coin'], 'coins' => ['coins']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('coinSpellings')]
    public function test_a_coin_item_sent_by_hand_is_refused_with_422_in_words_and_nothing_is_written(string $type): void
    {
        $package = $this->package();

        $response = $this->putJson('/admin/super-package-rewards/' . $package, [
            'title' => 'edited', 'type' => $type, 'target3' => 500, 'expire' => 5, 'action' => 'add_continue',
        ]);
        $response->assertStatus(422);
        $this->assertSame(__('Coins are in event rewards only'), $response->json('errors.type.0'));
        $this->assertSame(0, $this->items($package));

        $before = DB::table('super_package_rewards')->count();
        $this->postJson('/admin/super-package-rewards', ['title' => 'new', 'type' => $type, 'target3' => 500, 'expire' => 5])->assertStatus(422);
        $this->assertSame($before, DB::table('super_package_rewards')->count(), 'a package was created around a coin item');
    }

    public function test_a_vip_item_is_still_added(): void
    {
        $package = $this->package();

        $this->put('/admin/super-package-rewards/' . $package, [
            'title' => 'edited', 'type' => 'vip', 'target2' => 9, 'expire' => 5, 'quantity' => 2, 'action' => 'add_continue',
        ]);

        $this->assertSame(1, $this->items($package));
        $this->assertSame('vip', DB::table('package_rewards')->where('super_package_id', $package)->value('type'));
    }
    public static function itemTypesWithoutTheirItem(): array
    {
        return ['ware' => ['ware'], 'vip' => ['vip'], 'badge' => ['badge']];
    }

    /** #695: type=ware with no ware chosen used to be saved (only "add & continue" asked for the item). */
    #[\PHPUnit\Framework\Attributes\DataProvider('itemTypesWithoutTheirItem')]
    public function test_an_item_type_with_no_item_is_refused_on_a_plain_save_too(string $type): void
    {
        $package = $this->package();
        $title = 'QA-695-' . uniqid();

        $this->put('/admin/super-package-rewards/' . $package, ['title' => $title, 'type' => $type, 'expire' => 1]);

        $this->assertSame(0, $this->items($package));
        $this->assertNotSame($title, DB::table('super_package_rewards')->where('id', $package)->value('title'), 'the package was saved around an empty item');
    }

    public function test_a_save_with_no_reward_type_at_all_still_edits_the_package(): void
    {
        $package = $this->package();
        $title = 'QA-695-plain-' . uniqid();

        $this->put('/admin/super-package-rewards/' . $package, ['title' => $title]);

        $this->assertSame($title, DB::table('super_package_rewards')->where('id', $package)->value('title'));
        $this->assertSame(0, $this->items($package));
    }
    public static function typeWithAStaleValueInAnotherTypesField(): array
    {
        return [
            'vip, stale ware field' => ['vip', 'target2', 'target1'],
            'ware, stale vip field' => ['ware', 'target1', 'target2'],
            'badge, stale ware field' => ['badge', 'target5', 'target1'],
        ];
    }

    /** #699: the saved item is the one of the chosen type, whatever an old hidden field of another type still carries */
    #[\PHPUnit\Framework\Attributes\DataProvider('typeWithAStaleValueInAnotherTypesField')]
    public function test_the_item_saved_is_the_field_of_the_chosen_type_not_the_first_field_that_carries_a_value(string $type, string $own, string $stale): void
    {
        $package = $this->package();

        $this->put('/admin/super-package-rewards/' . $package, [
            'title' => 'edited', 'type' => $type, $own => 777, $stale => 111, 'expire' => 5, 'quantity' => 1, 'action' => 'add_continue',
        ]);

        $row = DB::table('package_rewards')->where('super_package_id', $package)->first();
        $this->assertNotNull($row, 'nothing saved');
        $this->assertSame($type, $row->type);
        $this->assertSame('777', (string) $row->target, 'the stale value of another type was saved as the item');
    }

    public function test_a_type_whose_own_field_is_empty_is_refused_even_when_another_types_field_is_full(): void
    {
        $package = $this->package();

        $this->put('/admin/super-package-rewards/' . $package, [
            'title' => 'edited', 'type' => 'vip', 'target1' => 111, 'expire' => 5, 'quantity' => 1,
        ]);

        $this->assertSame(0, $this->items($package));
    }
    public function test_the_form_has_one_expire_and_one_quantity_input(): void
    {
        $html = $this->get('/admin/super-package-rewards/create')->assertOk()->getContent();

        $this->assertSame(1, preg_match_all('/name="expire"/', $html), 'repeated expire inputs: PHP keeps the last one posted');
        $this->assertSame(1, preg_match_all('/name="quantity"/', $html), 'repeated quantity inputs: PHP keeps the last one posted');
    }

    /** #702: what the operator typed for the chosen type is what is saved, with the other types' copies posted empty */
    public function test_a_vip_created_with_expire_30_saves_30_whatever_other_copies_are_posted(): void
    {
        $package = $this->package();

        // the shape a browser posted before: the chosen type's value and the other blocks' hidden copies
        $this->put('/admin/super-package-rewards/' . $package, [
            'title' => 'edited', 'type' => 'vip', 'target2' => 9, 'expire' => 30, 'quantity' => 4, 'action' => 'add_continue',
        ]);

        $row = DB::table('package_rewards')->where('super_package_id', $package)->first();
        $this->assertSame(30, (int) $row->expire);
        $this->assertSame(4, (int) $row->quantity);
    }

    public function test_editing_the_package_again_adds_the_new_item_with_its_own_expire(): void
    {
        $package = $this->package();

        $this->put('/admin/super-package-rewards/' . $package, ['title' => 'a', 'type' => 'vip', 'target2' => 9, 'expire' => 30, 'quantity' => 1, 'action' => 'add_continue']);
        $this->put('/admin/super-package-rewards/' . $package, ['title' => 'a', 'type' => 'vip', 'target2' => 10, 'expire' => 45, 'quantity' => 2, 'action' => 'add_continue']);

        $this->assertSame([30, 45], DB::table('package_rewards')->where('super_package_id', $package)->orderBy('id')->pluck('expire')->map(fn ($v) => (int) $v)->all());
    }

    public function test_the_dedication_reads_the_expire_and_quantity_the_form_saved(): void
    {
        $package = $this->package();
        $this->put('/admin/super-package-rewards/' . $package, ['title' => 'a', 'type' => 'vip', 'target2' => 9, 'expire' => 30, 'quantity' => 4, 'action' => 'add_continue']);

        // DedicateSuperPackageRewardAction copies PackageReward->expire / ->quantity (expire / no_reward): the row the form wrote
        $row = DB::table('package_rewards')->where('super_package_id', $package)->first();
        $this->assertSame([30, 4], [(int) $row->expire, (int) $row->quantity]);
    }
}
