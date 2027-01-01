<?php

namespace Modules\Vip\Tests\Feature\Providers;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** vip.valid_ids_query is the same set of subscriptions vip.valid_ids lists: on, not deleted, no end or not past it. */
class VipValidIdsQueryTest extends TestCase
{
    use DatabaseTransactions;

    private function row(int $userId, array $over): int
    {
        return (int) DB::table('users_vips')->insertGetId($over + [
            'user_id' => $userId, 'vip_id' => 1, 'level' => 1, 'is_used' => 1, 'expire' => time() + 3600,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_query_returns_exactly_the_ids_the_list_call_returns(): void
    {
        $user = User::factory()->create();
        $on = $this->row($user->id, []);
        $forever = $this->row($user->id, ['expire' => 0]);
        $this->row($user->id, ['is_used' => 0]);
        $this->row($user->id, ['expire' => time() - 5]);
        $this->row($user->id, ['deleted_at' => now()]);

        $ids = FeatureCalls::call('vip.valid_ids_query', null)->where('user_id', $user->id)->pluck('id')->map('intval')->sort()->values()->all();

        $this->assertSame([$on, $forever], $ids);
        $this->assertSame([$on, $forever], collect(array_keys(FeatureCalls::call('vip.valid_ids', [], [$user->id])[$user->id] ?? []))->sort()->values()->all());
    }
}
