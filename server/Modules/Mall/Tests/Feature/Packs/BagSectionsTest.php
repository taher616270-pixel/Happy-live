<?php

namespace Modules\Mall\Tests\Feature\Packs;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Mall\Services\BagSections;
use Tests\Feature\Regression\RegressionTestCase;

/** A feature adds a section to the bag through BagSections::offer; the bag names no feature. Here the feature is a made-up one. */
class BagSectionsTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        BagSections::flush();
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        Cache::forget('app_feature_status_mall');
        $this->open('qa_sections_a', 1);
        $this->open('qa_sections_b', 1);
    }

    protected function tearDown(): void
    {
        BagSections::flush();
        parent::tearDown();
    }

    private function open(string $slug, int $status): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => $slug], ['name' => $slug, 'status' => $status]);
        Cache::forget("app_feature_status_{$slug}");
    }

    private function item(User $user, string $name): array
    {
        return ['id' => $user->id, 'name' => $name, 'image' => 'x.png', 'expires_at' => null];
    }

    public function test_sections_come_in_position_order_with_the_items_the_feature_built_for_the_user(): void
    {
        $user = User::factory()->create();
        BagSections::offer('qa_sections_b', 20, fn (User $u) => [$this->item($u, 'b')]);
        BagSections::offer('qa_sections_a', 10, fn (User $u) => [$this->item($u, 'a')]);
        Sanctum::actingAs($user);

        $data = $this->getJson('/api/user_info/bag_sections')->assertOk()->json('data');

        $this->assertSame(['qa_sections_a', 'qa_sections_b'], array_column($data, 'slug'));
        $this->assertSame('a', $data[0]['items'][0]['name']);
        $this->assertSame($user->id, $data[0]['items'][0]['id']);
    }

    public function test_a_section_of_a_closed_feature_is_not_served(): void
    {
        $user = User::factory()->create();
        BagSections::offer('qa_sections_a', 10, fn (User $u) => [$this->item($u, 'a')]);
        BagSections::offer('qa_sections_b', 20, fn (User $u) => [$this->item($u, 'b')]);
        $this->open('qa_sections_a', 0);
        Sanctum::actingAs($user);

        $this->assertSame(['qa_sections_b'], array_column($this->getJson('/api/user_info/bag_sections')->assertOk()->json('data'), 'slug'));
    }

    public function test_a_section_that_throws_costs_only_itself(): void
    {
        $user = User::factory()->create();
        BagSections::offer('qa_sections_a', 10, function () {
            throw new \RuntimeException('feature down');
        });
        BagSections::offer('qa_sections_b', 20, fn (User $u) => [$this->item($u, 'b')]);
        Sanctum::actingAs($user);

        $this->assertSame(['qa_sections_b'], array_column($this->getJson('/api/user_info/bag_sections')->assertOk()->json('data'), 'slug'));
    }
}
