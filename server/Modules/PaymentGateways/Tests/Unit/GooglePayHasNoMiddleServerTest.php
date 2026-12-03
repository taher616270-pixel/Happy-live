<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Unit;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Owner 2026-11-21: the middle server that used to verify Google purchases (a verifier of its own, behind `google_pay_payment_url` and
 * `google_pay_node_server_name`) was shut down long ago and must not come back in any form. The server asks Google itself with the customer's own service
 * account. This ratchet reads the code of the payment gateways (their modules, the secrets lists and the config): the words of the old arrangement fail it. The
 * migration that removes the two settings rows, the changelogs and the tests are history and say it.
 */
final class GooglePayHasNoMiddleServerTest extends TestCase
{
    use DatabaseTransactions;

    private const WORDS = '/payment_url|node_server|utd-?pay/i';

    /** what a document line says when it tells that the old arrangement is gone */
    private const GONE = '/لم يعد|لا يوجد|no longer|is gone|was removed|were removed/u';

    /** @return list<string> the files the ratchet reads */
    private static function files(): array
    {
        $roots = [base_path('config'), base_path('app/Support/Secrets')];
        foreach (glob(base_path('Modules/Payment*'), GLOB_ONLYDIR) ?: [] as $module) {
            $roots[] = $module;
        }

        $files = [];
        foreach ($roots as $root) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                if (! $file->isFile() || ! preg_match('/\.(php|json|md|js|blade\.php)$/', $path)) {
                    continue;
                }
                if (preg_match('#/(Tests|Database/Migrations|Database/Replays|node_modules|vendor)/#', $path) || preg_match('#/(CHANGELOG\.md|signature(\.dev)?\.json)$#', $path)) {
                    continue;
                }
                $files[] = $path;
            }
        }

        return $files;
    }

    public function test_no_code_of_the_gateways_names_the_middle_server(): void
    {
        $hits = [];
        foreach (self::files() as $path) {
            $text = (string) file_get_contents($path);
            if (str_ends_with($path, '.md')) {
                // a document may say the old arrangement is gone: the line that says so is history; a line that names it any other way is the arrangement back
                $text = implode("\n", array_filter(preg_split('/\R/u', $text) ?: [], fn (string $line) => ! preg_match(self::GONE, $line)));
            }
            if (preg_match(self::WORDS, $text, $m)) {
                $hits[] = str_replace(str_replace('\\', '/', base_path()) . '/', '', $path) . ' (' . $m[0] . ')';
            }
        }

        $this->assertSame([], $hits, 'the old verifier (payment_url / node_server / utd-pay) is back in the gateways');
        $this->assertGreaterThan(50, count(self::files()), 'the ratchet really reads the gateway modules');
    }

    public function test_the_google_pay_settings_of_the_old_arrangement_are_not_declared_secrets_or_seeded(): void
    {
        $old = ['google_pay_payment_url', 'google_pay_node_server_name'];

        $this->assertSame([], array_values(array_intersect($old, \Modules\PaymentGateways\Support\GatewaySecrets::KEYS)));
        $this->assertSame([], array_values(array_intersect($old, \App\Support\Secrets\SecretKeys::all())));
        $this->assertContains('google_pay_service_account', \App\Support\Secrets\SecretKeys::all());
        $this->assertContains('google_pay_service_account', \Modules\PaymentGateways\Support\GatewaySecrets::KEYS);
    }

    public function test_the_migration_removes_the_two_rows_and_only_those(): void
    {
        $migration = require base_path('Modules/PaymentGateways/Database/Migrations/2026_11_21_120000_remove_the_old_google_pay_middle_server_settings.php');
        foreach ([['google_pay_payment_url', 'https://old.example.test'], ['google_pay_node_server_name', 'old-key'], ['google_pay_package_name', 'com.qa.app'], ['opay_currency', 'EGP']] as [$key, $value]) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }

        \Illuminate\Support\Facades\Log::spy();
        $migration->up();
        $migration->up(); // any number of times

        $this->assertSame(0, DB::table('settings')->whereIn('key', ['google_pay_payment_url', 'google_pay_node_server_name'])->count());
        $this->assertSame(1, DB::table('settings')->where('key', 'google_pay_package_name')->count(), 'the new setting is not touched');
        $this->assertSame(1, DB::table('settings')->where('key', 'opay_currency')->count(), 'nor any other row');
        \Illuminate\Support\Facades\Log::shouldHaveReceived('info')->withArgs(fn ($message, $context = []) => $message === 'Google Pay middle server setting removed' && ($context['key'] ?? '') === 'google_pay_payment_url' && ($context['value'] ?? '') === 'https://old.example.test')->once();
        \Illuminate\Support\Facades\Log::shouldHaveReceived('info')->withArgs(fn ($message, $context = []) => $message === 'Google Pay middle server setting removed' && ($context['key'] ?? '') === 'google_pay_node_server_name' && ! str_contains(json_encode($context), 'old-key'))->once();
    }
}
