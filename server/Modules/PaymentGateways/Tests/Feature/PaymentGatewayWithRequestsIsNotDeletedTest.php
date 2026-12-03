<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateways\Entities\PaymentGateway;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * agent_earning_withdrawal_requests.payment_gateway_id is a foreign key that cascades on delete: a payment method deleted with requests pointing at it would take
 * those requests inside the database (past the request's own refusal to be deleted) and leave the amount held on the agency. It is refused with a clear message,
 * by both ways the panel deletes it (its own delete route and the generic delete action); a method nothing points at is deleted as before.
 */
final class PaymentGatewayWithRequestsIsNotDeletedTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const WORDS = 'A payment method that withdrawal requests point at is not deleted: the requests move to the new withdrawal first.';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        if (! Schema::hasTable('agent_earning_withdrawal_requests')) {
            $this->markTestSkipped('needs the charging agents table.');
        }
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
        ]);
        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-pg-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA pg', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
        $this->actingAs(Admin::find($id), 'admin');
    }

    private function gateway(bool $withRequest): PaymentGateway
    {
        $gateway = PaymentGateway::query()->create(['title' => 'method-' . random_int(1000, 9999), 'photo' => 'x.png']);
        if ($withRequest) {
            DB::table('agent_earning_withdrawal_requests')->insert([
                'agency_id' => 1, 'agency_owner_id' => 1, 'status' => 0, 'type' => 2, 'payment_gateway_id' => $gateway->id, 'country_id' => 0, 'usd' => 100, 'coins' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $gateway;
    }

    private function requests(int $gatewayId): int
    {
        return DB::table('agent_earning_withdrawal_requests')->where('payment_gateway_id', $gatewayId)->count();
    }

    public function test_a_method_with_a_request_is_refused_with_the_message_and_the_request_stays(): void
    {
        $gateway = $this->gateway(true);

        try {
            $gateway->delete();
            $this->fail('the method was deleted');
        } catch (\LogicException $refused) {
            $this->assertSame(__(self::WORDS), $refused->getMessage());
        }

        $this->assertSame(1, PaymentGateway::query()->whereKey($gateway->id)->count());
        $this->assertSame(1, $this->requests($gateway->id));
    }

    public function test_the_panel_delete_route_and_the_generic_delete_action_leave_both_rows(): void
    {
        $gateway = $this->gateway(true);
        $encode = fn (string $class): string => str_replace(chr(92), '_', $class);

        $this->post('/admin/delete-payment-gateways/' . $gateway->id);
        $answer = $this->post('/admin/_handle_action_', [
            '_action' => $encode(\Encore\Admin\Grid\Actions\Delete::class),
            '_model' => $encode(PaymentGateway::class),
            '_key' => $gateway->id,
        ]);

        $this->assertSame(1, PaymentGateway::query()->whereKey($gateway->id)->count());
        $this->assertSame(1, $this->requests($gateway->id));
        $this->assertStringContainsString(__(self::WORDS), $answer->getContent());
    }

    public function test_a_method_with_a_hosts_request_is_refused_too(): void
    {
        // the host's request table (earning_withdrawal_requests, or salary_requests before the rename): its foreign key cascades on delete as well
        $table = collect(['earning_withdrawal_requests', 'salary_requests'])->first(fn (string $name) => Schema::hasTable($name) && Schema::hasColumn($name, 'payment_gateway_id'));
        if ($table === null) {
            $this->markTestSkipped('needs the host withdrawal requests table (the old withdrawal add-on).');
        }
        $gateway = $this->gateway(false);
        $host = $this->makeHostId();
        DB::table($table)->insert(['agency_id' => 0, 'host_id' => $host, 'status' => 0, 'payment_gateway_id' => $gateway->id, 'usd' => 5, 'coins' => 0, 'host_check' => 0, 'created_at' => now(), 'updated_at' => now()]);

        try {
            $gateway->delete();
            $this->fail('the method was deleted');
        } catch (\LogicException $refused) {
            $this->assertSame(__(self::WORDS), $refused->getMessage());
        }

        $this->assertSame(1, PaymentGateway::query()->whereKey($gateway->id)->count());
        $this->assertSame(1, DB::table($table)->where('payment_gateway_id', $gateway->id)->count());
    }

    private function makeHostId(): int
    {
        return (int) \App\Models\User::forceCreate(['name' => 'QA host', 'uid' => (string) random_int(950000000, 959999999), 'email' => 'qa-host-' . uniqid() . '@example.test', 'password' => bcrypt('x')])->id;
    }

    public function test_a_method_nothing_points_at_is_deleted(): void
    {
        $gateway = $this->gateway(false);

        $gateway->delete();

        $this->assertSame(0, PaymentGateway::query()->whereKey($gateway->id)->count());
    }
}
