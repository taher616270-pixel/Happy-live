<?php

declare(strict_types=1);

namespace App\Features;

/**
 * The version of each feature as it was last installed on this server (modules_statuses_versions.json beside modules_statuses.json,
 * written under the install lock). An older signed build is just as validly signed as the newest one, so signing alone cannot stop
 * someone putting a vulnerable old release back: install and upgrade refuse a module whose version is LOWER than the recorded one
 * unless --allow-downgrade is given. A feature with no record (installed before this existed) is not refused; it is recorded next time.
 */
final class InstalledVersions
{
    public function __construct(private readonly string $file)
    {
    }

    public static function besideStatuses(string $statusesFile): self
    {
        return new self((preg_replace('/\.json$/', '', $statusesFile) ?? $statusesFile) . '_versions.json');
    }

    /** @return array<string,string> slug => version */
    public function all(): array
    {
        $doc = is_file($this->file) ? json_decode((string) file_get_contents($this->file), true) : null;

        return is_array($doc) ? array_filter($doc, fn ($v, $k) => is_string($k) && is_string($v), ARRAY_FILTER_USE_BOTH) : [];
    }

    /** why $version of $slug may not be installed over what is recorded, or null */
    public function downgradeProblem(string $slug, ?string $version): ?string
    {
        $recorded = $this->all()[$slug] ?? null;
        if ($recorded === null || $version === null || version_compare($version, $recorded, '>=')) {
            return null;
        }

        return "{$slug} {$version} is OLDER than the {$recorded} installed here: a signed old build is still signed, but putting it back brings back what the newer one fixed. Use --allow-downgrade if that is really intended.";
    }

    public function record(string $slug, ?string $version): void
    {
        if ($version === null) {
            return;
        }
        $all = $this->all();
        $all[$slug] = $version;
        ksort($all, SORT_STRING);
        $tmp = $this->file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        file_put_contents($tmp, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
        if (! @rename($tmp, $this->file)) {
            @unlink($this->file);
            rename($tmp, $this->file);
        }
    }
}
