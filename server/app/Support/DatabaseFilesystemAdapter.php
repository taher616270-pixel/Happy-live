<?php

declare(strict_types=1);

namespace App\Support;

use League\Flysystem\Config;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\UnableToCopyFile;
use League\Flysystem\UnableToCreateDirectory;
use League\Flysystem\UnableToDeleteDirectory;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToMoveFile;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use League\Flysystem\UnableToSetVisibility;
use League\Flysystem\UnableToWriteFile;
use League\Flysystem\UrlGeneration\PublicUrlGenerator;
use League\Flysystem\Visibility;

/**
 * A Flysystem adapter over DurableUploads: the same paths the local disks
 * used (storage/app/public/...), kept in the database so a redeploy on the
 * ephemeral container disk cannot take panel/app uploads with it.
 */
final class DatabaseFilesystemAdapter implements FilesystemAdapter, PublicUrlGenerator
{
    public function __construct(private readonly string $prefix = '')
    {
    }

    private function key(string $path): string
    {
        $path = DurableUploads::normalize($path);
        $prefix = DurableUploads::normalize($this->prefix);

        return $prefix === '' ? $path : ($path === '' ? $prefix : $prefix . '/' . $path);
    }

    /**
     * The public address of a stored file: the disk's configured url base
     * (…/storage) plus the durable key, which is exactly the path the
     * /storage/{path} route serves. Without this, Laravel's
     * FilesystemAdapter::url() throws "This driver does not support
     * retrieving URLs" — which is what emptied the rooms list: rendering a
     * room card asks the disk for its cover url.
     */
    public function publicUrl(string $path, Config $config): string
    {
        $base = rtrim((string) ($config->get('url') ?: '/storage'), '/');

        return $base . '/' . $this->key($path);
    }

    /** Laravel's FilesystemAdapter::url() asks the adapter for getUrl() when the disk config carries no url. */
    public function getUrl(string $path): string
    {
        return url('/storage/' . $this->key($path));
    }

    private function relative(string $key): string
    {
        $prefix = DurableUploads::normalize($this->prefix);
        if ($prefix !== '' && str_starts_with($key, $prefix . '/')) {
            return substr($key, strlen($prefix) + 1);
        }

        return $key;
    }

    public function fileExists(string $path): bool
    {
        return DurableUploads::exists($this->key($path));
    }

    public function directoryExists(string $path): bool
    {
        return DurableUploads::listPrefix($this->key($path)) !== [];
    }

    public function write(string $path, string $contents, Config $config): void
    {
        try {
            DurableUploads::put($this->key($path), $contents);
        } catch (\Throwable $e) {
            throw UnableToWriteFile::atLocation($path, $e->getMessage(), $e);
        }
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        $data = stream_get_contents($contents);
        if ($data === false) {
            throw UnableToWriteFile::atLocation($path, 'stream could not be read');
        }
        $this->write($path, $data, $config);
    }

    public function read(string $path): string
    {
        $file = DurableUploads::get($this->key($path));
        if ($file === null) {
            throw UnableToReadFile::fromLocation($path);
        }

        return $file['data'];
    }

    public function readStream(string $path)
    {
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $this->read($path));
        rewind($stream);

        return $stream;
    }

    public function delete(string $path): void
    {
        try {
            DurableUploads::delete($this->key($path));
        } catch (\Throwable $e) {
            throw UnableToDeleteFile::atLocation($path, $e->getMessage(), $e);
        }
    }

    public function deleteDirectory(string $path): void
    {
        try {
            DurableUploads::deletePrefix($this->key($path));
        } catch (\Throwable $e) {
            throw UnableToDeleteDirectory::atLocation($path, $e->getMessage(), $e);
        }
    }

    public function createDirectory(string $path, Config $config): void
    {
        // Directories are implicit in the path keys; nothing to create.
        if ($path === '') {
            throw UnableToCreateDirectory::atLocation($path, 'empty path');
        }
    }

    public function setVisibility(string $path, string $visibility): void
    {
        if (! $this->fileExists($path)) {
            throw UnableToSetVisibility::atLocation($path, 'file does not exist');
        }
    }

    public function visibility(string $path): FileAttributes
    {
        $file = DurableUploads::get($this->key($path));
        if ($file === null) {
            throw UnableToRetrieveMetadata::visibility($path);
        }

        return new FileAttributes($path, $file['size'], Visibility::PUBLIC, $this->timestamp($file['updated_at']), $file['mime']);
    }

    public function mimeType(string $path): FileAttributes
    {
        $file = DurableUploads::get($this->key($path));
        if ($file === null || $file['mime'] === null) {
            throw UnableToRetrieveMetadata::mimeType($path);
        }

        return new FileAttributes($path, $file['size'], Visibility::PUBLIC, $this->timestamp($file['updated_at']), $file['mime']);
    }

    public function lastModified(string $path): FileAttributes
    {
        $file = DurableUploads::get($this->key($path));
        if ($file === null) {
            throw UnableToRetrieveMetadata::lastModified($path);
        }

        return new FileAttributes($path, $file['size'], Visibility::PUBLIC, $this->timestamp($file['updated_at']), $file['mime']);
    }

    public function fileSize(string $path): FileAttributes
    {
        $file = DurableUploads::get($this->key($path));
        if ($file === null) {
            throw UnableToRetrieveMetadata::fileSize($path);
        }

        return new FileAttributes($path, $file['size'], Visibility::PUBLIC, $this->timestamp($file['updated_at']), $file['mime']);
    }

    public function listContents(string $path, bool $deep): iterable
    {
        $prefix = $this->key($path);
        $seenDirs = [];
        foreach (DurableUploads::listPrefix($prefix) as $row) {
            $relative = $this->relative($row['path']);
            if ($path !== '' && $relative === DurableUploads::normalize($path)) {
                yield new FileAttributes($relative, $row['size'], Visibility::PUBLIC, $this->timestamp($row['updated_at']), $row['mime']);
                continue;
            }
            $rest = $path === '' ? $relative : trim(substr($relative, strlen(DurableUploads::normalize($path))), '/');
            if (! $deep && str_contains($rest, '/')) {
                $dir = ($path === '' ? '' : DurableUploads::normalize($path) . '/') . explode('/', $rest)[0];
                if (! isset($seenDirs[$dir])) {
                    $seenDirs[$dir] = true;
                    yield new DirectoryAttributes($dir, Visibility::PUBLIC);
                }
                continue;
            }
            yield new FileAttributes($relative, $row['size'], Visibility::PUBLIC, $this->timestamp($row['updated_at']), $row['mime']);
        }
    }

    public function move(string $source, string $destination, Config $config): void
    {
        try {
            $this->copy($source, $destination, $config);
            $this->delete($source);
        } catch (\Throwable $e) {
            throw UnableToMoveFile::fromLocationTo($source, $destination, $e);
        }
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        try {
            DurableUploads::put($this->key($destination), $this->read($source));
        } catch (\Throwable $e) {
            throw UnableToCopyFile::fromLocationTo($source, $destination, $e);
        }
    }

    private function timestamp(?string $value): ?int
    {
        $time = $value === null ? false : strtotime($value);

        return $time === false ? null : $time;
    }
}
