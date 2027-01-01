<?php

namespace Modules\Vip\Tests\Feature\WithStore\Regression;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Mall\Support\WareUsage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The owner's rule: a product a feature still gives as a prize is not deleted. Deleting a VIP level deletes the products it owns (get_type 1),
 * and the store refuses that delete while a prize holds one - but only when the row delete runs, and Encore's Form::destroy() removes the
 * level's two images (img, background_img) BEFORE it: a refused delete left the level in the panel with its images gone (the same order that
 * made the check in OVipController::destroy necessary). The question is asked before any file is touched.
 *
 * The prize feature here is a stand-in registered in the store's WareUsage place (what the ranking rewards do for real): it reports the wares
 * the test names. The linked store items (get_type 4/6) are only unlinked by the delete, never deleted, so they do not count.
 */
class VipLevelDeleteKeepsItsFilesWhileItsProductIsAPrizeTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    private const OWNER = 'qa_vip_level_prize';

    /** @var list<int> the products the stand-in prize feature reports as given */
    private array $prizeWares = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }

        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        Storage::fake('admin');

        $this->prizeWares = [];
        WareUsage::register(
            self::OWNER,
            fn (): string => 'QA prizes',
            fn (array $ids): array => array_map(
                fn (int $id): array => ['ware_id' => $id, 'reward' => 'QA top 1'],
                array_values(array_intersect($ids, $this->prizeWares))
            )
        );

        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-vlp-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-VLP', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]
            + (\Illuminate\Support\Facades\Schema::hasColumn('admin_users', 'country_id') ? ['country_id' => 0] : []));
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->actingAs(Admin::findOrFail($adminId), 'admin');
    }

    protected function tearDown(): void
    {
        WareUsage::forget(self::OWNER);

        parent::tearDown();
    }

    /** @return array{id:int, level:int, img:string, bg:string, owned:int} a level with its two image files on disk and the product it owns */
    private function level(): array
    {
        do {
            $level = random_int(100, 250);   // wares.level is tinyint unsigned
        } while (DB::table('o_vips')->where('level', $level)->exists());

        $img = 'ovip/qa-badge-' . uniqid() . '.png';
        $bg = 'ovip/qa-background-' . uniqid() . '.png';
        Storage::disk('admin')->put($img, 'fake-badge-bytes');
        Storage::disk('admin')->put($bg, 'fake-background-bytes');

        $id = DB::table('o_vips')->insertGetId([
            'level' => $level, 'name' => 'qa-vlp-' . uniqid(), 'price' => 100, 'expire' => 30,
            'img' => $img, 'background_img' => $bg, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $owned = DB::table('wares')->insertGetId([
            'name' => 'qa-vlp-own-' . uniqid(), 'get_type' => 1, 'type' => 4, 'level' => $level, 'price' => 0, 'expire' => 30,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['id' => $id, 'level' => $level, 'img' => $img, 'bg' => $bg, 'owned' => $owned];
    }

    /** @param array{id:int, level:int, img:string, bg:string, owned:int} $level */
    private function assertKept(array $level): void
    {
        $this->assertDatabaseHas('o_vips', ['id' => $level['id']]);
        $this->assertDatabaseHas('wares', ['id' => $level['owned']]);
        Storage::disk('admin')->assertExists($level['img']);
        Storage::disk('admin')->assertExists($level['bg']);
    }

    public function test_a_level_whose_product_is_a_prize_is_refused_and_keeps_both_images(): void
    {
        $level = $this->level();
        $this->prizeWares = [$level['owned']];

        $response = $this->delete("/admin/ovip/{$level['id']}");

        $response->assertStatus(200);
        $response->assertJson(['status' => false]);
        $message = (string) $response->json('message');
        $this->assertStringContainsString('#' . $level['owned'], $message, 'the admin is told which product');
        $this->assertStringContainsString('QA top 1', $message, 'and where it is used');
        $this->assertKept($level);
    }

    public function test_a_level_whose_product_nobody_uses_is_deleted_with_its_product(): void
    {
        $level = $this->level();

        $response = $this->delete("/admin/ovip/{$level['id']}");

        $response->assertStatus(200);
        $response->assertJson(['status' => true]);
        $this->assertDatabaseMissing('o_vips', ['id' => $level['id']]);
        $this->assertDatabaseMissing('wares', ['id' => $level['owned']]);
    }

    /** the used product stands in the first level of the batch, in the last one, or in the middle: whichever way, nothing of the batch is touched */
    public static function batchOrders(): array
    {
        return [
            'used in the first level' => [0],
            'used in the middle one' => [1],
            'used in the last level' => [2],
        ];
    }

    #[DataProvider('batchOrders')]
    public function test_a_batch_with_one_used_product_keeps_every_level_and_every_image(int $usedAt): void
    {
        $levels = [$this->level(), $this->level(), $this->level()];
        $this->prizeWares = [$levels[$usedAt]['owned']];

        $response = $this->delete('/admin/ovip/' . implode(',', array_column($levels, 'id')));

        $response->assertJson(['status' => false]);
        foreach ($levels as $level) {
            $this->assertKept($level);
        }
    }

    public function test_a_store_item_the_level_only_points_to_does_not_block_the_delete(): void
    {
        $level = $this->level();
        // a real store item the level was linked to (get_type 4): the delete unlinks it, it is never deleted, so a prize that holds it is no reason to refuse
        $linked = DB::table('wares')->insertGetId([
            'name' => 'qa-vlp-linked-' . uniqid(), 'get_type' => 4, 'type' => 4, 'level' => $level['level'], 'is_active_for_vip' => 1,
            'price' => 100, 'expire' => 30, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->prizeWares = [$linked];

        $response = $this->delete("/admin/ovip/{$level['id']}");

        $response->assertJson(['status' => true]);
        $this->assertDatabaseMissing('o_vips', ['id' => $level['id']]);
        $this->assertDatabaseHas('wares', ['id' => $linked, 'is_active_for_vip' => 0]);
        $this->assertNull(DB::table('wares')->where('id', $linked)->value('level'), 'unlinked, not deleted');
    }
}
