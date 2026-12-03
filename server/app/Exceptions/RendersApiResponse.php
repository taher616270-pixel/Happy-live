<?php

namespace App\Exceptions;

/** An exception that knows the body an api/* request is answered with (a feature's refusal with its own shape). */
interface RendersApiResponse
{
    public function toApiResponse(): \Symfony\Component\HttpFoundation\Response;
}
