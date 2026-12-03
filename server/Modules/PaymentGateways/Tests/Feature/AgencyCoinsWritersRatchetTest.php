<?php

namespace Modules\PaymentGateways\Tests\Feature;

use PHPUnit\Framework\TestCase;

/**
 * #622: agencies.coins is written by Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine and nowhere else. Before it, five
 * places wrote it on their own - two with `$agency->coins += n; $agency->save()` on a model loaded without a lock, which
 * declares a balance and erases whatever committed in between (a 100-coin debit vanished in the probe).
 *
 * A write of a column NAMED `coins` cannot be told from its table by a scan (users, countries and core wallets have one
 * too), so this counts, per file, every line that writes a `coins` column outside the money engines. The list in
 * Tests/Fixtures/agency-coins-writers-ratchet.json is every such line that existed when the ratchet arrived; it can
 * only go DOWN. A new file, or more lines in a listed file, fails here: route a new agency write through
 * ShippingAgencyCoinsEngine (adjustAgencyCoinsInTransaction / panelChargeAgency / ownerAdjustAgency), or, for another
 * table, say which in the baseline entry's reason after a review.
 *
 * Regenerate (after REMOVING writers, never to admit one): COINS_RATCHET_WRITE=1 phpunit tests/Feature/AgencyCoinsWritersRatchetTest.php
 * Pure file scan, no database.
 */
class AgencyCoinsWritersRatchetTest extends TestCase
{
    private const BASELINE = __DIR__ . '/../Fixtures/agency-coins-writers-ratchet.json';

    /** The engines that own a coins column (each one locks, bounds and ledgers it). Their writes are the point, not the problem. */
    private const ENGINES = [
        'Modules/PaymentGateways/Services/ShippingAgencyCoinsEngine.php',   // agencies.coins
        'Modules/AdminPositions/Services/EntityWalletService.php',              // region / country entity wallets
    ];

    /** A write of a coins column: increment/decrement, `->coins +=/-=/=`, an array key assigned a DB::raw, raw SQL `SET coins`. */
    private const WRITE = "/(?:increment|decrement)(?:Quietly)?\(\s*['\"]coins['\"]|->coins\s*(?:\+=|-=|=(?![=>])|\+\+|--)|['\"]coins['\"]\s*=>\s*DB::raw|->(?:update|updateQuietly)\(\s*\[[^\]]*['\"]coins['\"]\s*=>|forceFill\([^;]*['\"]coins['\"]\s*=>|setAttribute\(\s*['\"]coins['\"]|\bSET\s+`?coins`?\s*=|\bcoins\s*=\s*`?coins`?\s*[-+]|\bmoveCoinsLocked\s*\(/i";

    /** A file that handles agencies: its `coins` writes are the ones this card is about. */
    private const AGENCY_FILE = '/ShippingAgency|\bAgency\b|\bagencies\b|\$\w*[aA]gency\b/';

    private const AGENCY_BASELINE = __DIR__ . '/../Fixtures/agency-coins-agency-files-ratchet.json';

    /** a baseline file as file => count; an entry is a plain count or {"count": N, "reason": "..."} (a reviewed, classified write) */
    private function counts(string $file): array
    {
        $raw = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

        return array_map(fn ($v) => is_array($v) ? (int) $v['count'] : (int) $v, $raw);
    }

    /** the regenerated counts, keeping the reason of every entry that had one */
    private function withReasons(array $now, string $file): array
    {
        $old = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
        foreach ($now as $path => $count) {
            if (is_array($old[$path] ?? null) && isset($old[$path]['reason'])) {
                $now[$path] = ['count' => $count, 'reason' => $old[$path]['reason']];
            }
        }

        return $now;
    }

    /** @return array<string, int> every file that writes a coins column, per line */
    private function scan(bool $agencyFilesOnly = false): array
    {
        $root = dirname(__DIR__, 4);
        $found = [];

        foreach (['app', 'Modules'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                if (in_array($path, self::ENGINES, true) || str_contains($path, '/Tests/') || str_contains($path, '/Migrations/')) {
                    continue;
                }

                $text = (string) file_get_contents($file->getPathname());
                if ($agencyFilesOnly && ! preg_match(self::AGENCY_FILE, $text)) {
                    continue;
                }
                $count = 0;
                foreach (preg_split('/\R/', $text) as $line) {
                    $code = preg_replace('#^\s*(//|\*|/\*).*$#', '', $line);   // not comments
                    if (preg_match(self::WRITE, $code)) {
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

    public function test_nothing_new_writes_a_coins_column_outside_the_money_engines(): void
    {
        $now = $this->scan();

        if (getenv('COINS_RATCHET_WRITE') === '1') {
            file_put_contents(self::BASELINE, json_encode($this->withReasons($now, self::BASELINE), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
            $this->markTestIncomplete('baseline written: ' . count($now) . ' files');
        }

        $baseline = $this->counts(self::BASELINE);

        $worse = [];
        foreach ($now as $file => $count) {
            if ($count > ($baseline[$file] ?? 0)) {
                $worse[] = "{$file}: {$count} writes, the baseline allows " . ($baseline[$file] ?? 0);
            }
        }

        $stale = [];
        foreach ($baseline as $file => $count) {
            if (($now[$file] ?? 0) < $count) {
                $stale[] = "{$file}: the baseline says {$count}, the code has " . ($now[$file] ?? 0);
            }
        }
        $this->assertSame([], $stale, "The baseline admits more writes than the code has. A ratchet only goes down: lower it (COINS_RATCHET_WRITE=1) so the next writer cannot hide in the slack.
" . implode("
", $stale));

        $this->assertSame([], $worse, "A write of a `coins` column appeared outside the money engines. For agencies.coins use ShippingAgencyCoinsEngine.\n" . implode("\n", $worse));
    }

    /**
     * The same scan narrowed to files that handle agencies: this is the list of places that still write an agency's coins
     * outside the engine (each under its own lock today, but the rule is one writer). It can only go down.
     */
    public function test_agency_handling_files_do_not_gain_a_coins_writer(): void
    {
        $now = $this->scan(true);

        if (getenv('COINS_RATCHET_WRITE') === '1') {
            file_put_contents(self::AGENCY_BASELINE, json_encode($this->withReasons($now, self::AGENCY_BASELINE), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "
");
            $this->markTestIncomplete('agency baseline written: ' . count($now) . ' files');
        }

        $baseline = $this->counts(self::AGENCY_BASELINE);
        $worse = [];
        foreach ($now as $file => $count) {
            if ($count > ($baseline[$file] ?? 0)) {
                $worse[] = "{$file}: {$count} writes, the baseline allows " . ($baseline[$file] ?? 0);
            }
        }

        $stale = [];
        foreach ($baseline as $file => $count) {
            if (($now[$file] ?? 0) < $count) {
                $stale[] = "{$file}: the baseline says {$count}, the code has " . ($now[$file] ?? 0);
            }
        }
        $this->assertSame([], $stale, "The agency baseline admits more writes than the code has: lower it (COINS_RATCHET_WRITE=1).
" . implode("
", $stale));

        $this->assertSame([], $worse, "An agency file gained a write of a coins column. Use ShippingAgencyCoinsEngine.
" . implode("
", $worse));
    }

    public function test_the_sites_moved_onto_the_engine_are_off_the_agency_baseline(): void
    {
        $baseline = $this->counts(self::AGENCY_BASELINE);

        foreach (['app/Admin/Actions/ChargeAction2.php'] as $fixed) {
            $this->assertArrayNotHasKey($fixed, $baseline, "{$fixed} must not be grandfathered");
        }
        // ChargeRepoService still holds its two agency receivers (chargeAgency / the host path), not the three moved lines
        $this->assertLessThan(5, $baseline['Modules/PaymentGateways/Services/ChargeRepoService.php'] ?? 0);
    }

    /**
     * The ratchet above counts `coins` columns; the other half of an agency -> user transfer is users.coin_balance. An
     * `increment('coin_balance', $x)` of a figure that is not a whole number is how 0.6 coins became 1 (the agency side cut the amount
     * to an int, the receiver side added it raw). In ChargeRepoService every such figure must be an `int` parameter of its
     * method or cast `(int)` before the write. A site that is known not to be (listed below) can only be fixed, never added to.
     */
    public function test_every_di_write_in_the_agency_charge_service_takes_a_whole_number(): void
    {
        $known = [];   // nothing is known to be unsafe any more (#634 was the last): a site can only be fixed, never added here
        $source = (string) file_get_contents(dirname(__DIR__, 4) . '/Modules/PaymentGateways/Services/ChargeRepoService.php');

        preg_match_all('/function\s+(\w+)\s*\(([^)]*)\)/', $source, $fns, PREG_OFFSET_CAPTURE);
        // the old `increment('coin_balance', $x)` form and its replacement `CoinCredit::credit($user, $x, ..)` / `CoinCredit::add($user, $x)`
        preg_match_all("/(?:(?:increment|decrement)\\(\\s*['\"]coin_balance['\"]|CoinCredit::(?:credit|add)\\(\\s*\\\$\\w+)\\s*,\\s*(\\\$\\w+)/", $source, $writes, PREG_OFFSET_CAPTURE);

        $bad = [];
        foreach ($writes[1] as $i => [$var, $at]) {
            $fn = null;
            foreach ($fns[0] as $k => [$sig, $pos]) {
                if ($pos < $at) {
                    $fn = ['name' => $fns[1][$k][0], 'params' => $fns[2][$k][0], 'from' => $pos];
                }
            }
            $body = substr($source, $fn['from'], $at - $fn['from']);
            $ok = preg_match('/\bint\s+' . preg_quote($var, '/') . '\b/', $fn['params'])
                || preg_match('/' . preg_quote($var, '/') . '\s*=\s*\(int\)/', $body);
            if (! $ok && ! in_array($fn['name'] . ':' . $var, $known, true)) {
                $bad[] = $fn['name'] . ':' . $var;
            }
        }

        $this->assertSame([], $bad, "users.coin_balance is written with a figure that is not a whole number: " . implode(', ', $bad));
        $this->assertGreaterThanOrEqual(2, count($writes[1]), 'the scan found nothing to judge');
    }

    public function test_the_three_sites_of_622_are_off_the_baseline(): void
    {
        $baseline = $this->counts(self::BASELINE);

        foreach (['app/Admin/Actions/ChargeAction2.php'] as $fixed) {
            $this->assertArrayNotHasKey($fixed, $baseline, "{$fixed} writes agencies.coins through the engine now and must not be grandfathered");
        }
    }

    public function test_the_scan_sees_a_writer_when_there_is_one(): void
    {
        $writes = ['$agency->coins++;', '$a->coins--;', '$agency->forceFill([\'coins\' => 5]);', "\$a->setAttribute('coins', 5);", "\$a->incrementQuietly('coins', 1);",
            "DB::table('agencies')->where('id', 1)->update(['coins' => 0]);", "\$a->update(['name' => 'x', 'coins' => 5]);",
            '$agency->coins += $coins;', '$a->coins -= 5;', '$a->coins = 0;', "\$x->increment('coins', 5);", "\$x->decrement(\"coins\", \$n);",
            "'coins' => DB::raw('coins + 5'),", "DB::statement('UPDATE agencies SET coins = coins - 5 WHERE id = 1');", "UPDATE agencies SET `coins` = 0", "Wallet::moveCoinsLocked('agencies', \$id, 5, 'a', 'b');", "\$x = ShippingAgencyCoinsEngine::moveCoinsLocked(\$t, 1, -5, 'a', 'b');"];
        $reads = ["\$a->update(['name' => 'x']);", "\$a->forceFill(['name' => 'x']);", '$coins = $agency->coins;', '$agency->coins == 0', '$agency->coins >= $n', "where('coins', 5)", "'coins' => \$agency->coins,", '$a->coins === 1'];

        foreach ($writes as $w) {
            $this->assertSame(1, preg_match(self::WRITE, $w), "should be seen: {$w}");
        }
        foreach ($reads as $r) {
            $this->assertSame(0, preg_match(self::WRITE, $r), "should not be seen: {$r}");
        }
    }
}
