<?php

declare(strict_types=1);

namespace Modules\Moment\Tests\Feature;

use App\Support\FeatureCalls;
use Tests\TestCase;

/**
 * An install that has the gifts and the moments together (the usual one): the gifts feature is the one that answers feed_gifts.*, the
 * moments only ask. A second registration of the name by the moments would throw at boot, for every such client.
 */
final class MomentAndGiftsInstalledTogetherTest extends TestCase
{
    use \Modules\Moment\Tests\Support\RequiresFeatures;

    public function test_the_gifts_own_the_feed_gifts_calls_and_the_moments_register_none(): void
    {
        $this->requireFeatures('Gifts');

        $owners = FeatureCalls::registered();
        $this->assertSame('gifts', $owners['feed_gifts.find'] ?? null);
        $this->assertSame('gifts', $owners['feed_gifts.send'] ?? null);
        $this->assertSame([], array_filter($owners, static fn (string $o, string $name) => str_starts_with($name, 'feed_gifts.') && $o !== 'gifts', ARRAY_FILTER_USE_BOTH));
    }

    public function test_no_moments_code_registers_a_feed_gifts_call(): void
    {
        $dirs = [module_path('Moment', 'Http'), module_path('Moment', 'Services'), module_path('Moment', 'Providers')];
        foreach ($dirs as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $this->assertDoesNotMatchRegularExpression("/FeatureCalls::register(Object)?\(\s*'feed_gifts/", (string) file_get_contents($file->getPathname()), $file->getPathname());
            }
        }
    }
}
