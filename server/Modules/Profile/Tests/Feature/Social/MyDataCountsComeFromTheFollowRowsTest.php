<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The cached numbers on users can be stale (a double row cleaned away, an old client's data): my-data counts from the follow rows,
 * so the person sees the people he really follows.
 */
final class MyDataCountsComeFromTheFollowRowsTest extends TestCase
{
    private array $ids = [];

    protected function tearDown(): void
    {
        if ($this->ids) {
            DB::table('follows')->whereIn('user_id', $this->ids)->orWhereIn('followed_user_id', $this->ids)->delete();
            User::whereIn('id', $this->ids)->forceDelete();
        }
        parent::tearDown();
    }

    public function test_my_data_shows_the_real_followings_not_the_stale_stored_number(): void
    {
        [$me, $her] = User::factory()->count(2)->create()->all();
        $this->ids = [$me->id, $her->id];
        DB::table('follows')->insert(['user_id' => $me->id, 'followed_user_id' => $her->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('follows')->insert(['user_id' => $her->id, 'followed_user_id' => $me->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('users')->where('id', $me->id)->update(['number_of_followings' => 2, 'number_of_fans' => 5]);

        Sanctum::actingAs($me->fresh());
        $data = $this->getJson('/api/my-data')->assertOk()->json('data');

        $this->assertSame(1, (int) $data['number_of_followings']);
        $this->assertSame(1, (int) $data['number_of_fans']);
    }

    public function test_a_soft_deleted_account_is_not_counted_by_my_data(): void
    {
        [$me, $gone] = User::factory()->count(2)->create()->all();
        $this->ids = [$me->id, $gone->id];
        DB::table('follows')->insert(['user_id' => $me->id, 'followed_user_id' => $gone->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('follows')->insert(['user_id' => $gone->id, 'followed_user_id' => $me->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('users')->where('id', $gone->id)->update(['deleted_at' => now()]);

        Sanctum::actingAs($me->fresh());
        $data = $this->getJson('/api/my-data')->assertOk()->json('data');

        $this->assertSame(0, (int) $data['number_of_followings']);
        $this->assertSame(0, (int) $data['number_of_fans']);
    }
}
