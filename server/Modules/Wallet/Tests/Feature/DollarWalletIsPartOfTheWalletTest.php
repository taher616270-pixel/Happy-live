<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The dollar wallet was the add-on wallet_dollars and is part of the wallet from 1.15.0 (owner decision 2026-11-10). Nothing the add-on
 * declared may be lost in the move: every table, permission, screen and route is still there, owned by the wallet, and a job that was
 * queued under the old class name still unserializes.
 */
final class DollarWalletIsPartOfTheWalletTest extends TestCase
{
    private const TABLES = ['users_wallets', 'wallet_logs', 'user_withdrawals', 'wallet_templates', 'wallet_fields', 'usd_transfers'];

    private const PERMISSIONS = [
        'browse-wallet-template', 'create-wallet-template', 'delete-wallet-template',
        'edit-wallet-template', 'show-wallet-template', 'browse-wallet-fields', 'create-wallet-fields', 'delete-wallet-fields',
        'edit-wallet-fields', 'show-wallet-fields', 'charge-switch-users', 'earnings-transfer-switch-users', 'edit-user-withdrawal',
        'browse-user-withdrawal', 'create-user-withdrawal', 'delete-user-withdrawal', 'show-user-withdrawal',
    ];

    private const SCREENS = ['admin-app-earned'];

    private const URIS = [
        'api/wallets/transfer', 'api/wallets/profits', 'api/wallets/latest-operations',
        'api/wallets/getTemplate', 'api/wallets/transactions', 'api/wallets/history',
    ];

    /** @return array<string,mixed> */
    private function feature(): array
    {
        return json_decode((string) file_get_contents(base_path('Modules/Wallet/feature.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_the_add_on_is_gone_and_the_wallet_owns_what_it_declared(): void
    {
        $this->assertDirectoryDoesNotExist(base_path('Modules/WalletDollars'));
        $feature = $this->feature();

        foreach (self::TABLES as $table) {
            $this->assertContains($table, $feature['slots']['data']['tables'], $table);
            $this->assertContains($table, $feature['slots']['data']['grandfathered'], $table);
        }
        $keys = array_column($feature['slots']['panel_permissions'], 'key');
        foreach (self::PERMISSIONS as $key) {
            $this->assertContains($key, $keys, $key);
        }
        $this->assertSame(count($keys), count(array_unique($keys)), 'a permission is declared twice');
        $ids = array_column($feature['slots']['panel_screens'], 'id');
        foreach (self::SCREENS as $id) {
            $this->assertContains($id, $ids, $id);
        }
        $this->assertSame(count($ids), count(array_unique($ids)), 'a screen is declared twice');
    }

    public function test_no_other_feature_requires_the_retired_slug(): void
    {
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $file) {
            $feature = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            foreach (array_merge($feature['requires'] ?? [], $feature['optional'] ?? []) as $needs) {
                $this->assertStringStartsNotWith('wallet_dollars', (string) $needs, $file);
            }
        }
    }

    public function test_the_dollar_routes_answer_with_the_same_uris(): void
    {
        $uris = array_map(fn ($r) => $r->uri(), Route::getRoutes()->getRoutes());
        foreach (self::URIS as $uri) {
            $this->assertContains($uri, $uris, $uri);
        }
        $this->assertContains('admin/withdrawal-requests', $uris);
        $this->assertContains('admin/wallet/withdrawals/{id}/approve', $uris);
    }

    public function test_a_job_queued_under_the_old_class_name_still_unserializes_to_the_new_class(): void
    {
        $old = 'Modules\\WalletDollars\\Jobs\\UpdateUserWalletBalances';
        $this->assertTrue(class_exists($old), 'the old class name must resolve');
        $this->assertSame(\Modules\Wallet\Jobs\UpdateUserWalletBalances::class, (new \ReflectionClass($old))->getName());

        $payload = 'O:' . strlen($old) . ':"' . $old . '":0:{}';
        $this->assertInstanceOf(\Modules\Wallet\Jobs\UpdateUserWalletBalances::class, unserialize($payload));
    }
}
