<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The rooms ask the profile's follow part through its public Api folder only. Every other class of that part is internal to the profile, and naming one
 * here breaks the rooms when the profile changes it.
 */
final class RoomsNameOnlyThePublicSideOfTheSocialTest extends TestCase
{
    /** a class of the follow part outside its Api folder, in code or in a quoted name (two backslashes) */
    private const INTERNAL = '/Modules\\\\{1,2}Profile\\\\{1,2}Social\b(?!\\\\{1,2}Api\\\\)/';

    public function test_no_shipped_file_of_the_rooms_names_an_internal_class_of_the_social(): void
    {
        $read = [];
        $found = [];
        foreach (File::allFiles(module_path('VoiceRooms')) as $file) {
            $path = str_replace('\\', '/', $file->getRelativePathname());
            if ($file->getExtension() !== 'php' || str_starts_with($path, 'Tests/')) {
                continue;
            }
            $read[] = $path;
            foreach (preg_split('/\R/', $file->getContents()) as $i => $line) {
                if (preg_match(self::INTERNAL, $line) === 1) {
                    $found[] = $path . ':' . ($i + 1) . ': ' . trim($line);
                }
            }
        }

        $this->assertContains('Domain/Services/EnteranceRoomServices.php', $read, 'the code of the rooms was read');
        $this->assertSame([], $found, 'ask Modules\Profile\Social\Api instead');
    }
}
