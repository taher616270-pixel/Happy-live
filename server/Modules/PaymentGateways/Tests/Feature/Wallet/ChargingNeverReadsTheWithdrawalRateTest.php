<?php

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use Modules\PaymentGateways\Services\ChargeRepoService;
use PHPUnit\Framework\TestCase;

/**
 * Owner 2026-11-05: charging is a COIN COUNT; it has nothing to do with the salary-withdrawal feature. Its rate keys
 * (withdrawal_rate_user_to_*) are set on a page that only exists with that feature, so a build without it has no rate and
 * any charge that reads one is dead on day one.
 *
 * The only readers left in this feature convert a person's DOLLAR EARNINGS into coins (the app's "send my earnings to a
 * user / an agency" endpoints and the host-agency wallet paths). They are listed here by file and by method on purpose: a new
 * reader anywhere else (a panel action, a coin transfer between people, a grid) fails this test.
 */
class ChargingNeverReadsTheWithdrawalRateTest extends TestCase
{
    /** earnings (dollars) -> coins conversions: not charging, awaiting a move to salary_withdrawal (see the 1.9.0 changelog) */
    // none any more: the dollars-to-coins conversion is priced by the one coin price and the conversion percent (payment_gateways 1.10.55, ConvertRates), and no file here reads a withdrawal rate
    private const EARNINGS_CONVERSION_FILES = [];

    /** the methods of the repo service that move COINS between people or write the charge row: they never touch a rate */
    private const COIN_ONLY_METHODS = [
        'sendMoney', 'charge', 'chargeAgency', 'chargeAgencyNew', 'agencyCharge',
        'chargeAgencyToAnother', 'handleAgencyCharge', 'handleUserCharge', 'processAgencyCharge', 'processUserCharge',
    ];

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return string[] relative paths of every shipped php file of the feature that mentions the rate */
    private function readers(): array
    {
        $found = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root(), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            $rel = substr($path, strlen(str_replace('\\', '/', $this->root())) + 1);
            if ($file->getExtension() !== 'php' || str_starts_with($rel, 'Tests/') || str_starts_with($rel, 'Database/')) {
                continue;
            }
            $src = (string) file_get_contents($path);
            if (str_contains($src, 'withdrawal_rate') || str_contains($src, 'WithdrawalRate')) {
                $found[] = $rel;
            }
        }
        sort($found);

        return $found;
    }

    public function test_only_the_earnings_conversions_name_the_withdrawal_rate(): void
    {
        $this->assertSame(
            self::EARNINGS_CONVERSION_FILES,
            $this->readers(),
            'A file of payment_gateways reads the withdrawal rate. Charging (panel, agency transfers, country sale) is a coin count and must not.'
        );
    }

    public function test_the_admin_actions_and_every_coin_transfer_method_never_read_it(): void
    {
        foreach (['Admin/Actions/UsersChargeAction.php', 'Admin/Actions/ChargeAction2.php', 'Admin/Controllers/ChargeController.php', 'Services/ShippingAgencyCoinsEngine.php'] as $rel) {
            $src = (string) file_get_contents($this->root() . '/' . $rel);
            $this->assertStringNotContainsString('WithdrawalRate', $src, $rel);
            $this->assertStringNotContainsString('withdrawal_rate', $src, $rel);
        }

        $lines = file((new \ReflectionClass(ChargeRepoService::class))->getFileName());
        foreach (self::COIN_ONLY_METHODS as $name) {
            $m = new \ReflectionMethod(ChargeRepoService::class, $name);
            $body = implode('', array_slice($lines, $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1));
            $this->assertStringNotContainsString('WithdrawalRate', $body, "$name reads the withdrawal rate");
            $this->assertStringNotContainsString('withdrawal_rate', $body, "$name reads the withdrawal rate");
        }
    }
}
