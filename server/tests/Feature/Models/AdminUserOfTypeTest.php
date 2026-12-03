<?php

declare(strict_types=1);

namespace Tests\Feature\Models;

use App\Models\AdminUser;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** P5: AdminUser::ofType() reads accounts by type without naming the feature models, and never widens. */
final class AdminUserOfTypeTest extends TestCase
{
    use DatabaseTransactions;

    private function row(?string $type, bool $deleted = false, int $parentId = 0): int
    {
        return (int) DB::table('admin_users')->insertGetId([
            'email' => 'oft_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'oft ' . ($type ?? 'null'), 'type' => $type,
            'parent_id' => $parentId, 'created_at' => now(), 'updated_at' => now(),
            'deleted_at' => $deleted ? now() : null,
        ]);
    }

    private function mine(array $ids, $query): array
    {
        $got = $query->whereIn('id', $ids)->pluck('id')->map(fn ($i) => (int) $i)->sort()->values()->all();
        sort($ids);

        return $got;
    }

    public function test_it_selects_exactly_the_given_types(): void
    {
        $country = $this->row('type_a');
        $region = $this->row('type_b');
        $sub = $this->row('type_c');
        $staff = $this->row('staff');
        $all = [$country, $region, $sub, $staff];

        $this->assertSame([$country], $this->mine($all, AdminUser::ofType('type_a')));
        $this->assertSame([$region, $sub], $this->mine($all, AdminUser::ofType('type_b', 'type_c')));
        $this->assertSame([], $this->mine($all, AdminUser::ofType('no_such_type')));
    }

}
