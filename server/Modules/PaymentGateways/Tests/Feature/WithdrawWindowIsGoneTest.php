<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use Tests\TestCase;

/**
 * The days of the month belong to the withdrawal only (owner decision 2026-11-13): charging is open on any day, so this feature holds no class that reads the
 * withdrawal days (the old Support/WithdrawWindow), and nothing in it names one.
 */
final class WithdrawWindowIsGoneTest extends TestCase
{
    public function test_no_class_named_withdraw_window_is_left_in_the_feature(): void
    {
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('Modules/PaymentGateways'), \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (! str_ends_with($path, '.php') || str_contains($path, '/Tests/')) {
                continue;
            }
            if (basename($path) === 'WithdrawWindow.php' || preg_match('/\b(class|interface|trait|enum)\s+WithdrawWindow\b|\bWithdrawWindow::/', (string) file_get_contents($path))) {
                $found[] = $path;
            }
        }

        $this->assertSame([], $found);
        $this->assertFileDoesNotExist(base_path('Modules/PaymentGateways/Support/WithdrawWindow.php'));
    }
}
