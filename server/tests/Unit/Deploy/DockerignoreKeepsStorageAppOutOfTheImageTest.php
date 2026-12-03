<?php

declare(strict_types=1);

namespace Tests\Unit\Deploy;

use PHPUnit\Framework\TestCase;

/**
 * `COPY . /app` runs against the build context of a live server, where storage/app holds the uploads (GBs). Without the line they are baked into
 * the image and `chmod -R 777 /app/storage` copies them a second time (17.7GB images). storage/framework must stay in the context: view:cache needs it.
 */
final class DockerignoreKeepsStorageAppOutOfTheImageTest extends TestCase
{
    /** @return list<string> */
    private function rules(): array
    {
        $lines = file(dirname(__DIR__, 3) . '/.dockerignore', FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);

        return array_values(array_filter(array_map('trim', $lines), fn (string $l): bool => $l !== '' && $l[0] !== '#'));
    }

    public function test_storage_app_is_ignored(): void
    {
        self::assertContains('storage/app', $this->rules());
    }

    public function test_storage_framework_is_not_ignored(): void
    {
        foreach ($this->rules() as $rule) {
            self::assertStringStartsNotWith('storage/framework', $rule);
            self::assertNotSame('storage', rtrim($rule, '/'));
        }
    }

    public function test_both_dockerfiles_copy_the_context_so_the_line_covers_the_app_and_the_jobs_image(): void
    {
        foreach (['Dockerfile-octana', 'Dockerfile-jobs'] as $f) {
            self::assertStringContainsString('COPY . /app', (string) file_get_contents(dirname(__DIR__, 3) . '/' . $f));
        }
    }
}
