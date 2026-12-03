<?php

namespace App\Support\Uploads;

/** A declared upload target: where it lands (prefix), how big, and which content types. A scope can never allow active content. */
final class UploadScope
{
    /** @param list<string> $allowedMimes */
    public function __construct(
        public readonly string $slug,
        public readonly int $maxBytes,
        public readonly array $allowedMimes,
        public readonly string $prefix,
    ) {
        if (preg_match('/^[a-z][a-z0-9_]{1,62}$/', $slug) !== 1) {
            throw new \InvalidArgumentException("Upload scope slug '{$slug}' is not valid.");
        }
        if ($maxBytes < 1) {
            throw new \InvalidArgumentException("Upload scope '{$slug}' needs a positive max_bytes.");
        }
        if (preg_match('/^[a-z0-9][a-z0-9_-]{0,62}$/', $prefix) !== 1) {
            throw new \InvalidArgumentException("Upload scope '{$slug}' prefix must be one safe path segment.");
        }
        if ($allowedMimes === [] || ! array_is_list($allowedMimes)) {
            throw new \InvalidArgumentException("Upload scope '{$slug}' needs a list of allowed mimes.");
        }
        foreach ($allowedMimes as $mime) {
            if (! is_string($mime) || ! UploadMimes::isKnown($mime)) {
                throw new \InvalidArgumentException("Upload scope '{$slug}' may not allow '" . (is_string($mime) ? $mime : gettype($mime)) . "'.");
            }
        }
    }

    public function allows(string $mime): bool
    {
        return in_array($mime, $this->allowedMimes, true);
    }
}
