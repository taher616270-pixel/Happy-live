<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\TestCase;

/**
 * The owner took "make rooms top" off the agency settings (11-14): the setting is the rooms feature's (VoiceRooms, /admin/rooms/make-top). The agency
 * settings screen read it and handed it to a view that never drew it. No code of this feature reads it again.
 */
final class AgencySettingsReadNoRoomsTopTest extends TestCase
{
    public function test_no_code_of_the_agencies_feature_reads_make_rooms_top(): void
    {
        $root = base_path('Modules/AgencyApp');
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = str_replace('\\', '/', (string) $file);
            if (! str_ends_with($path, '.php') || str_contains($path, '/Modules/AgencyApp/Tests/')) {
                continue;
            }
            if (str_contains((string) file_get_contents($path), 'make_rooms_top')) {
                $found[] = substr($path, strlen(str_replace('\\', '/', $root)) + 1);
            }
        }

        $this->assertSame([], $found, 'the agencies feature reads the rooms feature\'s make_rooms_top setting');
        $this->assertFileExists(base_path('Modules/AgencyApp/Http/Controllers/Admin/AgencySettingsController.php'), 'the scan looks at the agency settings screen');
    }
}
