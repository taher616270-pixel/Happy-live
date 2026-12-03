<?php

namespace Modules\Wallet\Tests\Feature;

use PHPUnit\Framework\TestCase;

/**
 * Ratchet (L3e; the dollar twin of NoCoinWriteOutsideLedgerTest): a raw write of the dollar pots (users_wallets / agency_wallets: balance, cut_amount,
 * pending_amount) outside the wallet's own door moves dollars the coin ledger never hears of. The pots are written ONLY through the wallet's choke
 * point (Concerns/ManagesLedgerWallet, used by WalletHelper for users and AgencyWalletHelper for agencies) and the forfeit; the files below are the
 * known other writers (file => writes), counted from the code of 11-12. The list may only shrink: a new writer, or one more write in a listed file, fails here.
 *
 * What counts as a write, in the CODE of a file that names a pot (comments are removed first): an assignment to the property of any of the three columns
 * (`=`, `+=`, `-=`, `.=`, `++`, `--`), increment / decrement of one, a statement with an array key of one of them inside update / forceFill / fill / create /
 * insert / upsert / updateOrCreate / firstOrCreate / updateWallet (over as many lines as the call has), and an SQL `SET` whose assignments include one.
 *
 * The inventory (L3e step 1), who writes a dollar pot today:
 *   - credit (a target is earned): UserEarningsObserver (queues UpdateUserWalletBalances) -> WalletHelper::addAllBalancesByDiffs -> ManagesLedgerWallet::ledgerCredit
 *     for the host; the agency's commission by FeatureCall agency.credit_commission -> AgencyWalletHelper -> the same trait; a BD's earnings never touch a
 *     wallet (bd_monthly_earnings rows, BdEarningsLedger: its own rows, counted below).
 *   - payout / hold / settle: WalletHelper::adjustPaid / reserve / settleReservation and AgencyWalletHelper -> the same trait.
 *   - OUTSIDE the trait (the baseline): UserWalletService::storeTransaction (the dollar_wallet.store_transaction call of the payment gateways: add / cut),
 *     WalletHelper's own hold line of the legacy request, WalletService::transfer (user to user, through WalletRepository::updateWallet), the legacy
 *     approve / reject of the old withdrawal screen (UserWithdrawalController: cut_amount and pending_amount by hand, no ledger leg), and the earnings rows' own
 *     cut_amount (user_target_earnings / agency_target_earnings and the like: a record of what was paid out of the pot, not a pot) and BdEarningsLedger (the BD's rows).
 *   - the account removal forfeits the balance in AccountForfeit (the wallet's own, with its ledger leg).
 * Pure file scan of non-test PHP, only files that name a dollar pot.
 */
class NoDollarWalletWriteOutsideWalletTest extends TestCase
{
    /** file => writes today */
    private const BASELINE = [
        // the earnings rows (user_target_earnings / agency_target_earnings): the record of what was paid out of the pot, written next to the pot's own payout
        'Modules/AgencyApp/Actions/EarningsAction.php' => 3,
        'Modules/AgencyApp/Actions/PayEarningsAction.php' => 4,
        // the BD's rows (bd_monthly_earnings: hold, settle, cut), the BD has no wallet row
        'Modules/Bd/Services/BdEarningsLedger.php' => 4,
        // a hold of a user's withdrawal in the legacy request path
        'Modules/Wallet/Helpers/WalletHelper.php' => 1,
        // the legacy approve (cut_amount up, pending_amount down) and reject (pending_amount down) of the old withdrawal screen
        'Modules/Wallet/Http/Controllers/Web/UserWithdrawalController.php' => 3,
        // the generic update / create of the wallet repository (the transfer below goes through it)
        'Modules/Wallet/Repositories/Eloquent/WalletRepository.php' => 1,
        // the dollar_wallet.store_transaction call of the payment gateways: the first row of a user (three zero columns), add / cut
        'Modules/Wallet/Services/UserWalletService.php' => 5,
        // user to user transfer, through WalletRepository::updateWallet
        'Modules/Wallet/Services/WalletService.php' => 2,
        // the cut of a dollar pot kind (a charge on the wallet's own user / agency pots): one UPDATE that carries its own sufficiency test, inside the caller's transaction
        'Modules/Wallet/Support/WalletOwnPots.php' => 1,
        // an old withdrawal request that blocks the move (the old door answers 410): its held dollars are released (pending down) or paid (pending to cut) in one statement per request, with the wallet log row next; a paid one also writes its ledger leg (WithdrawalLedger::approved), a returned one moves no money out
        'Modules/Withdrawal/Services/OldMoveBlockers.php' => 3,
    ];

    /** the wallet's own writers */
    private const OWN = [
        'Modules/Wallet/Concerns/ManagesLedgerWallet.php',
        'Modules/Wallet/Services/Ledger/AccountForfeit.php',
    ];

    private const POT = '/UserWallet\b|AgencyWallet\b|users_wallets|agency_wallets|ManagesLedgerWallet|WalletRepository|ledgerReserve/';

    private const COLUMNS = '(?:balance|cut_amount|pending_amount)';

    private const WRITING_CALLS = 'update|forceFill|fill|create|insert|insertGetId|upsert|updateOrCreate|firstOrCreate|updateWallet|updateOrInsert';

    /** the code of a file with its comments taken out (the line structure is kept) */
    private function code(string $text): string
    {
        $out = '';
        foreach (token_get_all($text) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    $out .= str_repeat("\n", substr_count($token[1], "\n"));

                    continue;
                }
                $out .= $token[1];
            } else {
                $out .= $token;
            }
        }

        return $out;
    }

    /** the number of writes of a dollar pot column in the code */
    private function countWrites(string $code): int
    {
        $c = self::COLUMNS;
        $count = 0;
        // $x->balance = / += / -= / .= / ++ / --
        $count += (int) preg_match_all('/->' . $c . '\s*(?:[-+*\/.]?=(?![=>])|\+\+|--)/', $code);
        $count += (int) preg_match_all('/(?:\+\+|--)\s*\$[A-Za-z_]+->' . $c . '\b/', $code);
        // increment('balance', ..) / decrement('cut_amount', ..)
        $count += (int) preg_match_all('/(?:in|de)crement(?:Each)?\(\s*[\'"]' . $c . '[\'"]/', $code);
        // an array key of a column inside a writing call, over as many lines as the call has
        $count += $this->callsWithKey($code);
        // SQL: SET a = .., balance = ..  (any position in the list of assignments)
        $count += (int) preg_match_all('/\bSET\b[^;]{0,300}?`?\b' . $c . '`?\s*=(?!=)/is', $code);

        return $count;
    }

    private function callsWithKey(string $code): int
    {
        $count = 0;
        $c = self::COLUMNS;
        if (preg_match_all('/(?:->|::)(?:' . self::WRITING_CALLS . ')\s*\(/', $code, $m, PREG_OFFSET_CAPTURE) === 0) {
            return 0;
        }
        foreach ($m[0] as [$match, $offset]) {
            $start = $offset + strlen($match);
            $depth = 1;
            $i = $start;
            $len = strlen($code);
            while ($i < $len && $depth > 0) {
                $ch = $code[$i];
                $depth += $ch === '(' ? 1 : ($ch === ')' ? -1 : 0);
                $i++;
            }
            $args = substr($code, $start, $i - $start);
            $count += (int) preg_match_all('/[\'"]' . $c . '[\'"]\s*=>/', $args);
        }

        return $count;
    }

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
                if (preg_match(self::POT, $text) !== 1) {
                    continue;
                }
                $writes = $this->countWrites($this->code($text));
                if ($writes > 0) {
                    $found[$path] = $writes;
                }
            }
        }
        ksort($found);

        return $found;
    }

    /**
     * @param  array<string, int>  $found
     * @param  array<string, int>  $baseline
     *
     * @return list<string> what breaks the ratchet: a file that is not in the baseline, or that writes more than the baseline says
     */
    private function violations(array $found, array $baseline): array
    {
        $out = [];
        foreach ($found as $path => $writes) {
            if (! array_key_exists($path, $baseline)) {
                $out[] = "$path writes a dollar pot (users_wallets / agency_wallets) by hand: $writes write(s). Move the movement onto the trait of the wallet (WalletHelper / AgencyWalletHelper).";
            } elseif ($writes > $baseline[$path]) {
                $out[] = "$path has $writes raw writes of a dollar pot, the baseline says {$baseline[$path]}.";
            }
        }

        return $out;
    }

    public function test_no_new_raw_writer_of_a_dollar_pot_and_none_grows(): void
    {
        $this->assertSame([], $this->violations($this->writers(dirname(__DIR__, 4)), self::BASELINE));
    }

    public function test_the_baseline_only_shrinks(): void
    {
        $now = $this->writers(dirname(__DIR__, 4));

        foreach (self::BASELINE as $path => $writes) {
            $this->assertArrayHasKey($path, $now, "$path no longer writes a dollar pot by hand: remove it from the baseline.");
            $this->assertSame($writes, $now[$path], "$path now has {$now[$path]} raw writes, the baseline says $writes: lower it.");
        }
    }

    /** every shape of a write that the scan must see, one per line of a planted file */
    public function test_the_scan_sees_every_shape_of_a_write(): void
    {
        $shapes = [
            '$w->balance = 5;', '$w->balance += 5;', '$w->cut_amount -= 5;', '$w->pending_amount .= 5;', '$w->balance++;', '$w->cut_amount--;', '++$w->balance;',
            "\$w->increment('balance', 5);", "\$w->decrement('pending_amount', 5);",
            "\$w->update(['balance' => 5]);", "\$w->forceFill(['cut_amount' => 5]);", "UserWallet::create(['user_id' => 1, 'balance' => 5]);",
            "DB::table('users_wallets')->insert(['balance' => 5]);", "DB::table('users_wallets')->upsert([['balance' => 5]], ['id']);",
            "UserWallet::updateOrCreate(['user_id' => 1], ['pending_amount' => 5]);", "\$this->repo->updateWallet(1, ['cut_amount' => 5]);",
            "\$w->update([\n    'updated_at' => now(),\n    'balance' => 5,\n]);",
            "DB::update('UPDATE users_wallets SET balance = balance + 1 WHERE id = 1');",
            "DB::update('UPDATE users_wallets SET updated_at = NOW(), balance = 1 WHERE id = 1');",
            "DB::update('UPDATE users_wallets SET `cut_amount` = `cut_amount` + 1');",
        ];
        foreach ($shapes as $shape) {
            $this->assertSame(1, $this->countWrites($this->code("<?php\n$shape\n")), "not seen: $shape");
        }
        foreach (['// $w->balance = 5;', '/* $w->cut_amount += 1; */', '$x = $w->balance;', "\$a = ['balance' => 5];", '$w->balance == 5;', "\$v = \$w->pluck('balance');"] as $quiet) {
            $this->assertSame(0, $this->countWrites($this->code("<?php\n$quiet\n")), "seen but it is no write: $quiet");
        }
    }

    public function test_a_writer_that_is_not_in_the_baseline_breaks_the_ratchet_and_a_listed_one_that_grows_too(): void
    {
        $dir = sys_get_temp_dir() . '/dollar-ratchet-' . bin2hex(random_bytes(4));
        mkdir($dir . '/Modules/Some/Services', 0777, true);
        mkdir($dir . '/app', 0777, true);
        file_put_contents($dir . '/Modules/Some/Services/X.php', "<?php\n\$w = UserWallet::find(1);\n\$w->increment('balance', 5);\n");

        try {
            $found = $this->writers($dir);
            $this->assertSame(['Modules/Some/Services/X.php' => 1], $found);
            $this->assertCount(1, $this->violations($found, []), 'not in the baseline');
            $this->assertCount(1, $this->violations($found, ['Modules/Some/Services/X.php' => 0]), 'more than the baseline');
            $this->assertSame([], $this->violations($found, ['Modules/Some/Services/X.php' => 1]));
        } finally {
            unlink($dir . '/Modules/Some/Services/X.php');
            rmdir($dir . '/Modules/Some/Services');
            rmdir($dir . '/Modules/Some');
            rmdir($dir . '/Modules');
            rmdir($dir . '/app');
            rmdir($dir);
        }
    }
}
