<?php

namespace Modules\Chat\Tests\Unit;

use Illuminate\Support\Facades\Storage;
use Modules\Chat\Entities\ChatRoom;
use Tests\TestCase;

class ChatMediaPathTest extends TestCase
{
    private const ENVIRONMENTS = ['production', 'local', 'testing', 'staging', 'development'];

    public function test_a_room_media_directory_is_the_same_in_every_environment(): void
    {
        $paths = [];

        foreach (self::ENVIRONMENTS as $environment) {
            $paths[$environment] = $this->underEnvironment($environment, fn () => ChatRoom::mediaDir(7));
        }

        $this->assertSame(
            array_fill_keys(self::ENVIRONMENTS, 'Chat/chat_7'),
            $paths,
            'Where a room\'s media lives is not a property of the environment of the process asking.'
        );
    }

    public function test_wiping_one_room_reaches_neither_a_sibling_room_nor_the_root(): void
    {
        Storage::fake('public');

        Storage::disk('public')->put(ChatRoom::mediaDir(7) . '/mine.jpg', 'x');
        Storage::disk('public')->put(ChatRoom::mediaDir(8) . '/neighbour.jpg', 'x');
        Storage::disk('public')->put('group_avatars/production/avatar.jpg', 'x');

        Storage::disk('public')->deleteDirectory(ChatRoom::mediaDir(7));

        Storage::disk('public')->assertMissing(ChatRoom::mediaDir(7) . '/mine.jpg');
        Storage::disk('public')->assertExists(ChatRoom::mediaDir(8) . '/neighbour.jpg');
        Storage::disk('public')->assertExists('group_avatars/production/avatar.jpg');
    }

    public function test_a_room_directory_is_always_strictly_below_the_media_root(): void
    {
        foreach ([0, 1, 7, PHP_INT_MAX] as $id) {
            $this->assertStringStartsWith(ChatRoom::MEDIA_DIR . '/chat_', ChatRoom::mediaDir($id));
            $this->assertNotSame(ChatRoom::MEDIA_DIR, ChatRoom::mediaDir($id));
        }
    }

    public function test_the_module_deletes_directories_only_by_room_id(): void
    {
        $bad = [];

        foreach ($this->chatSources() as $file) {
            foreach ($this->codeLines($file) as $number => $line) {
                if (str_contains($line, 'deleteDirectory(') && ! preg_match('/deleteDirectory\(\s*\w*ChatRoom::mediaDir\(/', $line)) {
                    $bad[] = $this->relative($file) . ':' . $number . '  ' . trim($line);
                }
            }
        }

        $this->assertSame([], $bad, implode(PHP_EOL, array_merge(
            ['A directory delete must name a room, not a string built at the call site:'],
            array_map(fn ($line) => '  ' . $line, $bad)
        )));
    }

    private function underEnvironment(string $environment, callable $work)
    {
        $previousConfig    = config('app.env');
        $previousEnv       = getenv('APP_ENV');
        $previousServerEnv = $_SERVER['APP_ENV'] ?? null;

        config(['app.env' => $environment]);
        putenv('APP_ENV=' . $environment);
        $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $environment;

        try {
            return $work();
        } finally {
            config(['app.env' => $previousConfig]);

            if ($previousEnv === false) {
                putenv('APP_ENV');
                unset($_ENV['APP_ENV']);
            } else {
                putenv('APP_ENV=' . $previousEnv);
                $_ENV['APP_ENV'] = $previousEnv;
            }

            if ($previousServerEnv === null) {
                unset($_SERVER['APP_ENV']);
            } else {
                $_SERVER['APP_ENV'] = $previousServerEnv;
            }
        }
    }

    private function codeLines(string $file): array
    {
        $stripped = '';

        foreach (token_get_all(file_get_contents($file)) as $token) {
            if (! is_array($token)) {
                $stripped .= $token;
                continue;
            }

            $stripped .= in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)
                ? str_repeat("\n", substr_count($token[1], "\n"))
                : $token[1];
        }

        $lines = [];

        foreach (explode("\n", $stripped) as $index => $line) {
            $lines[$index + 1] = $line;
        }

        return $lines;
    }

    private function chatSources(): array
    {
        $files    = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(base_path('Modules/Chat'), \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            $path = $file->getPathname();

            if ($file->getExtension() === 'php' && ! str_contains($path, DIRECTORY_SEPARATOR . 'Tests' . DIRECTORY_SEPARATOR)) {
                $files[] = $path;
            }
        }

        sort($files);

        return $files;
    }

    private function relative(string $file): string
    {
        return str_replace([base_path() . DIRECTORY_SEPARATOR, '\\'], ['', '/'], $file);
    }
}
