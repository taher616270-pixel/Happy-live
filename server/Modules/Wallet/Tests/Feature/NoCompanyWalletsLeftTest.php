<?php

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The company wallets are gone (owner 2026-11-14: there is no balance of a feature's wallet; a feature made the app money or lost it, and the ledger says which).
 * The tables core_wallets and core_wallet_transactions are dropped by 2026_11_14_200000_drop_the_core_wallets_tables, and no code, test or document names them or
 * their model, names registry or panel slot except the migrations that built them and the history of the changelogs.
 *
 * BASELINE is the work of the owners of the features that wrote to them, each moving its money to the ledger: it only goes DOWN. A file that no longer names
 * them must leave the list (test_each_file_of_the_baseline_still_names_them), and a file that is not in the list may not start to.
 */
class NoCompanyWalletsLeftTest extends TestCase
{
    private const PATTERN = '/CoreWallet|core_wallets|core_wallet_transactions|\'core_wallet\'/';

    /** the wallet's own manifest keeps the names of the tables its old migrations create (the contract lists them) */
    private const KEPT = [
        'Modules/Wallet/feature.json',
        // the labels of the core_wallet_transactions permissions that feature.json still declares (the stored role grants keep their names): en and ar say what each one was
        'Modules/Wallet/Resources/lang/ar/feature.php',
        'Modules/Wallet/Resources/lang/en/feature.php',
        // the two guards of the features that dropped their slots and their writes: they name the old wallet to say it is not there
        'Modules/Games/Tests/Feature/GamesPanelSlotsTest.php',
        'Modules/LuckyBox/Tests/Feature/LuckyBoxHoldsNoCoreWalletTest.php',
    ];

    /** @var list<string> the files of other features that still name them: each owner removes its lines and its entry here */
    private const BASELINE = [];

    /** @return list<string> the files that name them, relative to the root */
    private function filesNamingThem(): array
    {
        $found = [];
        foreach (['Modules', 'app'] as $top) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($top), \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                $rel = substr($path, strlen(str_replace('\\', '/', base_path())) + 1);
                if (! in_array($file->getExtension(), ['php', 'json', 'md'], true)
                    || str_contains($rel, '/Database/Migrations/') || str_contains($rel, '/Database/Replays/') || str_contains($rel, '/vendor/') || str_contains($rel, '/node_modules/')
                    || str_ends_with($rel, '/signature.json') || str_ends_with($rel, '/migrations.inventory.json') || str_ends_with($rel, '/CHANGELOG.md')
                    || $rel === 'Modules/Wallet/Tests/Feature/NoCompanyWalletsLeftTest.php') {
                    continue;
                }
                if (preg_match(self::PATTERN, (string) file_get_contents($path)) === 1) {
                    $found[] = $rel;
                }
            }
        }
        sort($found);

        return $found;
    }

    public function test_the_two_tables_are_gone_and_the_wallet_has_no_code_for_them(): void
    {
        $this->assertFalse(Schema::hasTable('core_wallets'));
        $this->assertFalse(Schema::hasTable('core_wallet_transactions'));
        foreach (['Entities/CoreWallet.php', 'Entities/CoreWalletTransaction.php', 'Support/CoreWalletNames.php', 'Database/Seeders/CoreWalletsSeeder.php', 'Database/Seeders/CoreWalletTableSeeder.php', 'Admin/Controllers/CoreWalletsController.php', 'Admin/Controllers/CoreWalletTransactionController.php'] as $gone) {
            $this->assertFileDoesNotExist(base_path('Modules/Wallet/' . $gone), $gone);
        }
        $this->assertFileExists(base_path('Modules/Wallet/Database/Migrations/2026_11_14_200000_drop_the_core_wallets_tables.php'));
    }

    public function test_no_file_outside_the_baseline_names_them(): void
    {
        $extra = array_values(array_diff($this->filesNamingThem(), self::BASELINE, self::KEPT));

        $this->assertSame([], $extra, 'these files name the company wallets (core_wallets, CoreWallet): the ledger is where a feature records its money');
    }

    public function test_each_file_of_the_baseline_still_names_them(): void
    {
        $stale = array_values(array_diff(self::BASELINE, $this->filesNamingThem()));

        $this->assertSame([], $stale, 'these files no longer name them: remove them from BASELINE');
    }
}
