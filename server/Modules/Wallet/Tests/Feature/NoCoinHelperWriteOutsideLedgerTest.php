<?php

namespace Modules\Wallet\Tests\Feature;

use PHPUnit\Framework\TestCase;

/**
 * Ratchet 2 (L1; L2 and the owners' cards bring it to zero): NoCoinWriteOutsideLedgerTest counts the raw SQL writers of users.coin_balance. These are
 * the OTHER doors: the helpers that move the balance and write no ledger line of their own (CoinBalance::add, CoinCredit::add with no type,
 * decrementUserCoins, decrementCoinsById) and the dynamic `UPDATE users SET {column}` of the admin balance forms. Each file below calls one outside
 * the ledger classes (the helpers with no caller left, incrementUserCoins, incrementCoinsById and decrementCoins, are deleted, not listed); the count of calls per file may only go down. A new caller, or one more call, fails here: use CoinCredit::credit / CoinDebit::charge
 * (they write the ledger) instead. Not wired now: that is the work of each owner (the lines say whose).
 */
class NoCoinHelperWriteOutsideLedgerTest extends TestCase
{
    /** file => calls today */
    private const BASELINE = [
        'Modules/AgencyApp/Http/Controllers/Admin/ReportUserController.php' => 1, // dynamic UPDATE users SET {column} (admin form)
        'Modules/Family/Services/FamilyService.php' => 1,                        // creating a family
        'Modules/LuckyGifts/Services/Round/LuckyRoundService.php' => 2,          // a lucky round: the win goes in by CoinCredit::add (the 9e15 ceiling) and the balance settles, both after the round's own ledger legs (LuckyRoundLedger::write)
        'Modules/RoomBackgrounds/Services/RoomBackgroundUploadService.php' => 1, // a background upload
        'Modules/Wallet/Helpers/CoinHelper.php' => 1,                            // the wallet's own helper
        'Modules/Wallet/Services/Diamonds/UserDiamondExchange.php' => 1,         // the wallet's own diamond exchange (writes its own lines)
    ];

    /** the doors themselves and their definitions */
    private const OWN = [
        'Modules/Wallet/Repositories/UserCoinsRepository.php',
        'Modules/Wallet/Support/CoinBalance.php',
        'Modules/Wallet/Services/Ledger/CoinCredit.php',
        'Modules/Wallet/Services/Ledger/CoinDebit.php',
    ];

    private const DOOR = '/CoinBalance\s*::\s*(?:add|increase|settle)\s*\(|CoinCredit\s*::\s*add\s*\(|CoinHelper\s*::\s*applyCoinLog\s*\(|->\s*decrementUserCoins\s*\(|->\s*decrementCoinsById\s*\(|UPDATE\s+users\s+SET\s+`?\{\$/i';

    /** @return array<string, int> */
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
                if (str_contains($path, '/Tests/') || str_contains($path, '/Migrations/') || str_contains($path, '/Replays/') || str_contains($path, '/Seeders/') || in_array($path, self::OWN, true)) {
                    continue;
                }
                $text = (string) file_get_contents($file->getPathname());
                if (! preg_match('/CoinBalance|CoinCredit|CoinDebit|CoinHelper|decrementUserCoins|decrementCoinsById|UPDATE\s+users\s+SET/i', $text)) {
                    continue;
                }
                $count = 0;
                foreach (preg_split('/\R/', $text) as $line) {
                    if (preg_match('#^\s*(//|\*|/\*|\#)#', $line)) {
                        continue;
                    }
                    $count += preg_match_all(self::DOOR, $line);
                }
                if ($count > 0) {
                    $found[$path] = $count;
                }
            }
        }
        ksort($found);

        return $found;
    }

    public function test_no_new_caller_of_a_helper_door_and_none_grows(): void
    {
        foreach ($this->callers(dirname(__DIR__, 4)) as $path => $calls) {
            $this->assertArrayHasKey($path, self::BASELINE, "{$path} moves the coin balance without a ledger line: use CoinCredit::credit / CoinDebit::charge");
            $this->assertLessThanOrEqual(self::BASELINE[$path], $calls, "{$path} has more helper-door calls than the baseline");
        }
    }

    public function test_the_baseline_is_exact_so_it_shrinks_with_the_code_and_the_scan_is_not_blind(): void
    {
        $baseline = self::BASELINE;
        ksort($baseline);

        $this->assertSame($baseline, $this->callers(dirname(__DIR__, 4)), 'a listed caller was converted or removed (lower or drop its number here: the ratchet only goes down) or the pattern went blind');
    }

    public function test_the_pattern_catches_each_door(): void
    {
        foreach ([
            'CoinBalance::add($user, 5);',
            '$after = CoinBalance::increase($user, 5);',
            'CoinBalance::settle($user, $after);',
            'CoinHelper::applyCoinLog($log);',
            '$x = CoinCredit::add($user, 5);',
            '$after = app(UserRepository::class)->decrementUserCoins($user, $price);',
            '$this->userRepository->decrementCoinsById($user->id, $price);',
            '"UPDATE users SET `{$column}` = `{$column}` + ?, updated_at = ? WHERE id = ?",',
        ] as $line) {
            $this->assertSame(1, preg_match(self::DOOR, $line), $line);
        }
        $this->assertSame(0, preg_match(self::DOOR, 'CoinCredit::credit($user, 5, $type);'));
        $this->assertSame(0, preg_match(self::DOOR, 'CoinDebit::charge($user, 5, $type, $key);'));
    }
}
