<?php

namespace Modules\Wallet\Tests\Feature;

use PHPUnit\Framework\TestCase;

/**
 * Ratchet (L1; L2 turns the baseline into zero): a raw write of users.coin_balance outside the wallet's own ledger classes moves coins the
 * coin ledger never hears of. The seven files below are the known raw writers (the exchange left it in 1.16.0) (the count of lines in each); the list may only shrink: a new
 * raw writer, or one more line in a listed file, fails here. Move the movement onto CoinCredit / CoinDebit / CoinReclaim instead.
 * The old lucky engine and its post job are gone (the lucky gifts have one engine). Pure file scan of non-test PHP.
 */
class NoCoinWriteOutsideLedgerTest extends TestCase
{
    /** file => raw write lines today */
    private const BASELINE = [
        'Modules/LuckyGifts/Services/Round/LuckyRoundService.php' => 1,   // a lucky round: one statement for the player's net, its ledger legs are written next (LuckyRoundLedger)
        'Modules/VoiceRooms/Domain/Services/RoomCoinCharge.php' => 1,
    ];

    /** the entity wallets (regions.coins / countries.coins): one choke point (addCoins: an increment and a decrement line) in AdminPositions' EntityWalletService, which records through CoinLedger::recordEntity */
    private const ENTITY_BASELINE = ['Modules/AdminPositions/Services/EntityWalletService.php' => 2];

    /** the wallet's own writers: the one raw UPDATE of each is the ledger's business */
    private const OWN = [
        'Modules/Wallet/Support/CoinBalance.php',
        'Modules/Wallet/Repositories/UserCoinsRepository.php',
        'Modules/Wallet/Services/Ledger/CoinReclaim.php',
        'Modules/Wallet/Services/Ledger/AccountForfeit.php',
    ];

    private const WRITE = '/SET\s+coin_balance\s*=|\b(?:in|de)crement\(\s*[\'"]coin_balance|[\'"]coin_balance[\'"]\s*=>\s*(?:\\\\?Illuminate\\\\Support\\\\Facades\\\\)?DB::raw|coin_balance\s*=\s*coin_balance\s*[-+]/i';

    /** @return array<string, int> */
    private function writers(string $root): array
    {
        $found = [];
        foreach (['app', 'Modules'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                if (str_contains($path, '/Tests/') || str_contains($path, '/Migrations/') || str_contains($path, '/Replays/') || in_array($path, self::OWN, true)) {
                    continue;
                }
                $text = (string) file_get_contents($file->getPathname());
                if (! str_contains($text, 'coin_balance')) {
                    continue;
                }
                $count = 0;
                foreach (preg_split('/\R/', $text) as $line) {
                    if (preg_match('#^\s*(//|\*|/\*|\#)#', $line)) {
                        continue;
                    }
                    if (preg_match(self::WRITE, $line)) {
                        $count++;
                    }
                }
                if ($count > 0) {
                    $found[$path] = $count;
                }
            }
        }
        ksort($found);

        return $found;
    }

    public function test_no_new_raw_writer_of_the_coin_balance_and_none_grows(): void
    {
        $now = $this->writers(dirname(__DIR__, 4));

        foreach ($now as $path => $lines) {
            $this->assertArrayHasKey($path, self::BASELINE, "{$path} writes users.coin_balance raw: go through CoinCredit/CoinDebit/CoinReclaim so the coin ledger records it");
            $this->assertLessThanOrEqual(self::BASELINE[$path], $lines, "{$path} has more raw coin_balance writes than the baseline");
        }
    }

    public function test_the_baseline_shrinks_with_the_code_and_the_scan_is_not_blind(): void
    {
        $now = $this->writers(dirname(__DIR__, 4));

        $baseline = self::BASELINE;
        ksort($baseline);
        $this->assertSame($baseline, $now, 'a listed writer was converted or removed: lower its number (or drop the file) here, the ratchet only goes down; or the pattern went blind');
        $this->assertCount(2, self::BASELINE);
    }

    public function test_the_entity_wallet_has_one_raw_writer_and_it_does_not_grow(): void
    {
        $root = dirname(__DIR__, 4);
        $found = [];
        foreach (['Modules/AdminPositions'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                if ($file->getExtension() !== 'php' || str_contains($path, '/Tests/') || str_contains($path, '/Migrations/') || str_contains($path, '/Replays/')) {
                    continue;
                }
                $count = 0;
                foreach (preg_split('/\R/', (string) file_get_contents($file->getPathname())) as $line) {
                    if (! preg_match('#^\s*(//|\*|/\*|\#)#', $line) && preg_match('/->(?:in|de)crement\(\s*[\'"]coins[\'"]/', $line)) {
                        $count++;
                    }
                }
                if ($count > 0) {
                    $found[$path] = $count;
                }
            }
        }
        ksort($found);

        $this->assertSame(self::ENTITY_BASELINE, $found, 'a raw write of regions.coins / countries.coins appeared or moved: go through CoinLedger::recordEntity inside the same transaction');
    }

    public function test_the_pattern_catches_each_write_form(): void
    {
        foreach ([
            "SET coin_balance = COALESCE(coin_balance, 0) + ?",
            "->decrement('coin_balance', 5)",
            "'coin_balance' => DB::raw('coin_balance - 1')",
            "coin_balance      = coin_balance + ?,",
        ] as $line) {
            $this->assertSame(1, preg_match(self::WRITE, $line), $line);
        }
        $this->assertSame(0, preg_match(self::WRITE, "->value('coin_balance')"));
    }
}
