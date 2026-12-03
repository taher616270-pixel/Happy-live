<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Ban;
use App\Support\SchemaProbe;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Under Octane every request ends with App\Listeners\DisconnectIdleDbConnections closing the connection on purpose. A closed connection has no
 * PDO until a query goes through Connection::run(), so a caller that asks the connection for its PDO first (Connection::getPdo()) got null and
 * the request died with a 500, from the second request on of every worker. The calls that need the driver before any query must reconnect first.
 */
final class AppCheckSurvivesTheIdleDisconnectTest extends TestCase
{
    private const BODY = ['OS' => 'Android', 'version' => 50, 'version_name' => '1.0.50'];

    private function coldProbe(): void
    {
        foreach (['tables', 'columns'] as $memo) {
            $p = new \ReflectionProperty(SchemaProbe::class, $memo);
            $p->setValue(null, []);
        }
    }

    public function test_the_catalogue_probe_answers_on_a_connection_that_was_just_closed(): void
    {
        $this->coldProbe();
        DB::disconnect();

        $this->assertTrue(SchemaProbe::hasTable('settings'));

        $this->coldProbe();
        DB::disconnect();

        $this->assertTrue(SchemaProbe::hasColumn('settings', 'key'));
        $this->assertFalse(SchemaProbe::hasColumn('settings', 'no_such_column_anywhere'));
    }

    public function test_app_check_answers_every_request_when_the_connection_is_closed_between_them(): void
    {
        foreach (range(1, 3) as $request) {
            $this->coldProbe();
            DB::disconnect();

            $this->postJson('api/config/app-check', self::BODY)->assertOk();
        }
    }

    public function test_the_ban_clock_expression_quotes_on_a_connection_that_was_just_closed(): void
    {
        DB::disconnect();

        $sql = Ban::hoursServedExpression(now())->getValue(DB::connection()->getQueryGrammar());

        $this->assertStringContainsString("TIMESTAMPDIFF(HOUR, created_at, '", (string) $sql);
    }
}
