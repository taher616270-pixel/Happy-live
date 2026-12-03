<?php

namespace Modules\Chat\Support\LinkPreview;

final class Target
{
    public function __construct(
        public readonly string $url,
        public readonly string $scheme,
        public readonly string $host,
        public readonly int $port,
        public readonly string $ip,
        public readonly bool $literal,
    ) {
    }
}
