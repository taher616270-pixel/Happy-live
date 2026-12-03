<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Swoole\ExitException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Encore\Admin\Middleware\Pjax::respond() sends its response directly with
 * ->send() and then calls a bare exit() (vendor/encore/laravel-admin/src/
 * Middleware/Pjax.php:56). Two call sites reach it on ordinary page loads,
 * not just pjax navigation: Auth/Permission.php:93 on a permission denial,
 * and Grid/Model.php:435 when the requested page is past the grid's last
 * page.
 *
 * Under Swoole that exit() becomes a Swoole\ExitException instead of ending
 * the worker. Left uncaught, it unwinds past the point where ->send() already
 * echoed the real body, and Laravel's own exception handler renders a second,
 * unrelated "500 Server Error" page on top of it — the client receives both
 * documents concatenated in one response, under status 500, with any
 * Location header the original response carried gone entirely.
 *
 * This recovers the response ->send() already produced from the output
 * buffer instead of letting a second, generic error page get grafted onto
 * it, and rebuilds it with the intent each call site had: a redirect for the
 * page-overflow case, an error page with an appropriate status for a denial.
 *
 * TWO WAYS THE EXIT ARRIVES, BOTH HANDLED (measured through the real
 * stack - the earlier tests threw the exception from a closure and never saw
 * either):
 *
 *  1. It propagates. Every middleware layer of a Laravel pipeline turns an
 *     exception thrown below it into a response (Routing\Pipeline::
 *     handleException), so by the time it would reach the catch below the
 *     ExitException has already been rendered into some unrelated response by
 *     the exception handler (a 302 to "/" on this stack) and this middleware
 *     only ever sees a normal return.
 *  2. It is swallowed. Grid::render() and Form catch \Exception around their
 *     work (Grid.php:931), and Swoole\ExitException is one, so the exit that
 *     handleInvalidPage() triggers inside a grid is rendered as an error box
 *     in a 200 page and never leaves the grid at all. The document Pjax::
 *     respond() echoed first is not in our buffer either: the grid was being
 *     rendered inside a Blade view, whose own output buffer took it, so it sits
 *     inline in the page.
 *
 * The trace is what Pjax::respond() echoed. Nothing else in a Swoole worker
 * writes a whole document with echo - responses are returned objects - so:
 * a buffer that starts with a doctype IS an escaped exit (case 1), and a
 * page that contains Symfony's redirect document ("<title>Redirecting to")
 * IS a swallowed page-overflow redirect (case 2). Either way the response the
 * document describes replaces whatever the request returned.
 *
 * Not covered: a denial raised inside Grid::render()/Form (case 2 with a
 * denial page instead of a redirect). Permission::check() runs at the top of
 * the controller action in this codebase, outside those try blocks.
 */
class RecoverPjaxExitResponse
{
    private const REDIRECT_DOCUMENT = '/content="0;url=\'([^\']*)\'"/';

    public function handle(Request $request, Closure $next): Response
    {
        if (!function_exists('swoole_version')) {
            return $next($request);
        }

        ob_start();

        try {
            $response = $next($request);
        } catch (ExitException $e) {
            return $this->recovered((string) ob_get_clean(), $request);
        } catch (\Throwable $e) {
            echo ob_get_clean();

            throw $e;
        }

        $body = (string) ob_get_clean();

        if (str_starts_with(ltrim($body), '<!DOCTYPE html')) {
            return $this->recovered($body, $request);
        }

        if ($response instanceof \Illuminate\Http\Response) {
            $page = $response->getContent();

            if (is_string($page) && str_contains($page, '<title>Redirecting to ') && preg_match(self::REDIRECT_DOCUMENT, $page)) {
                return $this->recovered($page, $request);
            }
        }

        echo $body;

        return $response;
    }

    private function recovered(string $body, Request $request): Response
    {
        if (preg_match(self::REDIRECT_DOCUMENT, $body, $matches)) {
            $target = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

            if ($this->isOwnTarget($target, $request)) {
                return redirect($target);
            }

            return response('Forbidden', 403);
        }

        return response($body, 403);
    }

    /**
     * Same origin, decided on the string the browser will receive, not on what
     * parse_url() makes of it: a browser reads a backslash as a slash, so
     * "https://evil.example\@localhost/x" goes to evil.example while parse_url
     * reports host "localhost". Either this origin followed by "/", or a plain
     * absolute path (not "//", not "/\"), and never a backslash, space or
     * control character anywhere.
     */
    private function isOwnTarget(string $target, Request $request): bool
    {
        if (preg_match('/[\\\\\x00-\x20\x7f]/', $target)) {
            return false;
        }

        if (str_starts_with($target, '/')) {
            return ! str_starts_with($target, '//');
        }

        return str_starts_with($target, $request->getSchemeAndHttpHost() . '/');
    }
}
