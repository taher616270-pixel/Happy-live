<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\PaymentGateways\Services\FilterChargeService;
use Illuminate\Support\Facades\DB;

/**
 * The "BD" party of the charge filters (select2 on the shipping-agency profile, GET api/search/charges?type=bd) searches the BD rows of
 * admin_users - the same rows Charge::bd() reads through charger_id - and answers their admin_users id. It used to filter `users.id_bd`, a
 * column that has never existed, so every search threw "Unknown column 'id_bd'".
 */
class FilterChargeServiceBdTest extends RegressionTestCase
{
    private function adminRow(string $type, string $email, string $name): int
    {
        return (int) DB::table('admin_users')->insertGetId([
            'email' => $email, 'password' => bcrypt('x'), 'name' => $name, 'type' => $type,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function search(string $key, int $perPage = 10, int $page = 1): array
    {
        return (new FilterChargeService($perPage, $page))->bd($key)->items();
    }

    public function test_bd_search_answers_admin_users_bd_rows_by_email_name_and_id(): void
    {
        $tag = 'qabd' . uniqid();
        $byEmail = $this->adminRow('bd', $tag . '-user', 'Plain Name');
        $byName = $this->adminRow('bd', 'plain-' . uniqid(), 'Name ' . $tag);

        $rows = collect($this->search($tag));
        $this->assertEqualsCanonicalizing([$byEmail, $byName], $rows->pluck('id')->map(fn ($i) => (int) $i)->all());
        // the label is the account name the bd add-on gives (AccountName), not the email the row was found by
        $this->assertSame('Plain Name - ' . $byEmail, $rows->firstWhere('id', $byEmail)->name);

        $this->assertContains($byEmail, collect($this->search((string) $byEmail))->pluck('id')->map(fn ($i) => (int) $i)->all());
    }

    public function test_bd_search_never_answers_non_bd_admins_or_app_users_flagged_bd(): void
    {
        $tag = 'qabd' . uniqid();
        $bd = $this->adminRow('bd', $tag . '-bd', 'x');
        $employee = $this->adminRow('employee', $tag . '-employee', $tag);
        $user = $this->makeUser(['name' => $tag, 'is_bd' => 1]);

        $ids = collect($this->search($tag))->pluck('id')->map(fn ($i) => (int) $i)->all();

        $this->assertSame([$bd], $ids);
        $this->assertNotContains($employee, $ids);
        $this->assertNotContains((int) $user->id, $ids);
    }

    public function test_bd_search_is_ordered_by_id_and_pages_do_not_overlap(): void
    {
        $tag = 'qabd' . uniqid();
        foreach (range(1, 5) as $n) {
            $this->adminRow('bd', $tag . '-' . $n, 'x');
        }

        $page1 = collect($this->search($tag, 3, 1))->pluck('id')->map(fn ($i) => (int) $i)->all();
        $page2 = collect($this->search($tag, 3, 2))->pluck('id')->map(fn ($i) => (int) $i)->all();

        $this->assertCount(3, $page1);
        $this->assertCount(2, $page2);
        $this->assertSame($page1, collect($page1)->sort()->values()->all());
        $this->assertSame([], array_intersect($page1, $page2));
        $this->assertGreaterThan(max($page1), min($page2));
    }

    public function test_without_the_bd_add_on_the_bd_search_finds_nobody_and_does_not_throw(): void
    {
        $tag = 'qabd' . uniqid();
        $this->adminRow('bd', $tag . '-user', 'Plain Name');
        \App\Support\FeatureCalls::flush();   // no BD add-on answers

        $this->assertSame([], $this->search($tag));
    }
}
