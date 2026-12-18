<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\Regions\ExcludedRegions;
use PHPUnit\Framework\TestCase;

/**
 * The one place of the server that names the excluded regions (only Palestine is a country there): the same lists as the app's
 * excluded_regions.dart, and the same test. Palestine is never excluded.
 */
final class ExcludedRegionsTest extends TestCase
{
    public function test_it_excludes_by_code_dial_code_and_name_like_the_app(): void
    {
        foreach (ExcludedRegions::isos() as $iso) {
            $this->assertTrue(ExcludedRegions::isExcluded(iso: $iso));
            $this->assertTrue(ExcludedRegions::isExcluded(iso: strtolower($iso) . ' '), 'case and spaces do not matter');
        }
        foreach (ExcludedRegions::iso3s() as $iso3) {
            $this->assertTrue(ExcludedRegions::isExcluded(iso: $iso3));
        }
        foreach (ExcludedRegions::phoneCodes() as $code) {
            $this->assertTrue(ExcludedRegions::isExcluded(phoneCode: $code));
        }
        foreach (ExcludedRegions::names() as $name) {
            $this->assertTrue(ExcludedRegions::isExcluded(name: 'the ' . mb_strtoupper($name) . ' region'));
        }
    }

    public function test_palestine_and_an_empty_value_are_never_excluded(): void
    {
        foreach ([['PS', 'Palestine', '+970'], ['PSE', 'فلسطين', '970'], [null, null, null], ['', '', '']] as [$iso, $name, $phone]) {
            $this->assertFalse(ExcludedRegions::isExcluded($iso, $name, $phone));
        }
        $this->assertNotContains('PS', ExcludedRegions::isos());
    }

    public function test_the_lists_are_the_apps(): void
    {
        // the codes are written nowhere but in ExcludedRegions (tests/Unit/Guards fails on a literal): their shape is checked here
        foreach (ExcludedRegions::isos() as $iso) {
            $this->assertMatchesRegularExpression('/^[A-Z]{2}$/D', $iso);
        }
        foreach (ExcludedRegions::iso3s() as $iso3) {
            $this->assertMatchesRegularExpression('/^[A-Z]{3}$/D', $iso3);
        }
        $this->assertCount(1, ExcludedRegions::isos());
        $this->assertCount(1, ExcludedRegions::iso3s());
        $this->assertSame(['972', '+972'], ExcludedRegions::phoneCodes());
        $this->assertCount(3, ExcludedRegions::names());
    }
}
