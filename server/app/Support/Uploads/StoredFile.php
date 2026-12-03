<?php

namespace App\Support\Uploads;

final class StoredFile
{
    public function __construct(
        public readonly string $path,
        public readonly string $mime,
        public readonly ?string $detectedType,
        public readonly string $scope,
    ) {
    }
}
