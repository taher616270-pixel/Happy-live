<?php

namespace Modules\Profile\Tests\Feature\PersonalData;

use Modules\Profile\PersonalData\Support\FlagLibrary;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The flags are part of the countries catalogue (the regions-and-countries feature): countries.flag is `images/flags/<iso2>.svg` and getImagePath() turns it into a URL of the disk the media is
 * served from. The svg files only shipped in public/images/flags, so on a local-disk server /storage/images/flags/eg.svg answered 404.
 */
class FlagLibraryTest extends TestCase
{
    private function bundled(): array
    {
        return array_map('basename', glob(module_path('Profile', 'Resources/public/images/flags/*.svg')));
    }

    public function test_every_bundled_flag_lands_on_the_web_disk_and_a_second_run_writes_nothing(): void
    {
        config(['filesystems.default' => 'local']);
        Storage::fake('public');

        $files = $this->bundled();
        $this->assertGreaterThan(200, count($files));

        $first = FlagLibrary::syncToStorage();
        $this->assertSame([count($files), 0, 0], [$first['copied'], $first['present'], $first['failed']]);
        foreach (['eg', 'sa', 'ae', 'tr', 'in', 'id', 'pk', 'us'] as $iso) {
            Storage::disk('public')->assertExists("images/flags/{$iso}.svg");
        }
        $this->assertStringContainsString('<svg', Storage::disk('public')->get('images/flags/eg.svg'));

        // a flag somebody replaced on the disk is left alone, and nothing is written twice
        Storage::disk('public')->put('images/flags/eg.svg', '<svg id="custom"/>');
        $second = FlagLibrary::syncToStorage();
        $this->assertSame([0, count($files), 0], [$second['copied'], $second['present'], $second['failed']]);
        $this->assertSame('<svg id="custom"/>', Storage::disk('public')->get('images/flags/eg.svg'));
    }

    public function test_a_missing_flag_is_filled_in_and_the_rest_is_not_touched(): void
    {
        config(['filesystems.default' => 'local']);
        Storage::fake('public');
        FlagLibrary::syncToStorage();
        Storage::disk('public')->delete('images/flags/eg.svg');

        $report = FlagLibrary::syncToStorage();

        $this->assertSame(1, $report['copied']);
        Storage::disk('public')->assertExists('images/flags/eg.svg');
    }

    public function test_a_default_disk_that_has_a_url_is_the_one_that_gets_the_flags(): void
    {
        config(['filesystems.default' => 'bucket', 'filesystems.disks.bucket' => ['driver' => 'local', 'root' => storage_path('framework/testing/disks/bucket'), 'url' => 'https://cdn.example.test']]);
        Storage::fake('bucket');

        $report = FlagLibrary::syncToStorage();

        $this->assertSame(count($this->bundled()), $report['copied']);
        Storage::disk('bucket')->assertExists('images/flags/eg.svg');
    }

    public function test_a_flag_url_is_the_applications_own_so_a_flag_missing_from_the_media_disk_is_not_a_404(): void
    {
        config(['filesystems.default' => 'local']);
        Storage::fake('public');

        $url = getImagePath('images/flags/eg.svg');

        $this->assertSame(asset('images/flags/eg.svg'), $url, 'served from public/images/flags, not from /storage');
        $this->assertFileExists(module_path('Profile', 'Resources/public/images/flags/eg.svg'));
        $this->assertStringNotContainsString('/storage/', (string) $url);
    }

    public function test_only_the_bundled_flag_names_take_that_road_and_every_other_path_keeps_the_media_disk(): void
    {
        config(['filesystems.default' => 'local']);
        $media = getDriverUrl();

        $this->assertSame($media . '/images/other.png', getImagePath('images/other.png'));
        $this->assertSame($media . '/images/flags/../secret.svg', getImagePath('images/flags/../secret.svg'), 'a path that climbs out of the flag folder is not a flag');
        $this->assertSame($media . '/images/flags/eg.png', getImagePath('images/flags/eg.png'));
        $this->assertSame($media . "/images/flags/eg.svg
", getImagePath("images/flags/eg.svg
"), 'a trailing newline is not a flag name');
        $this->assertNull(getImagePath(null));
        $this->assertNull(getImagePath('  '));
    }
}
