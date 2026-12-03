<?php

namespace Modules\Chat\Tests\Feature\Security;

use Tests\TestCase;

class UploadsAreStoredByContentTest extends TestCase
{
    public function test_no_feature_upload_is_named_by_the_caller(): void
    {
        $patterns = [
            'guessExtension()' => '/->guessExtension\(\)/',
            'getClientOriginalExtension()' => '/->getClientOriginalExtension\(\)/',
            'UploadedFile::store()' => '/\$(file|image|img|upload\w*)->store(Publicly)?\(/',
            'field ->name() closure' => '/->name\((function|fn)\s*\(\s*\$file/',
            '->uniqueName()' => '/->uniqueName\(\)/',
        ];
        $allowed = [
            'Modules/Chat/Http/Controllers/ChatMessagesController.php', 'Modules/ChatGroups/Http/Controllers/GroupController.php',
            'Modules/Chat/Http/Services/MessageService.php',
            'Modules/Moment/Http/Services/MomentService.php',
        ];

        $offenders = [];
        foreach (['Modules/Chat', 'Modules/ChatGroups'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                $path = str_replace('\\', '/', substr($f->getPathname(), strlen(base_path()) + 1));
                if (! str_ends_with($path, '.php') || in_array($path, $allowed, true) || str_contains($path, '/Tests/')) {
                    continue;
                }
                foreach (file($f->getPathname()) as $n => $line) {
                    if (preg_match('/^\s*(\/\/|\*|#)/', $line)) {
                        continue;
                    }
                    foreach ($patterns as $label => $re) {
                        if (preg_match($re, $line)) {
                            $offenders[] = "{$path}:" . ($n + 1) . " {$label}";
                        }
                    }
                }
            }
        }

        $this->assertSame([], $offenders);
    }
}
