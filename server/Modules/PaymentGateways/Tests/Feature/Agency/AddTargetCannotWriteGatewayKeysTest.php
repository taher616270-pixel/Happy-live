<?php

namespace Modules\PaymentGateways\Tests\Feature\Agency;

use Modules\PaymentGateways\Tests\Support\RequiresFeatures;
use App\Models\Admin;
use App\Models\Setting;
use Modules\PaymentGateways\Support\GatewaySecrets;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * P1 (adam): POST /admin/targe-percentage persists whatever keys the request names, gated by edit-agency-settings alone.
 * A gateway secret / activation switch has a guarded writer of its own, so this loop must not write one.
 */
class AddTargetCannotWriteGatewayKeysTest extends TestCase
{
    use RequiresFeatures;

    /** @var list<string> the features whose tables and screens these tests read */
    protected array $needsFeatures = ['AgencyApp'];

    use DatabaseTransactions;
    use IsolatesAppSettingsFile;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin_users', 'admin_roles', 'admin_role_users', 'admin_permissions', 'admin_role_permissions', 'settings'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table {$table} missing in the test DB");
            }
        }

        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->backupAppSettingsFiles();
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    private function agencySettingsEditor(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'p1_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'p1', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('agency-settings-editor-' . uniqid());
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->where('slug', 'edit-agency-settings')->value('id')
            ?? DB::table('admin_permissions')->insertGetId([
                'name' => 'edit-agency-settings', 'slug' => 'edit-agency-settings', 'created_at' => now(), 'updated_at' => now(),
            ]);
        DB::table('admin_role_permissions')->updateOrInsert(
            ['role_id' => $roleId, 'permission_id' => $permissionId],
            ['created_at' => now(), 'updated_at' => now()]
        );

        return Admin::findOrFail($id);
    }

    public function test_an_agency_settings_editor_cannot_write_gateway_secrets_or_switch_a_gateway_on(): void
    {
        $this->requireFeatures('PaymentPayPal');
        $secretKey = GatewaySecrets::KEYS[0];
        // an installed gateway add-on seeds its key rows empty: "not written" is the value as it was before the press, not a missing row
        $before = [];
        foreach ([$secretKey, 'paypal_client_secret', 'is_strip_active', 'is_paypal_active'] as $key) {
            $before[$key] = Setting::query()->where('key', $key)->value('value');
        }

        $this->actingAs($this->agencySettingsEditor(), 'admin')->post('/admin/targe-percentage', [
            'hours' => 10, 'days' => 10, 'diamonds' => 80,
            $secretKey => 'sk_live_attacker',
            'paypal_client_secret' => 'attacker-secret',
            'is_strip_active' => '1',
            'is_paypal_active' => '1',
        ]);

        foreach ([$secretKey, 'paypal_client_secret', 'is_strip_active', 'is_paypal_active'] as $key) {
            $this->assertSame($before[$key], Setting::query()->where('key', $key)->value('value'), "{$key} was written by the agency settings saver");
        }
        $this->assertSame('10', (string) Setting::query()->where('key', 'hours')->value('value'), 'the legitimate keys must still save');
    }


    /** every payment gateway there is (payment_coins.type), written out: a type missing from GatewaySecrets::GATEWAY_TYPES leaves its switch writable */
    private const EVERY_GATEWAY = ['strip', 'paypal', 'cash_free', 'opay', 'codapay', 'nowpayments', 'google_pay', 'manual_transfer'];

    public function test_the_list_of_gateway_types_is_exactly_every_gateway(): void
    {
        $this->assertSame(self::EVERY_GATEWAY, GatewaySecrets::GATEWAY_TYPES);

        // and it holds every type the install really has: the drivers the registry knows and the types written on the payment_coins rows
        $real = array_keys(app(\Modules\PaymentGateways\Services\GatewayRegistry::class)->all());
        if (Schema::hasTable('payment_coins') && Schema::hasColumn('payment_coins', 'type')) {
            $real = array_merge($real, DB::table('payment_coins')->whereNotNull('type')->distinct()->pluck('type')->map(fn ($t) => (string) $t)->all());
        }
        $this->assertSame([], array_values(array_diff(array_unique($real), GatewaySecrets::GATEWAY_TYPES)), 'a gateway type of this install is missing from GatewaySecrets::GATEWAY_TYPES');
    }

    /**
     * The guard is built from the gateways' own list, not from the add-ons that happen to be installed: a gateway whose add-on is closed (PayPal on a default
     * install) leaves its switch row in the table, and the agency settings editor must not be able to write it either.
     */
    public function test_the_switch_of_every_gateway_is_refused_whether_its_add_on_is_installed_or_not(): void
    {
        // written out here on purpose: the list the guard is judged against is not the guard's own constant
        $switches = array_map(fn (string $type) => "is_{$type}_active", self::EVERY_GATEWAY);
        $before = [];
        foreach ($switches as $key) {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => '0']);
            $before[$key] = Setting::query()->where('key', $key)->value('value');
        }

        $this->actingAs($this->agencySettingsEditor(), 'admin')->post('/admin/targe-percentage', ['hours' => 10, 'days' => 10, 'diamonds' => 80] + array_fill_keys($switches, '1'));

        foreach ($switches as $key) {
            $this->assertSame($before[$key], Setting::query()->where('key', $key)->value('value'), "{$key} was written by the agency settings saver");
        }
        $this->assertSame('10', (string) Setting::query()->where('key', 'hours')->value('value'), 'the legitimate keys must still save');
    }

    /**
     * @dataProvider lookAlikeKeys
     */
    public function test_a_look_alike_key_cannot_update_the_stored_secret_row(string $spelling): void
    {
        $secretKey = GatewaySecrets::KEYS[0];
        Setting::query()->updateOrCreate(['key' => $secretKey], ['value' => 'ORIGINAL']);

        $this->actingAs($this->agencySettingsEditor(), 'admin')->post('/admin/targe-percentage', [
            'hours' => 10, 'days' => 10, 'diamonds' => 80,
            $spelling => 'ATTACK',
        ]);

        $this->assertSame('ORIGINAL', (string) Setting::query()->where('key', $secretKey)->value('value'), "'{$spelling}' reached the secret row");
    }

    public static function lookAlikeKeys(): array
    {
        return [
            'accent' => ["stripé_sécrét_kéy"],
            'fullwidth' => ["\u{FF53}tripe_secret_key"],
            'zero width space' => ["stripe_secret_key\u{200B}"],
            'trailing space' => ["stripe_secret_key "],
            'upper case' => ["STRIPE_SECRET_KEY"],
        ];
    }

    public function test_a_base_secret_is_refused_too(): void
    {
        $before = [];
        foreach (['pusher_secret', 'pusher_encryption_master_key'] as $key) {
            $before[$key] = Setting::query()->where('key', $key)->value('value');
        }
        $this->actingAs($this->agencySettingsEditor(), 'admin')->post('/admin/targe-percentage', [
            'hours' => 10, 'days' => 10, 'diamonds' => 80, 'pusher_secret' => 'ATTACK', 'pusher_encryption_master_key' => 'ATTACK',
        ]);

        $this->assertSame($before['pusher_secret'], Setting::query()->where('key', 'pusher_secret')->value('value'));
        $this->assertSame($before['pusher_encryption_master_key'], Setting::query()->where('key', 'pusher_encryption_master_key')->value('value'));
    }
}
