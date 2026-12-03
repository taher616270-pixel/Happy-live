<?php

namespace App\Support\Uploads;

use Carbon\CarbonInterface;

final class PresignedUpload
{
    /** @param array<string,string> $headers */
    public function __construct(
        public readonly string $url,
        public readonly array $headers,
        public readonly string $objectKey,
        public readonly CarbonInterface $expiresAt,
    ) {
    }
}
