<?php

/**
 * Markdown rendering for tools/api-reference.php. Kept apart from the
 * extraction so the two can be changed for different reasons: one knows about
 * routes and ASTs, the other only about how the page reads.
 */

declare(strict_types=1);

/** Markdown table cells: a raw `|` from a validation rule splits the row. */
function cell(string $text): string
{
    return str_replace(['|', "\n"], ['\\|', ' '], $text);
}

/** `name` as well as `id`: GitHub's sanitiser keeps `name` on every renderer. */
function anchor(string $id): string
{
    return sprintf('<a id="%1$s" name="%1$s"></a>', $id);
}

function anchorId(string $method, string $uri): string
{
    $slug = strtolower($method.'-'.$uri);
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);

    return trim($slug, '-');
}

function shortAuth(string $key): string
{
    return match ($key) {
        'bearer' => 'Bearer',
        'bearer+admin' => 'Bearer **+** admin',
        'admin+bearer' => 'Admin **or** Bearer',
        'admin' => 'Admin session',
        'signature' => 'Signature',
        'signed' => 'Signed URL',
        'local' => 'Local only',
        'unverified' => '**?** see note',
        default => '—',
    };
}

function shortHandler(?string $controller, ?string $handler): string
{
    if ($controller === null) {
        return '*closure*';
    }
    $class = str_replace(['App\\Http\\Controllers\\', 'Modules\\', 'App\\'], '', $controller);

    return '`'.$class.'@'.$handler.'`';
}

function shortGates(array $endpoint): string
{
    $parts = $endpoint['gates'];
    if ($endpoint['throttle'] !== null) {
        $parts[] = 'throttle `'.$endpoint['throttle'].'`';
    }

    return $parts === [] ? '—' : implode(', ', $parts);
}

function renderReference(array $byDomain, array $endpoints, string $prefix, array $stats): string
{
    $out = [];
    $out[] = '# HTTP API Reference';
    $out[] = '';
    $out[] = '<!-- GENERATED FILE — DO NOT EDIT BY HAND.';
    $out[] = '     Regenerate with:  php tools/api-reference.php';
    $out[] = '     Every row below is read from the routes this codebase registers and from';
    $out[] = '     the handlers those routes point at. Edits here are lost on the next run. -->';
    $out[] = '';
    $out[] = sprintf(
        '**%d endpoints** under `/%s`, grouped into %d areas. Generated from the route table, '.
        'so it describes the code in this repository — not a snapshot someone typed once.',
        count($endpoints),
        $prefix,
        count($byDomain)
    );
    $out[] = '';
    $out[] = '- [Before your first request](#before-your-first-request) — auth, headers, response shape, errors.';
    $out[] = '- [Endpoints by area](#endpoints-by-area) — the index.';
    $out[] = '';
    $out[] = '---';
    $out[] = '';

    $out = array_merge($out, preamble($prefix, $stats));

    $out[] = '---';
    $out[] = '';
    $out[] = '## '.anchor('endpoints-by-area').'Endpoints by area';
    $out[] = '';
    $out[] = '| Area | Endpoints |';
    $out[] = '|---|---:|';
    foreach ($byDomain as $domain => $list) {
        $out[] = sprintf('| [%s](#%s) | %d |', $domain, anchorId('area', $domain), count($list));
    }
    $out[] = '';

    $usedAnchors = [];

    foreach ($byDomain as $domain => $list) {
        $out[] = '';
        $out[] = sprintf('## %s%s', anchor(anchorId('area', $domain)), $domain);
        $out[] = '';
        $out[] = sprintf('%d endpoint%s.', count($list), count($list) === 1 ? '' : 's');
        $out[] = '';
        $out[] = '| Method | Path | Auth | Also enforced | Handler |';
        $out[] = '|---|---|---|---|---|';

        $details = [];

        foreach ($list as $endpoint) {
            $methods = implode('<br>', $endpoint['methods']);
            $path = '/'.$endpoint['uri'];
            $hasDetail = $endpoint['path_params'] !== [] || $endpoint['rules'] !== [];

            $anchor = null;
            if ($hasDetail) {
                $anchor = anchorId(($endpoint['methods'][0] ?? 'any'), $endpoint['uri']);
                $suffix = 1;
                $unique = $anchor;
                while (isset($usedAnchors[$unique])) {
                    $unique = $anchor.'-'.(++$suffix);
                }
                $usedAnchors[$unique] = true;
                $anchor = $unique;
                $details[] = [$endpoint, $anchor];
            }

            $pathCell = $anchor === null
                ? '`'.cell($path).'`'
                : sprintf('[`%s`](#%s)', cell($path), $anchor);

            $out[] = sprintf(
                '| %s | %s | %s | %s | %s |',
                $methods,
                $pathCell,
                shortAuth($endpoint['auth_key']),
                cell(shortGates($endpoint)),
                cell(shortHandler($endpoint['controller'], $endpoint['handler']))
            );
        }

        $out[] = '';

        if ($details !== []) {
            $out[] = sprintf('### %s — request details', $domain);
            $out[] = '';

            foreach ($details as [$endpoint, $anchor]) {
                $out[] = sprintf(
                    '#### %s`%s /%s`',
                    anchor($anchor),
                    implode(' | ', $endpoint['methods']),
                    $endpoint['uri']
                );
                $out[] = '';

                $meta = [];
                if ($endpoint['location'] !== null) {
                    $meta[] = sprintf('`%s:%d`', $endpoint['location'][0], $endpoint['location'][1]);
                }
                if ($endpoint['name'] !== null) {
                    $meta[] = 'route name `'.$endpoint['name'].'`';
                }
                if ($meta !== []) {
                    $out[] = implode(' · ', $meta);
                    $out[] = '';
                }

                if ($endpoint['path_params'] !== []) {
                    $out[] = '| Path parameter | Required | Pattern |';
                    $out[] = '|---|---|---|';
                    foreach ($endpoint['path_params'] as $name => $meta) {
                        $out[] = sprintf(
                            '| `%s` | %s | %s |',
                            $name,
                            $meta['optional'] ? 'optional' : 'yes',
                            $meta['pattern'] === null ? '—' : '`'.cell($meta['pattern']).'`'
                        );
                    }
                    $out[] = '';
                }

                if ($endpoint['rules'] !== []) {
                    $out[] = $endpoint['rules_from'] === 'inline'
                        ? 'Request fields — validated in the handler:'
                        : sprintf('Request fields — validated by `%s`:', $endpoint['rules_from']);
                    $out[] = '';
                    $out[] = '| Field | Rules |';
                    $out[] = '|---|---|';
                    foreach ($endpoint['rules'] as $field => $rule) {
                        $out[] = sprintf('| `%s` | `%s` |', cell((string) $field), cell($rule));
                    }
                    $out[] = '';
                    if ($endpoint['rules_conditional']) {
                        $out[] = '> The rule set is chosen at runtime, so this table is the **union of';
                        $out[] = '> every branch** — not every field applies to every call, and two fields';
                        $out[] = '> both marked `required` may belong to different branches.';
                        $out[] = '';
                    }
                }
            }
        }
    }

    if ($stats['undetermined'] !== []) {
        $out[] = '---';
        $out[] = '';
        $out[] = '## '.anchor('undetermined-auth').'Endpoints whose auth could not be determined';
        $out[] = '';
        $out[] = 'These carry no authentication middleware, yet their handler reads the';
        $out[] = 'authenticated user (`auth()`, `Auth::`, `$request->user()`). The middleware';
        $out[] = 'stack cannot say whether the handler *requires* that user or merely';
        $out[] = 'personalises the response when one is present, so this generator refuses to';
        $out[] = 'guess. Read the handler before you rely on either behaviour.';
        $out[] = '';
        sort($stats['undetermined']);
        foreach ($stats['undetermined'] as $line) {
            $out[] = '- `'.$line.'`';
        }
        $out[] = '';
    }

    return implode("\n", $out)."\n";
}

/** The page that saves a developer their first two hours. */
function preamble(string $prefix, array $stats): array
{
    $out = [];
    $out[] = '## '.anchor('before-your-first-request').'Before your first request';
    $out[] = '';
    $out[] = '### Base URL';
    $out[] = '';
    $out[] = sprintf('    https://<your-domain>/%s', $prefix);
    $out[] = '';
    $out[] = 'Every path in this document already includes that prefix.';
    $out[] = '';

    $out[] = '### Getting a token';
    $out[] = '';
    $out[] = 'Authentication is [Laravel Sanctum](https://laravel.com/docs/sanctum) personal';
    $out[] = 'access tokens. There is no OAuth dance and no refresh token: you log in, you get';
    $out[] = 'a token string, you send it on every later call.';
    $out[] = '';
    $out[] = '```http';
    $out[] = 'POST /api/auth/login';
    $out[] = 'Content-Type: application/json';
    $out[] = 'Accept: application/json';
    $out[] = '';
    $out[] = '{ "type": "email_pass", "email": "user@example.com", "password": "secret" }';
    $out[] = '```';
    $out[] = '';
    $out[] = 'The `type` field selects the credential set, and each one validates a';
    $out[] = 'different set of fields (a login add-on registers its own `type`). See the request details for';
    $out[] = '[`POST /api/auth/login`](#post-api-auth-login).';
    $out[] = '';
    $out[] = 'A successful login answers with the token in `data.auth_token`:';
    $out[] = '';
    $out[] = '```json';
    $out[] = '{ "success": true, "message": "...", "data": { "id": 1, "is_first": false, "auth_token": "12|xxxxxxxx" }, "paginates": null }';
    $out[] = '```';
    $out[] = '';
    $out[] = 'Send it on every authenticated call:';
    $out[] = '';
    $out[] = '    Authorization: Bearer 12|xxxxxxxx';
    $out[] = '';
    $out[] = '**One live session per account.** Logging in again mints a new token and';
    $out[] = 'invalidates the previous one. The older token then answers **HTTP 505** with';
    $out[] = '`Another device login with your account` — not 401. This is enforced by the';
    $out[] = '`newest token only` gate you will see in the tables below, and it is switchable';
    $out[] = 'from the admin panel (`login_from_only_one_device`).';
    $out[] = '';

    $out[] = '### Request headers';
    $out[] = '';
    $out[] = '| Header | When | What it does |';
    $out[] = '|---|---|---|';
    $out[] = '| `Authorization: Bearer <token>` | Every endpoint whose Auth column says *Bearer* | Identifies the user. |';
    $out[] = '| `Accept: application/json` | Always | Keeps error bodies JSON instead of HTML. |';
    $out[] = '| `Content-Type: application/json` | Requests with a body | `multipart/form-data` for uploads. |';
    $out[] = '| `X-localization: <code>` | Optional | Response language (`ar`, `en`, …). Unknown or missing codes fall back to the platform default. This also updates the language used for the account\'s push notifications. |';
    $out[] = '| `X-Request-Id: <uid>` | Optional | Echoed back on the response and stamped on every server log line for that request. Send your own and a support ticket becomes one grep. |';
    $out[] = '| `Idempotency-Key: <uid>` | Where the table says so | Replays of the same key return the first result instead of charging twice. |';
    $out[] = '';

    $out[] = '### Response envelope';
    $out[] = '';
    $out[] = 'Every JSON response — success or failure — has the same four keys.';
    $out[] = '';
    $out[] = '```json';
    $out[] = '{';
    $out[] = '  "success": true,';
    $out[] = '  "message": "",';
    $out[] = '  "data": {},';
    $out[] = '  "paginates": null';
    $out[] = '}';
    $out[] = '```';
    $out[] = '';
    $out[] = '| Key | Meaning |';
    $out[] = '|---|---|';
    $out[] = '| `success` | Boolean. Check this, not only the HTTP status. |';
    $out[] = '| `message` | Human-readable, already translated to the request language. Safe to show a user; not stable enough to branch on. |';
    $out[] = '| `data` | The payload. Object, array, or `null`. On a validation failure it holds the per-field errors. |';
    $out[] = '| `paginates` | `null` for unpaginated responses; otherwise the page metadata below. |';
    $out[] = '';
    $out[] = 'Branch on `success` and the HTTP status. `message` is a translated string and';
    $out[] = 'changes with the caller\'s language.';
    $out[] = '';

    $out[] = '### Pagination';
    $out[] = '';
    $out[] = 'Paginated endpoints keep the list in `data` and move the page metadata into';
    $out[] = '`paginates` — the list shape never changes, so a client can read `data` the same';
    $out[] = 'way whether or not it is paged.';
    $out[] = '';
    $out[] = '```json';
    $out[] = '{';
    $out[] = '  "data": [ ... ],';
    $out[] = '  "paginates": {';
    $out[] = '    "meta":  { "current_page": 1, "from": 1, "to": 20, "per_page": 20, "last_page": 9, "total": 173, "path": "..." },';
    $out[] = '    "links": { "first": "...", "last": "...", "prev": null, "next": "...?page=2" }';
    $out[] = '  }';
    $out[] = '}';
    $out[] = '```';
    $out[] = '';
    $out[] = 'Request a page with `?page=N`. Cursor-paginated endpoints replace `meta` with';
    $out[] = '`next_cursor` / `prev_cursor`; pass it back as `?cursor=<value>`.';
    $out[] = '';

    $out[] = '### Errors';
    $out[] = '';
    $out[] = 'Failures use the same envelope with `success: false`. The status codes below are';
    $out[] = 'the ones this platform actually returns, **including four non-standard ones** —';
    $out[] = 'treat any `success: false` as a failure rather than matching on a code list.';
    $out[] = '';
    $out[] = '| Status | When | `data` |';
    $out[] = '|---|---|---|';
    $out[] = '| `400` | A `FormRequest` rejected the body. `message` is every error joined by commas. | Per-field errors |';
    $out[] = '| `401` | Missing, malformed or revoked token. | `[]` |';
    $out[] = '| `403` | The feature is switched off for this installation (see *Feature gates*). | `null` |';
    $out[] = '| `422` | Validation failed in the handler, or a referenced record does not exist (`Wrong passed data`). | Per-field errors |';
    $out[] = '| `429` | Rate limit exceeded. | `{ "retry_after": <seconds> }` |';
    $out[] = '| `500` | Unhandled server error. In production `message` is deliberately generic — the detail is in the server log under your `X-Request-Id`. | `null` |';
    $out[] = '| `501` | **Non-standard.** The account is banned from the platform; `message` carries the reason. | `null` |';
    $out[] = '| `505` | **Non-standard.** The token was superseded by a newer login on another device. | `null` |';
    $out[] = '| `377` | **Non-standard.** The account is banned from this specific feature. | `null` |';
    $out[] = '';
    $out[] = 'A validation failure puts the field errors in `data`:';
    $out[] = '';
    $out[] = '```json';
    $out[] = '{ "success": false, "message": "The phone field is required.", "data": { "phone": ["The phone field is required."] }, "paginates": null }';
    $out[] = '```';
    $out[] = '';

    $out[] = '### Rate limits';
    $out[] = '';
    $out[] = '| Bucket | Limit | Counted per |';
    $out[] = '|---|---|---|';
    $out[] = '| Every `/'.$prefix.'` route | 90 requests/minute | User id, or IP when anonymous |';
    $out[] = '| Login, registration, OTP send | 5 requests/minute | IP |';
    $out[] = '| Password reset, phone change | 3 requests/5 minutes | IP |';
    $out[] = '';
    $out[] = 'Routes with a tighter limit show it in the *Also enforced* column as';
    $out[] = '`throttle 30,1` — thirty requests per one minute. The global 90/minute still';
    $out[] = 'applies on top.';
    $out[] = '';

    $out[] = '### Feature gates';
    $out[] = '';
    $out[] = 'Optional features are modules. A module that is not installed registers no';
    $out[] = 'routes, so its endpoints do not exist on that installation (the request';
    $out[] = 'answers 404) and do not appear in a reference generated there. A route of an';
    $out[] = 'installed feature that an administrator switched off answers **403**.';
    $out[] = '';

    $out[] = '### How to read the endpoint tables';
    $out[] = '';
    $out[] = '| Column | Meaning |';
    $out[] = '|---|---|';
    $out[] = '| **Method** | HTTP verb. `HEAD` is omitted; Laravel adds it to every `GET`. |';
    $out[] = '| **Path** | Full path including the `/'.$prefix.'` prefix. `{name}` is a path parameter; `{name?}` is optional. A linked path has request details below the table. |';
    $undetermined = $stats['undetermined'] !== []
        ? ' *? see note* — [could not be determined](#undetermined-auth).'
        : ' Every route in this reference fell into one of those, so nothing here is a guess.';
    $out[] = '| **Auth** | *Bearer* — a user token is required. *Bearer + admin* — that token must belong to an admin account. *Admin session* — the admin panel cookie. *Signature* — server-to-server webhook verified by a shared secret; not callable by an app. *Signed URL* — a time-limited signed link. *—* — no authentication middleware, and the handler never reads the authenticated user.'.$undetermined.' |';
    $out[] = '| **Also enforced** | Everything else the middleware stack will reject you for: ban checks, feature flags, the single-device token rule, per-route rate limits, required idempotency keys. |';
    $out[] = '| **Handler** | Controller class and method, relative to `App\\Http\\Controllers`. The exact file and line is in the request details when there are any. |';
    $out[] = '';
    $out[] = 'Request-field tables are extracted from the endpoint\'s `FormRequest` class, or';
    $out[] = 'from the `validate()` call inside the handler. Rules that are built at runtime';
    $out[] = '(from another field\'s value, or a database lookup) appear as the source';
    $out[] = 'expression rather than a resolved rule string — the handler is the last word.';
    $out[] = '';
    $out[] = 'A field table is what the endpoint *validates*, which is not always everything it';
    $out[] = '*reads*: an unvalidated optional input will not be listed.';
    $out[] = '';

    return $out;
}
