<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Unit\Settlement;

use App\Features\ManifestSlots;
use Modules\Wallet\Settlement\SettlementHooks;
use PHPUnit\Framework\TestCase;

/** feature.json declares the manifest slots the wallet registers at run time, with the same names and shapes. */
final class DeclaredManifestSlotsTest extends TestCase
{
    protected function setUp(): void
    {
        ManifestSlots::flush();
    }

    protected function tearDown(): void
    {
        ManifestSlots::flush();
    }

    private function declared(): array
    {
        $m = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/feature.json'), true);
        $out = [];
        foreach ($m['manifest_slots'] ?? [] as $name => $spec) {
            $out[$name] = $spec['shape'];
        }
        ksort($out);

        return $out;
    }

    public function test_the_declaration_matches_what_the_provider_registers(): void
    {
        SettlementHooks::register();
        $registered = [];
        foreach (ManifestSlots::names() as $name) {
            $registered[$name] = ManifestSlots::isObject($name) ? 'object' : 'list';
        }
        ksort($registered);

        $this->assertSame($registered, $this->declared());
        $this->assertSame(['ledger_accounts' => 'list', 'wallet_charge_types' => 'list', 'wallet_credit_types' => 'list'], $registered);
    }
}
