<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Filesystem\FilesystemAdapter;

/**
 * The Laravel disk over DurableUploads. The stock FilesystemAdapter::url()
 * only knows local and cloud adapters and throws "This driver does not
 * support retrieving URLs" for a custom one — which 500'd the rooms list,
 * whose cards ask the disk for each room cover's url. The durable files are
 * served at /storage/{durable key}, so the url is the disk's configured
 * base plus the prefixed key.
 */
final class DurableFilesystemAdapter extends FilesystemAdapter
{
    private array $diskConfig;

    public function __construct($driver, $adapter, array $config = [])
    {
        $this->diskConfig = $config;
        parent::__construct($driver, $adapter, $config);
    }

    public function url($path)
    {
        $base = rtrim((string) ($this->diskConfig['url'] ?? ''), '/');
        if ($base === '') {
            $base = rtrim((string) config('app.url'), '/') . '/storage';
        }
        $prefix = trim((string) ($this->diskConfig['prefix'] ?? ''), '/');
        $path = ltrim((string) $path, '/');
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }
        $key = $prefix === '' || str_starts_with($path, $prefix . '/') ? $path : $prefix . '/' . $path;

        return $base . '/' . $key;
    }
}
