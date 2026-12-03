<?php

namespace App\Support\Uploads;

use Symfony\Component\HttpKernel\Exception\HttpException;

final class UploadRejected extends HttpException
{
    public function __construct(string $message)
    {
        parent::__construct(422, $message);
    }
}
