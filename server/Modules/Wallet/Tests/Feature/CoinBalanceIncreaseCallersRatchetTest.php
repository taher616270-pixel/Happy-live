<?php

namespace Modules\Wallet\Tests\Feature;

use PHPUnit\Framework\TestCase;

/**
 * #658: CoinBalance::increase() is public static, but it is only the UPDATE: no ledger line, no settle() (stale caches
 * and a model that can write the old balance back). Only CoinBalance itself (add) and CoinCredit (apply: increase, ledger
 * line, settle in one transaction) may call it; everything else goes through CoinCredit::credit/add. Pure file scan.
 */
class CoinBalanceIncreaseCallersRatchetTest extends TestCase
{
    private const ALLOWED = [
        'Modules/Wallet/Support/CoinBalance.php',
        'Modules/Wallet/Services/Ledger/CoinCredit.php',
    ];

    /** @return list<string> */
    private function callers(string $root): array
    {
        $found = [];
        foreach (['app', 'Modules'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                if (str_contains($path, '/Tests/')) {
                    continue;
                }
                $text = (string) file_get_contents($file->getPathname());
                if (! preg_match('/\bCoinBalance\b/', $text)) {
                    continue;
                }
                foreach (preg_split('/\R/', $text) as $line) {
                    $code = preg_replace('#^\s*(//|\*|/\*).*$#', '', $line);
                    if (preg_match('/\bCoinBalance\s*::\s*increase\s*\(/i', $code)) {
                        $found[] = $path;
                        break;
                    }
                }
            }
        }
        sort($found);

        return $found;
    }

    public function test_only_coin_balance_and_coin_credit_call_increase(): void
    {
        $root = dirname(__DIR__, 4);

        $this->assertSame([], array_values(array_diff($this->callers($root), self::ALLOWED)),
            'CoinBalance::increase() called outside CoinBalance/CoinCredit: use CoinCredit::credit()/add() (ledger + settle)');
    }

    public function test_the_scan_sees_the_one_real_caller(): void
    {
        $this->assertSame(['Modules/Wallet/Services/Ledger/CoinCredit.php'], $this->callers(dirname(__DIR__, 4)),
            'the scan no longer finds CoinCredit calling increase(): the pattern is blind or the call moved');
    }
}
