<?php

namespace Modules\Mall\Tests\Feature\Admin;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Mall\Exceptions\WareInUseException;
use Modules\Mall\Models\Ware;
use Modules\Mall\Support\WareUsage;
use Modules\Mall\Tests\Support\LogsInAsWareDeleter;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner decision 2026-11-04: a product another feature still gives as a prize cannot be deleted; the admin is told where (feature and prize),
 * removes it there, and then the delete goes through. The store names no feature: a feature registers in WareUsage, and the test plays one.
 */
class WareInUseDeleteTest extends TestCase
{
    use DatabaseTransactions;
    use LogsInAsWareDeleter;
    use ProvisionsAdminRbac;

    private const OWNER = 'qa_prize_feature';

    /** @var list<int> the products the pretend feature still hands out */
    private array $inUse = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the real MySQL test DB');
        }

        $this->openTheStoreAndLogInAsWareDeleter();

        WareUsage::register(
            self::OWNER,
            fn (): string => 'QA prize screen',
            fn (array $ids): array => array_map(
                fn (int $id): array => ['ware_id' => $id, 'reward' => 'Weekly top 1', 'url' => 'https://example.test/qa-prizes/' . $id],
                array_values(array_intersect($ids, $this->inUse))
            )
        );
    }

    protected function tearDown(): void
    {
        WareUsage::forget(self::OWNER);
        parent::tearDown();
    }

    private function ware(array $extra = []): int
    {
        return $this->qaWare($extra);
    }

    public function test_a_product_a_feature_still_uses_is_refused_and_says_where(): void
    {
        $id = $this->ware();
        $this->inUse = [$id];

        $response = $this->delete("/admin/wares/{$id}");

        $response->assertStatus(200);
        $response->assertJson(['status' => false]);
        $message = $response->json('message');
        $this->assertStringContainsString("#{$id}", $message);
        $this->assertStringContainsString('QA prize screen', $message);
        $this->assertStringContainsString('Weekly top 1', $message);
        $this->assertStringContainsString('https://example.test/qa-prizes/' . $id, $message);
        $this->assertStringNotContainsString('mall::', $message, 'the refusal must be a translated sentence, not a missing key');
        $this->assertDatabaseHas('wares', ['id' => $id]);
    }

    public function test_after_the_feature_lets_go_the_product_is_deleted(): void
    {
        $id = $this->ware();
        $this->inUse = [$id];
        $this->delete("/admin/wares/{$id}")->assertJson(['status' => false]);

        $this->inUse = [];
        $response = $this->delete("/admin/wares/{$id}");

        $response->assertStatus(200);
        $response->assertJson(['status' => true]);
        $this->assertDatabaseMissing('wares', ['id' => $id]);
    }

    public function test_a_batch_delete_is_all_or_nothing(): void
    {
        $blocked = $this->ware();
        $innocent = $this->ware();
        $this->inUse = [$blocked];

        $response = $this->delete("/admin/wares/{$innocent},{$blocked}");

        $response->assertJson(['status' => false]);
        $this->assertStringContainsString("#{$blocked}", $response->json('message'));
        $this->assertDatabaseHas('wares', ['id' => $blocked]);
        $this->assertDatabaseHas('wares', ['id' => $innocent]);
    }

    public function test_a_batch_of_unused_products_is_deleted(): void
    {
        $a = $this->ware();
        $b = $this->ware();

        $this->delete("/admin/wares/{$a},{$b}")->assertJson(['status' => true]);

        $this->assertDatabaseMissing('wares', ['id' => $a]);
        $this->assertDatabaseMissing('wares', ['id' => $b]);
    }

    public function test_a_refused_delete_leaves_the_files_of_the_product(): void
    {
        Storage::fake('admin');
        $path = 'images/qa-wiu-' . uniqid() . '.png';
        Storage::disk('admin')->put($path, 'bytes');
        $id = $this->ware(['show_img' => $path]);
        $this->inUse = [$id];

        $this->delete("/admin/wares/{$id}")->assertJson(['status' => false]);

        Storage::disk('admin')->assertExists($path);
    }

    public function test_a_zero_padded_id_does_not_walk_past_the_guard(): void
    {
        $id = $this->ware();
        $this->inUse = [$id];

        $this->delete('/admin/wares/0' . $id)->assertJson(['status' => false]);

        $this->assertDatabaseHas('wares', ['id' => $id]);
    }

    public function test_deleting_the_row_directly_is_refused_too(): void
    {
        $id = $this->ware();
        $this->inUse = [$id];

        try {
            Ware::find($id)->delete();
            $this->fail('the row delete went through');
        } catch (WareInUseException $e) {
            $this->assertStringContainsString('QA prize screen', $e->getMessage());
        }
        $this->assertDatabaseHas('wares', ['id' => $id]);

        $this->inUse = [];
        Ware::find($id)->delete();
        $this->assertDatabaseMissing('wares', ['id' => $id]);
    }

    public function test_the_product_that_is_switched_off_is_asked_the_same_way_and_nothing_else_changes(): void
    {
        $off = $this->ware(['enable' => 0]);
        $this->inUse = [$off];
        $this->delete("/admin/wares/{$off}")->assertJson(['status' => false]);

        $this->inUse = [];
        $this->delete("/admin/wares/{$off}")->assertJson(['status' => true]);
    }

    /** owner decision 2026-11-04: a product that is switched off is still granted as a prize; only its delete is refused while used */
    public function test_a_switched_off_product_is_still_granted_as_a_prize(): void
    {
        $off = $this->ware(['enable' => 0]);
        $userId = (int) DB::table('users')->insertGetId(['name' => 'WIU-user', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertTrue(\App\Support\FeatureCalls::call('wares.grant', false, $userId, $off, 5, null, 'reward'));
        $this->assertSame(1, DB::table('packs')->where('user_id', $userId)->where('target_id', $off)->count());
        $this->assertTrue(\App\Support\FeatureCalls::call('wares.exists', false, $off));
    }

    public function test_the_store_with_no_registered_feature_deletes_as_before(): void
    {
        // the registry is emptied for this test only (other features that booted keep their entry for the tests after it)
        $property = new \ReflectionProperty(WareUsage::class, 'users');
        $property->setAccessible(true);
        $registered = $property->getValue();
        $property->setValue(null, []);
        try {
            $this->assertSame([], WareUsage::owners());
            $id = $this->ware();

            $this->delete("/admin/wares/{$id}")->assertJson(['status' => true]);

            $this->assertDatabaseMissing('wares', ['id' => $id]);
        } finally {
            $property->setValue(null, $registered);
        }
    }

    public function test_a_feature_can_ask_the_store_who_uses_a_product(): void
    {
        $id = $this->ware();
        $this->inUse = [$id];

        $rows = \App\Support\FeatureCalls::call('mall.ware_used_by', [], [$id]);

        $this->assertSame([['ware_id' => $id, 'feature' => 'QA prize screen', 'reward' => 'Weekly top 1', 'url' => 'https://example.test/qa-prizes/' . $id]], $rows);
    }

    public function test_the_refusal_is_a_sentence_in_both_languages_of_the_store(): void
    {
        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            $text = __('mall::dashboard.wareInUse', ['where' => 'X']);
            $this->assertStringNotContainsString('mall::dashboard', $text, $locale);
            $this->assertStringContainsString('X', $text, $locale);
        }
    }
}
