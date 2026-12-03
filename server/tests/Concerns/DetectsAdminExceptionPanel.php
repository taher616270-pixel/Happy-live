<?php

namespace Tests\Concerns;

/**
 * "The screen returned 200" is not the same as "the screen works".
 *
 * Encore\Admin\Form::render() (Form.php:1458-1465) and Grid::render()
 * (Grid.php:929-933) both wrap the build in catch (\Exception) and hand the
 * failure to Handler::renderException(), which returns
 * admin::partials.exception — a yellow alert that takes the place of the form
 * or the grid. The surrounding page still renders, so the response is 200 with
 * a normal layout, a normal title, and no body.
 *
 * Two consequences, both of which this project has already paid for:
 *
 *   1. Nothing monitors it. A screen can be dead at a customer for months
 *      while every uptime check and every log stays clean.
 *   2. A test that asserts a status code passes on the broken screen. The
 *      region/country professional-position forms were fatal from the repository's
 *      first commit and a status-code assertion went green on all four.
 *
 * The marker is the id on the hidden trace paragraph in
 * vendor/encore/laravel-admin/resources/views/partials/exception.blade.php.
 *
 * IMPORTANT — that blade is wrapped in
 *
 *     @if($errors->hasBag('exception') && config('app.debug') == true)
 *
 * so with APP_DEBUG=false the panel renders as the empty string: production
 * shows a blank space where the form was, with no marker to find. Callers that
 * sweep for this must force app.debug on, or they are testing a build that
 * cannot answer the question.
 */
trait DetectsAdminExceptionPanel
{
    /** The id laravel-admin puts on the collapsed stack trace. */
    protected const ADMIN_EXCEPTION_MARKER = 'laravel-admin-exception-trace';

    protected function assertNoAdminExceptionPanel($response, string $path): void
    {
        $body = (string) $response->getContent();

        $this->assertStringNotContainsString(
            self::ADMIN_EXCEPTION_MARKER,
            $body,
            $path . ' answered ' . $response->getStatusCode() . ', but laravel-admin swallowed a '
            . 'failure and rendered its exception panel where the form or grid should be: '
            . $this->adminExceptionMessage($body)
        );
    }

    /** The one-line message out of the panel, for a failure that says something. */
    protected function adminExceptionMessage(string $body): string
    {
        if (! preg_match('/&nbsp;&nbsp;(.*?)<\/a><\/p>/s', $body, $m)) {
            return '(panel present, message not extractable)';
        }

        return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($m[1]))));
    }

    protected function containsAdminExceptionPanel(string $body): bool
    {
        return str_contains($body, self::ADMIN_EXCEPTION_MARKER);
    }
}
