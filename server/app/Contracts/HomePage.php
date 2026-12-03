<?php

declare(strict_types=1);

namespace App\Contracts;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * What the server answers on its root URL `/`. A base without a feature that owns the root binds NullHomePage: an empty 200
 * (the deploy health check asks `/` for a 200), nothing else. A feature that is a public site binds its own page over it.
 */
interface HomePage
{
    public function response(Request $request): Response;
}
