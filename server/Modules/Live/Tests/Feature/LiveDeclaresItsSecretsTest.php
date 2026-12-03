<?php

namespace Modules\Live\Tests\Feature;

use App\Support\Secrets\SecretInventory;
use Tests\TestCase;

/**
 * The vault encrypts only the keys a feature declares in `slots.data.secrets`, and `secrets:encrypt --apply` refuses on a server while a secret of the
 * inventory is undeclared. Live declares the two secrets it reads for UTD Stream, and every secret its code marks is among them.
 */
class LiveDeclaresItsSecretsTest extends TestCase
{
    public function test_live_declares_the_secrets_the_inventory_names_for_it(): void
    {
        $this->assertSame(['live.utd_stream.callback_secret', 'live.utd_stream.server_secret'], $this->sorted(SecretInventory::SETTINGS['Live']));
        $declared = array_keys(SecretInventory::declaredBy(base_path('Modules/Live/feature.json')));
        $this->assertSame($this->sorted(SecretInventory::SETTINGS['Live']), $this->sorted($declared));
    }

    public function test_the_undeclared_list_of_the_vault_does_not_name_live(): void
    {
        $this->assertArrayNotHasKey('Live', SecretInventory::undeclared());
    }

    public function test_every_secret_the_live_code_marks_is_declared(): void
    {
        $marked = SecretInventory::markedInCode()['Live'] ?? [];
        $declared = SecretInventory::declaredBy(base_path('Modules/Live/feature.json'));
        $this->assertIsArray($marked);
        foreach ($marked as $key) {
            $this->assertArrayHasKey(strtolower($key), $declared, $key);
        }
    }

    /** @return list<string> */
    private function sorted(array $keys): array
    {
        $keys = array_map('strtolower', $keys);
        sort($keys);

        return $keys;
    }
}
