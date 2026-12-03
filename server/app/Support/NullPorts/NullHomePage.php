<?php

declare(strict_types=1);

namespace App\Support\NullPorts;

use App\Contracts\HomePage;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A base without a public site: `/` answers an empty 200 and says nothing about the product. */
final class NullHomePage implements HomePage
{
    public function response(Request $request): Response
    {
        return response('', 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
