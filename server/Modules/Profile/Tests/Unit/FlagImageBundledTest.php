<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Unit;

use Modules\Profile\PersonalData\Admin\Fields\FlagImage;
use PHPUnit\Framework\TestCase;

/** Only a flat bundled svg of images/flags is "bundled" (never deleted from the panel): a path that climbs out of the folder is an upload path, not a bundled one. */
final class FlagImageBundledTest extends TestCase
{
    public function test_a_flat_bundled_svg_is_bundled(): void
    {
        $this->assertTrue(FlagImage::isBundled('images/flags/eg.svg'));
        $this->assertTrue(FlagImage::isBundled('images/flags/a_b-1.svg'));
    }

    public function test_a_path_that_climbs_out_of_the_flags_folder_or_goes_deeper_is_not_bundled(): void
    {
        foreach (['images/flags/x/../y.svg', 'images/flags/../../.env.svg', 'images/flags/x/y.svg', 'images/flags/eg.svg/', 'images/flags/eg.png', 'images/flags/eg.svg' . "\n", 'uploads/eg.svg', ''] as $path) {
            $this->assertFalse(FlagImage::isBundled($path), 'not bundled: ' . json_encode($path));
        }
    }
}
