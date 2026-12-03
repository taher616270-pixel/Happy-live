<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The old path that answered the charging agents' withdrawal requests is gone, so the panel lists of those requests (and their history) only show:
 * an edit or a delete would change a request whose money is held on the agency and leave the hold as it was. Nothing writes through them.
 */
final class AgentRequestPanelIsReadOnlyTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        if (! Schema::hasTable('agent_earning_withdrawal_requests') || ! Schema::hasTable('agency_wallets')) {
            $this->markTestSkipped('needs the charging agents table and the agency wallets.');
        }
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
        ]);
        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-ro-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA ro', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
        $this->actingAs(Admin::find($id), 'admin');
    }

    private function pendingRequest(): int
    {
        return (int) DB::table('agent_earning_withdrawal_requests')->insertGetId([
            'agency_id' => 1, 'agency_owner_id' => 1, 'status' => 0, 'type' => 2, 'payment_gateway_id' => 0, 'country_id' => 0, 'usd' => 100, 'coins' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array{0:string,1:int} */
    private function state(int $id): array
    {
        return [(string) DB::table('agent_earning_withdrawal_requests')->where('id', $id)->value('usd'), (int) DB::table('agent_earning_withdrawal_requests')->where('id', $id)->count()];
    }

    public function test_an_edit_a_delete_or_a_create_never_reaches_a_pending_request(): void
    {
        $id = $this->pendingRequest();
        $held = (string) DB::table('agency_wallets')->sum('pending_amount');
        $before = $this->state($id);

        foreach ([
            $this->put("/admin/agent-earning-withdrawal-requests/{$id}", ['type' => 2, 'usd' => 1, 'coins' => 0]),
            $this->delete("/admin/agent-earning-withdrawal-requests/{$id}"),
            $this->post('/admin/agent-earning-withdrawal-requests', ['type' => 2, 'usd' => 5, 'coins' => 0]),
            $this->put("/admin/agent-requests-history/{$id}", ['usd' => 1]),
            $this->delete("/admin/agent-requests-history/{$id}"),
        ] as $answer) {
            $this->assertContains($answer->getStatusCode(), [403, 404, 405]);
        }

        $this->assertSame($before, $this->state($id), 'the request was changed or removed by the panel');
        $this->assertSame(1, DB::table('agent_earning_withdrawal_requests')->where('usd', 100)->where('agency_id', 1)->where('agency_owner_id', 1)->count(), 'a request was created');
        $this->assertSame($held, (string) DB::table('agency_wallets')->sum('pending_amount'), 'the hold on the agency moved');
    }

    public function test_the_generic_delete_action_does_not_remove_a_request_either(): void
    {
        $id = $this->pendingRequest();
        $held = (string) DB::table('agency_wallets')->sum('pending_amount');
        // the panel posts class names with the backslash as an underscore
        $encode = fn (string $class): string => str_replace(chr(92), '_', $class);

        $answer = $this->post('/admin/_handle_action_', [
            '_action' => $encode(\Encore\Admin\Grid\Actions\Delete::class),
            '_model' => $encode(\Modules\PaymentGateways\Entities\AgentEarningWithdrawalRequest::class),
            '_key' => $id,
        ]);

        $this->assertSame(1, DB::table('agent_earning_withdrawal_requests')->where('id', $id)->count(), 'the request was deleted by the generic delete action');
        // it says why, in the admin's words: never "Delete succeeded" over a row that stays
        $this->assertStringNotContainsString('Delete succeeded', $answer->getContent());
        $this->assertStringContainsString(__('Pending requests are not deleted: they move to the new withdrawal.'), $answer->getContent());
        $this->assertSame($held, (string) DB::table('agency_wallets')->sum('pending_amount'));
    }

    public function test_the_two_lists_still_open(): void
    {
        $this->assertSame(200, $this->get('/admin/agent-earning-withdrawal-requests')->getStatusCode());
        $this->assertSame(200, $this->get('/admin/agent-requests-history')->getStatusCode());
    }
}
