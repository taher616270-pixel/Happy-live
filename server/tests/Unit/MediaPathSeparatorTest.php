<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Media\MediaFileService;
use PHPUnit\Framework\TestCase;

final class MediaPathSeparatorTest extends TestCase
{
    public function test_the_stored_path_never_has_a_backslash(): void
    {
        $this->assertSame('images/a.png', MediaFileService::joinPath('images', 'a.png'));
        $this->assertSame('images/sub/a.png', MediaFileService::joinPath('images\\sub\\', 'a.png'));
        $this->assertSame('images/', MediaFileService::joinPath('images'));
        $this->assertStringNotContainsString('\\', MediaFileService::joinPath('a\\b', 'c.png'));
    }

    public function test_the_media_services_build_their_paths_only_through_it(): void
    {
        foreach (['MediaFileService', 'MediaUploader'] as $name) {
            $code = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Services/Media/' . $name . '.php');
            $this->assertStringNotContainsString('DIRECTORY_SEPARATOR', $code, $name);
        }
    }
}
