<?php

namespace Modules\Chat\Exceptions;

use RuntimeException;

class GroupException extends RuntimeException
{
    public function __construct(string $message, private int $status = 403)
    {
        parent::__construct(__($message));
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public static function forbidden(string $message = 'permission denied'): self
    {
        return new self($message, 403);
    }

    public static function notFound(string $message = 'not found'): self
    {
        return new self($message, 404);
    }

    public static function invalid(string $message): self
    {
        return new self($message, 422);
    }

    public static function conflict(string $message): self
    {
        return new self($message, 409);
    }
}
