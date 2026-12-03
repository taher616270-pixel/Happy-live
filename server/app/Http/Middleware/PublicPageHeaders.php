<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The headers of every public page (/page/{name} and the five old links): the text on them is HTML an admin wrote, so even if one tag
 * got past the sanitizer the browser runs no script on the page, loads no plug-in, takes no <base>, and the page cannot be framed.
 * Style stays inline (the layout carries its own <style>) and images may come from https (the storage disk is often another host).
 */
class PublicPageHeaders
{
    public const CSP = "default-src 'self'; script-src 'none'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'; style-src 'self' 'unsafe-inline'; img-src 'self' https:";

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('Content-Security-Policy', self::CSP);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
