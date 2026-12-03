<?php

namespace App\Admin\Middleware;

use Encore\Admin\Middleware\Pjax as BasePjax;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Http\Exceptions\HttpResponseException;

class PjaxOverride extends BasePjax
{
    /**
     * Where the layout's own footer starts (resources/views/vendor/admin/
     * index.blade.php closes #pjax-container, then includes the footer).
     * The container can never legitimately run past it.
     */
    private const FOOTER_MARKERS = ['<!-- Main Footer -->', '<footer class="main-footer"'];

    /**
     * Every panel page is answered with Cache-Control: no-store (a page left open before a deploy must not come back from the browser's
     * back/forward cache or a pjax cache in the old look) and with X-PJAX-Version = the current bundles' id, which the layout also carries in
     * <meta http-equiv="x-pjax-version">; when they differ pjax reloads the whole page. Assets are served by other routes and are not touched.
     */
    public function handle($request, \Closure $next)
    {
        $response = parent::handle($request, $next);
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('X-PJAX-Version', \App\Admin\Support\PanelAssets::version());

        return $response;
    }

    /**
     * The vendor turns a failed pjax response into a redirect back carrying the exception it was made from (`$response->exception`), and builds its message
     * with get_class() of it: a failed response that carries none (a denial thrown as a response, an HttpResponseException) was a TypeError, so the person
     * who was refused got a 500. Such a response is the answer as it is (403 stays 403).
     */
    protected function handleErrorResponse(Response $response)
    {
        $exception = $response->exception ?? null;
        // a refusal (401, 403) or a missing page (404) is the answer as it is: the vendor turned it into a redirect back with a generic message, and a redirect to the
        // very page that refused (the Referer) is a loop; every other failure keeps the vendor's way
        if ($exception === null || ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface && in_array($exception->getStatusCode(), [401, 403, 404], true))) {
            return $response;
        }

        return parent::handleErrorResponse($response);
    }

    /**
     * Whether this request will be cut down to #pjax-container by filterResponse() below, so the layout can skip building
     * everything outside it (head, header, sidebar, footer, page scripts). Exactly the conditions under which the vendor
     * middleware filters: a pjax request, signed in, asking for the one container this panel has.
     */
    public static function wantsFragment(Request $request): bool
    {
        return $request->pjax()
            && $request->header('X-PJAX-CONTAINER') === '#pjax-container'
            && \Encore\Admin\Facades\Admin::guard()->check();
    }

    /**
     * The vendor builds a DOMDocument from the whole page and
     * serialises the container back out. libxml's HTML parser ends a <script>
     * at the first "</" it meets, so an inline script with '<i></i>' inside a
     * JS string was cut in half and the profile page's tab script died after a
     * pjax navigation (Invalid or unexpected token; 2 of 39 scripts on
     * /admin/users/{id}). The container is cut out of the original markup here
     * instead, so the scripts arrive byte for byte as the full page has them.
     *
     * Only an #id container is supported - that is the only one laravel-admin
     * ever sends. Anything else throws, which Pjax::handle() turns into the
     * unfiltered page.
     */
    protected function filterResponse(Response $response, $container)
    {
        if (! is_string($container) || ! preg_match('/^#([A-Za-z][\w-]*)$/', $container, $id)) {
            throw new \RuntimeException('unsupported pjax container');
        }

        $html = (string) $response->getContent();

        if (! preg_match('/<head\b.*?<title[^>]*>(.*?)<\/title>/is', $html, $title)) {
            throw new \RuntimeException('no <title> in the page');
        }

        $response->setContent('<title>' . $title[1] . '</title>' . $this->innerHtmlById($html, $id[1]));

        return $this;
    }

    /**
     * The inner HTML of the first element with this id. Counts the tags of the
     * element's own name, and steps over comments and <script>/<style> bodies
     * whole (their text may contain "</div>" or "<div" inside a string).
     *
     * A page with an unclosed <div> inside the container (a browser repairs it,
     * a counter cannot) would otherwise be cut far too late - into the footer
     * and its modals, again on every pjax visit. So the walk never goes past
     * the layout's footer; if the container is still open there, it ends at
     * the layout's own closing </div> just before it.
     */
    private function innerHtmlById(string $html, string $id): string
    {
        $attributes = '(?:"[^"]*"|\'[^\']*\'|[^\'">])*';

        if (! preg_match('/<([A-Za-z][A-Za-z0-9]*)\b(?=' . $attributes . '\bid=["\']' . preg_quote($id, '/') . '["\'])' . $attributes . '>/i', $html, $open, PREG_OFFSET_CAPTURE)) {
            throw new \RuntimeException("no #{$id} in the page");
        }

        $name = strtolower($open[1][0]);
        $start = $open[0][1] + strlen($open[0][0]);
        $limit = $this->footerOffset($html, $start);
        $depth = 1;

        preg_match_all(
            '/<!--.*?-->|<script\b' . $attributes . '>.*?<\/script\s*>|<style\b' . $attributes . '>.*?<\/style\s*>|<(\/?)' . preg_quote($name, '/') . '\b' . $attributes . '>/is',
            $html,
            $tags,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
            $start
        );

        foreach ($tags as $tag) {
            if ($tag[0][1] >= $limit) {
                break;
            }

            if (! isset($tag[1])) {
                continue;   // a comment, script or style body
            }

            // "<div/>" is an opening tag in HTML; only void elements self-close.
            $depth += $tag[1][0] === '/' ? -1 : 1;

            if ($depth === 0) {
                return substr($html, $start, $tag[0][1] - $start);
            }
        }

        if ($limit === strlen($html)) {
            throw new \RuntimeException("#{$id} is never closed");
        }

        $inner = rtrim(substr($html, $start, $limit - $start));

        return preg_replace('/<\/' . preg_quote($name, '/') . '\s*>\z/i', '', $inner);
    }

    private function footerOffset(string $html, int $from): int
    {
        $offset = strlen($html);

        foreach (self::FOOTER_MARKERS as $marker) {
            $found = strpos($html, $marker, $from);

            if ($found !== false) {
                $offset = min($offset, $found);
            }
        }

        return $offset;
    }

    /**
     * Send a response through this middleware.
     * Override to avoid using exit() which breaks Swoole/Octane
     * Uses HttpResponseException instead of exit to stop execution
     *
     * @param Response $response
     * @throws HttpResponseException
     */
    public static function respond(Response $response)
    {
        $next = function () use ($response) {
            return $response;
        };

        $result = (new static())->handle(app('request'), $next);

        // Throw HttpResponseException instead of exit()
        // Laravel will catch this and send the response properly
        throw new HttpResponseException($result);
    }
}
