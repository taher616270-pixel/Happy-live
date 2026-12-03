<?php

namespace Modules\Chat\Support\LinkPreview;

interface Transport
{
    public function get(Target $target, string $accept, array $types, int $maxBytes, float $seconds): ?array;
}
