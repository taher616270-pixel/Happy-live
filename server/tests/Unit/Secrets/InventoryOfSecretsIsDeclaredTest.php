<?php

namespace Tests\Unit\Secrets;

use App\Support\Secrets\SecretInventory;
use Tests\TestCase;

/**
 * The inventory of the settings that hold a secret (App\Support\Secrets\SecretInventory, from adam's review) against the real feature.json files: the vault
 * encrypts only what a manifest (slots.data.secrets) declares, so a secret nobody declared is stored in the clear. No invented manifests: the files on disk.
 *
 * The ceiling is tests/baselines/secrets-declared-ratchet.json - the pairs not declared yet. It only goes down: a pair outside it that is not declared
 * fails, and a listed pair that is declared now has to leave the list. When it is empty every secret of the inventory is encrypted, and production may turn
 * the encryption on (until then the boot and secrets:encrypt --apply refuse there). Never add a pair to make this pass: declare it in the manifest.
 */
final class InventoryOfSecretsIsDeclaredTest extends TestCase
{
    private const BASELINE = '/tests/baselines/secrets-declared-ratchet.json';

    /** @return array<string, list<string>> */
    private static function baseline(): array
    {
        $decoded = json_decode((string) file_get_contents(dirname(__DIR__, 3) . self::BASELINE), true);
        self::assertIsArray($decoded['undeclared'] ?? null);

        return $decoded['undeclared'];
    }

    public function test_no_secret_of_the_inventory_is_left_undeclared_beyond_the_ceiling(): void
    {
        $new = [];
        foreach (SecretInventory::undeclared() as $module => $keys) {
            foreach ($keys as $key) {
                if (! in_array($key, self::baseline()[$module] ?? [], true)) {
                    $new[] = "{$module}: {$key}";
                }
            }
        }

        $this->assertSame([], $new, "These secrets are not declared in slots.data.secrets of their feature.json (the vault would store them in the clear):\n  " . implode("\n  ", $new));
    }

    public function test_a_listed_secret_that_is_declared_now_leaves_the_ceiling(): void
    {
        $now = SecretInventory::undeclared();
        $over = [];
        foreach (self::baseline() as $module => $keys) {
            foreach ($keys as $key) {
                if (is_dir(base_path("Modules/{$module}")) && ! in_array($key, $now[$module] ?? [], true)) {
                    $over[] = "{$module}: {$key}";
                }
            }
        }

        $this->assertSame([], $over, 'These are declared now: take them out of tests/baselines/secrets-declared-ratchet.json and lower "total".');
    }

    public function test_the_ceiling_total_is_what_it_lists_and_names_only_inventory_pairs(): void
    {
        $decoded = json_decode((string) file_get_contents(dirname(__DIR__, 3) . self::BASELINE), true);

        $this->assertSame(array_sum(array_map('count', $decoded['undeclared'])), $decoded['total']);
        foreach ($decoded['undeclared'] as $module => $keys) {
            $known = array_merge(SecretInventory::SETTINGS[$module] ?? [], SecretInventory::COLUMNS[$module] ?? []);
            $this->assertNotSame([], $known, "{$module} is not in the inventory");
            $this->assertSame([], array_diff($keys, $known), "{$module} lists a key the inventory does not have");
        }
    }

    public function test_every_secret_the_code_marks_is_in_the_inventory(): void
    {
        $inventory = [];
        foreach (SecretInventory::SETTINGS as $keys) {
            array_push($inventory, ...array_map('strtolower', $keys));
        }

        $stray = [];
        foreach (SecretInventory::markedInCode() as $module => $keys) {
            foreach ($keys as $key) {
                if (! in_array($key, $inventory, true) && ! in_array($key, SecretInventory::MARKED_BUT_NOT_SECRET, true)) {
                    $stray[] = "{$module}: {$key}";
                }
            }
        }

        $this->assertSame([], $stray, "The code marks these as secrets and the inventory (SecretInventory::SETTINGS) does not list them:\n  " . implode("\n  ", $stray));
    }

    public function test_a_module_the_statuses_enable_has_a_feature_json(): void
    {
        $file = base_path('modules_statuses.json');
        $statuses = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
        $without = [];
        foreach (array_keys(array_filter((array) $statuses)) as $module) {
            if (is_dir(base_path("Modules/{$module}")) && ! is_file(base_path("Modules/{$module}/feature.json"))) {
                $without[] = $module;
            }
        }

        $this->assertSame([], $without, 'An enabled module with no feature.json cannot declare its secrets: ' . implode(', ', $without));
    }

    public function test_a_module_folder_without_a_feature_json_declares_nothing(): void
    {
        $root = sys_get_temp_dir() . '/secrets_inv_' . bin2hex(random_bytes(5));
        mkdir($root . '/PaymentStripe', 0777, true);
        mkdir($root . '/PaymentOpay', 0777, true);
        file_put_contents($root . '/PaymentOpay/feature.json', json_encode(['slots' => ['data' => ['secrets' => ['settings' => ['OPAY_SECRET_KEY']]]]]));

        try {
            $undeclared = SecretInventory::undeclared($root);

            $this->assertSame(['stripe_secret_key', 'stripe_test_secret_key', 'stripe_webhook_secret'], $undeclared['PaymentStripe'], 'a folder with no feature.json: all of it undeclared');
            $this->assertArrayNotHasKey('PaymentOpay', $undeclared, 'declared (in lower case) once');
            $this->assertArrayNotHasKey('PaymentPayPal', $undeclared, 'a module that is not in the tree says nothing');
        } finally {
            unlink($root . '/PaymentOpay/feature.json');
            rmdir($root . '/PaymentOpay');
            rmdir($root . '/PaymentStripe');
            rmdir($root);
        }
    }

    public function test_a_declared_key_written_in_capitals_counts_as_declared(): void
    {
        $root = sys_get_temp_dir() . '/secrets_inv_' . bin2hex(random_bytes(5));
        mkdir($root . '/PaymentStripe', 0777, true);
        file_put_contents($root . '/PaymentStripe/feature.json', json_encode(['slots' => ['data' => ['secrets' => ['settings' => ['STRIPE_SECRET_KEY', 'Stripe_Test_Secret_Key']]]]]));

        try {
            $undeclared = SecretInventory::undeclared($root);

            $this->assertSame(['stripe_webhook_secret'], $undeclared['PaymentStripe'], 'the two capitalised keys are declared, the third is not');
        } finally {
            unlink($root . '/PaymentStripe/feature.json');
            rmdir($root . '/PaymentStripe');
            rmdir($root);
        }
    }
}
