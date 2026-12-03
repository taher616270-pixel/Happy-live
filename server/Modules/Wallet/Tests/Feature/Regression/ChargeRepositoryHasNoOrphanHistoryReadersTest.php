<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature\Regression;

use Modules\Wallet\Repositories\ChargeRepository;
use PHPUnit\Framework\TestCase;

/**
 * The two readers of the charge history of one charger (to users, to agencies) lost their callers when the routes that asked for them
 * left; they stay out of the repository so nobody mistakes them for a live read path of the wallet.
 */
final class ChargeRepositoryHasNoOrphanHistoryReadersTest extends TestCase
{
    public function test_the_two_orphan_history_readers_are_gone(): void
    {
        foreach (['getChargeToUserHistory', 'getChargeToAgencyHistory'] as $method) {
            $this->assertFalse(method_exists(ChargeRepository::class, $method), "{$method} is back on the charge repository");
        }
    }

    public function test_the_live_history_reader_stays(): void
    {
        $this->assertTrue(method_exists(ChargeRepository::class, 'getChargeHistory'));
    }

    public function test_nothing_in_the_modules_calls_them(): void
    {
        $root = dirname(__DIR__, 5);
        $hits = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/Modules', \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), 'Tests')) {
                continue;
            }
            if (preg_match('/getChargeTo(User|Agency)History/', (string) file_get_contents($file->getPathname()))) {
                $hits[] = $file->getPathname();
            }
        }
        $this->assertSame([], $hits);
    }
}
