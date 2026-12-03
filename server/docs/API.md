# HTTP API Reference

<!-- GENERATED FILE — DO NOT EDIT BY HAND.
     Regenerate with:  php tools/api-reference.php
     Every row below is read from the routes this codebase registers and from
     the handlers those routes point at. Edits here are lost on the next run. -->

**52 endpoints** under `/api`, grouped into 6 areas. Generated from the route table, so it describes the code in this repository — not a snapshot someone typed once.

- [Before your first request](#before-your-first-request) — auth, headers, response shape, errors.
- [Endpoints by area](#endpoints-by-area) — the index.

---

## <a id="before-your-first-request" name="before-your-first-request"></a>Before your first request

### Base URL

    https://<your-domain>/api

Every path in this document already includes that prefix.

### Getting a token

Authentication is [Laravel Sanctum](https://laravel.com/docs/sanctum) personal
access tokens. There is no OAuth dance and no refresh token: you log in, you get
a token string, you send it on every later call.

```http
POST /api/auth/login
Content-Type: application/json
Accept: application/json

{ "type": "email_pass", "email": "user@example.com", "password": "secret" }
```

The `type` field selects the credential set, and each one validates a
different set of fields (a login add-on registers its own `type`). See the request details for
[`POST /api/auth/login`](#post-api-auth-login).

A successful login answers with the token in `data.auth_token`:

```json
{ "success": true, "message": "...", "data": { "id": 1, "is_first": false, "auth_token": "12|xxxxxxxx" }, "paginates": null }
```

Send it on every authenticated call:

    Authorization: Bearer 12|xxxxxxxx

**One live session per account.** Logging in again mints a new token and
invalidates the previous one. The older token then answers **HTTP 505** with
`Another device login with your account` — not 401. This is enforced by the
`newest token only` gate you will see in the tables below, and it is switchable
from the admin panel (`login_from_only_one_device`).

### Request headers

| Header | When | What it does |
|---|---|---|
| `Authorization: Bearer <token>` | Every endpoint whose Auth column says *Bearer* | Identifies the user. |
| `Accept: application/json` | Always | Keeps error bodies JSON instead of HTML. |
| `Content-Type: application/json` | Requests with a body | `multipart/form-data` for uploads. |
| `X-localization: <code>` | Optional | Response language (`ar`, `en`, …). Unknown or missing codes fall back to the platform default. This also updates the language used for the account's push notifications. |
| `X-Request-Id: <uid>` | Optional | Echoed back on the response and stamped on every server log line for that request. Send your own and a support ticket becomes one grep. |
| `Idempotency-Key: <uid>` | Where the table says so | Replays of the same key return the first result instead of charging twice. |

### Response envelope

Every JSON response — success or failure — has the same four keys.

```json
{
  "success": true,
  "message": "",
  "data": {},
  "paginates": null
}
```

| Key | Meaning |
|---|---|
| `success` | Boolean. Check this, not only the HTTP status. |
| `message` | Human-readable, already translated to the request language. Safe to show a user; not stable enough to branch on. |
| `data` | The payload. Object, array, or `null`. On a validation failure it holds the per-field errors. |
| `paginates` | `null` for unpaginated responses; otherwise the page metadata below. |

Branch on `success` and the HTTP status. `message` is a translated string and
changes with the caller's language.

### Pagination

Paginated endpoints keep the list in `data` and move the page metadata into
`paginates` — the list shape never changes, so a client can read `data` the same
way whether or not it is paged.

```json
{
  "data": [ ... ],
  "paginates": {
    "meta":  { "current_page": 1, "from": 1, "to": 20, "per_page": 20, "last_page": 9, "total": 173, "path": "..." },
    "links": { "first": "...", "last": "...", "prev": null, "next": "...?page=2" }
  }
}
```

Request a page with `?page=N`. Cursor-paginated endpoints replace `meta` with
`next_cursor` / `prev_cursor`; pass it back as `?cursor=<value>`.

### Errors

Failures use the same envelope with `success: false`. The status codes below are
the ones this platform actually returns, **including four non-standard ones** —
treat any `success: false` as a failure rather than matching on a code list.

| Status | When | `data` |
|---|---|---|
| `400` | A `FormRequest` rejected the body. `message` is every error joined by commas. | Per-field errors |
| `401` | Missing, malformed or revoked token. | `[]` |
| `403` | The feature is switched off for this installation (see *Feature gates*). | `null` |
| `422` | Validation failed in the handler, or a referenced record does not exist (`Wrong passed data`). | Per-field errors |
| `429` | Rate limit exceeded. | `{ "retry_after": <seconds> }` |
| `500` | Unhandled server error. In production `message` is deliberately generic — the detail is in the server log under your `X-Request-Id`. | `null` |
| `501` | **Non-standard.** The account is banned from the platform; `message` carries the reason. | `null` |
| `505` | **Non-standard.** The token was superseded by a newer login on another device. | `null` |
| `377` | **Non-standard.** The account is banned from this specific feature. | `null` |

A validation failure puts the field errors in `data`:

```json
{ "success": false, "message": "The phone field is required.", "data": { "phone": ["The phone field is required."] }, "paginates": null }
```

### Rate limits

| Bucket | Limit | Counted per |
|---|---|---|
| Every `/api` route | 90 requests/minute | User id, or IP when anonymous |
| Login, registration, OTP send | 5 requests/minute | IP |
| Password reset, phone change | 3 requests/5 minutes | IP |

Routes with a tighter limit show it in the *Also enforced* column as
`throttle 30,1` — thirty requests per one minute. The global 90/minute still
applies on top.

### Feature gates

Optional features are modules. A module that is not installed registers no
routes, so its endpoints do not exist on that installation (the request
answers 404) and do not appear in a reference generated there. A route of an
installed feature that an administrator switched off answers **403**.

### How to read the endpoint tables

| Column | Meaning |
|---|---|
| **Method** | HTTP verb. `HEAD` is omitted; Laravel adds it to every `GET`. |
| **Path** | Full path including the `/api` prefix. `{name}` is a path parameter; `{name?}` is optional. A linked path has request details below the table. |
| **Auth** | *Bearer* — a user token is required. *Bearer + admin* — that token must belong to an admin account. *Admin session* — the admin panel cookie. *Signature* — server-to-server webhook verified by a shared secret; not callable by an app. *Signed URL* — a time-limited signed link. *—* — no authentication middleware, and the handler never reads the authenticated user. Every route in this reference fell into one of those, so nothing here is a guess. |
| **Also enforced** | Everything else the middleware stack will reject you for: ban checks, feature flags, the single-device token rule, per-route rate limits, required idempotency keys. |
| **Handler** | Controller class and method, relative to `App\Http\Controllers`. The exact file and line is in the request details when there are any. |

Request-field tables are extracted from the endpoint's `FormRequest` class, or
from the `validate()` call inside the handler. Rules that are built at runtime
(from another field's value, or a database lookup) appear as the source
expression rather than a resolved rule string — the handler is the last word.

A field table is what the endpoint *validates*, which is not always everything it
*reads*: an unvalidated optional input will not be listed.

---

## <a id="endpoints-by-area" name="endpoints-by-area"></a>Endpoints by area

| Area | Endpoints |
|---|---:|
| [Authentication & Sessions](#area-authentication-sessions) | 15 |
| [Users & Profiles](#area-users-profiles) | 8 |
| [Search & Discovery](#area-search-discovery) | 4 |
| [Moderation & Support](#area-moderation-support) | 2 |
| [Platform, Config & Ops](#area-platform-config-ops) | 12 |
| [Other](#area-other) | 11 |


## <a id="area-authentication-sessions" name="area-authentication-sessions"></a>Authentication & Sessions

15 endpoints.

| Method | Path | Auth | Also enforced | Handler |
|---|---|---|---|---|
| POST | `/api/account/bind` | Bearer | newest token only, ban check, throttle `account-bind` | `Api\V1\UserController@joinAccount` |
| POST | [`/api/account/delete`](#post-api-account-delete) | Bearer | newest token only, ban check | `Api\V1\UserController@delete` |
| GET | `/api/account/delete-reasons` | Bearer | newest token only, ban check | `Api\V1\UserController@deleteReasons` |
| POST | [`/api/auth/email/forgot`](#post-api-auth-email-forgot) | — | throttle `5,1 (auth)` | `Api\V1\EmailAuthController@forgot` |
| POST | [`/api/auth/email/register`](#post-api-auth-email-register) | — | throttle `5,1 (auth)` | `Api\V1\EmailAuthController@register` |
| POST | [`/api/auth/email/reset`](#post-api-auth-email-reset) | — | throttle `10,1 (auth)` | `Api\V1\EmailAuthController@reset` |
| POST | [`/api/auth/email/verify`](#post-api-auth-email-verify) | — | throttle `10,1 (auth)` | `Api\V1\EmailAuthController@verify` |
| POST | [`/api/auth/login`](#post-api-auth-login) | — | throttle `5,1 (auth)` | `Api\V1\AuthController@login` |
| POST | `/api/auth/logout` | Bearer | newest token only, ban check | `Api\V1\UserController@logout` |
| POST | `/api/auth/offline` | Bearer | newest token only, ban check | `Api\V1\UserController@offline` |
| POST | `/api/auth/ping` | Bearer | newest token only, ban check | `Api\V1\UserController@ping` |
| POST | [`/api/auth/recall-account`](#post-api-auth-recall-account) | — | throttle `3,1 (auth)` | `Api\V1\AuthController@recallAccount` |
| POST | [`/api/auth/register`](#post-api-auth-register) | — | throttle `5,1 (auth)` | `Api\V1\AuthController@register` |
| POST | [`/api/auth/restore-account`](#post-api-auth-restore-account) | — | throttle `5,1 (auth)` | `Api\V1\AuthController@restoreAccount` |
| GET | `/api/firebase-config` | — | — | `Api\V1\ConfigController@firebaseConfig` |

### Authentication & Sessions — request details

#### <a id="post-api-account-delete" name="post-api-account-delete"></a>`POST /api/account/delete`

`app/Http/Controllers/Api/V1/UserController.php:226`

Request fields — validated in the handler:

| Field | Rules |
|---|---|
| `note` | `nullable\|string\|max:500` |

#### <a id="post-api-auth-email-forgot" name="post-api-auth-email-forgot"></a>`POST /api/auth/email/forgot`

`app/Http/Controllers/Api/V1/EmailAuthController.php:198`

Request fields — validated in the handler:

| Field | Rules |
|---|---|
| `email` | `self::emailRules()` |

#### <a id="post-api-auth-email-register" name="post-api-auth-email-register"></a>`POST /api/auth/email/register`

`app/Http/Controllers/Api/V1/EmailAuthController.php:91`

Request fields — validated in the handler:

| Field | Rules |
|---|---|
| `email` | `self::emailRules()` |
| `password` | `required\|string\|min:8\|max:255` |
| `name` | `sometimes\|nullable\|string\|max:100` |

#### <a id="post-api-auth-email-reset" name="post-api-auth-email-reset"></a>`POST /api/auth/email/reset`

`app/Http/Controllers/Api/V1/EmailAuthController.php:223`

Request fields — validated in the handler:

| Field | Rules |
|---|---|
| `email` | `self::emailRules()` |
| `code` | `required\|digits:6` |
| `password` | `required\|string\|min:8\|max:255` |

#### <a id="post-api-auth-email-verify" name="post-api-auth-email-verify"></a>`POST /api/auth/email/verify`

`app/Http/Controllers/Api/V1/EmailAuthController.php:148`

Request fields — validated in the handler:

| Field | Rules |
|---|---|
| `email` | `self::emailRules()` |
| `code` | `required\|digits:6` |
| `password` | `required\|string\|min:8\|max:255` |

#### <a id="post-api-auth-login" name="post-api-auth-login"></a>`POST /api/auth/login`

`app/Http/Controllers/Api/V1/AuthController.php:43`

Request fields — validated by `LoginRequest`:

| Field | Rules |
|---|---|
| `type` | `sometimes\|nullable\|string\|max:64` |
| `notification_id` | `sometimes\|nullable\|string\|max:255` |
| `device_token` | `sometimes\|nullable\|string\|max:255` |

> The rule set is chosen at runtime, so this table is the **union of
> every branch** — not every field applies to every call, and two fields
> both marked `required` may belong to different branches.

#### <a id="post-api-auth-recall-account" name="post-api-auth-recall-account"></a>`POST /api/auth/recall-account`

`app/Http/Controllers/Api/V1/AuthController.php:106`

Request fields — validated in the handler:

| Field | Rules |
|---|---|
| `type` | `sometimes\|nullable\|string\|max:64` |
| `notification_id` | `sometimes\|nullable\|string\|max:255` |
| `device_token` | `sometimes\|nullable\|string\|max:255` |

#### <a id="post-api-auth-register" name="post-api-auth-register"></a>`POST /api/auth/register`

`app/Http/Controllers/Api/V1/AuthController.php:26`

Request fields — validated by `RegisterRequest`:

| Field | Rules |
|---|---|
| `lat` | `sometimes\|numeric\|between:-90,90` |
| `long` | `sometimes\|numeric\|between:-180,180` |
| `iso` | `sometimes\|string\|size:2` |
| `notification_id` | `sometimes\|nullable\|string\|max:255` |
| `device_token` | `sometimes\|nullable\|string\|max:255` |

> The rule set is chosen at runtime, so this table is the **union of
> every branch** — not every field applies to every call, and two fields
> both marked `required` may belong to different branches.

#### <a id="post-api-auth-restore-account" name="post-api-auth-restore-account"></a>`POST /api/auth/restore-account`

`app/Http/Controllers/Api/V1/AuthController.php:78`

Request fields — validated in the handler:

| Field | Rules |
|---|---|
| `email` | `required\|email\|max:255` |
| `password` | `required\|string\|max:255` |
| `notification_id` | `sometimes\|nullable\|string\|max:255` |
| `device_token` | `sometimes\|nullable\|string\|max:255` |


## <a id="area-users-profiles" name="area-users-profiles"></a>Users & Profiles

8 endpoints.

| Method | Path | Auth | Also enforced | Handler |
|---|---|---|---|---|
| GET | `/api/my-data` | Bearer | newest token only, ban check | `Api\V1\UserController@my_data` |
| POST | [`/api/profile/notification-id`](#post-api-profile-notification-id) | Bearer | newest token only, ban check | `Api\V1\ProfileNameController@notificationId` |
| POST | [`/api/profile/update`](#post-api-profile-update) | Bearer | newest token only, ban check | `Api\V1\ProfileNameController@update` |
| GET | `/api/user-app-setting` | Bearer | newest token only, ban check | `Api\V1\UserController@appSetting` |
| GET | `/api/users/details` | Bearer | newest token only, ban check | `Api\V1\UserController@showUsersDetails` |
| GET | `/api/users/online` | Bearer | newest token only, ban check | `Api\V1\UserController@online` |
| GET | [`/api/users/v2/{id}`](#get-api-users-v2-id) | Bearer | newest token only, ban check | `Api\V1\UserController@vTwoshow` |
| GET | [`/api/users/{id}`](#get-api-users-id) | Bearer | newest token only, ban check | `Api\V1\UserController@show` |

### Users & Profiles — request details

#### <a id="post-api-profile-notification-id" name="post-api-profile-notification-id"></a>`POST /api/profile/notification-id`

`app/Http/Controllers/Api/V1/ProfileNameController.php:91`

Request fields — validated in the handler:

| Field | Rules |
|---|---|
| `notification_id` | `required\|string\|max:255` |

#### <a id="post-api-profile-update" name="post-api-profile-update"></a>`POST /api/profile/update`

`app/Http/Controllers/Api/V1/ProfileNameController.php:21`

Request fields — validated by `ProfileNameRequest`:

| Field | Rules |
|---|---|
| `gender` | `nullable\|integer\|in:0,1` |
| `name` | `sometimes\|nullable\|string\|max:50` |
| `notification_id` | `sometimes\|nullable\|string\|max:255` |

#### <a id="get-api-users-v2-id" name="get-api-users-v2-id"></a>`GET /api/users/v2/{id}`

`app/Http/Controllers/Api/V1/UserController.php:156`

| Path parameter | Required | Pattern |
|---|---|---|
| `id` | yes | `[0-9]+` |

#### <a id="get-api-users-id" name="get-api-users-id"></a>`GET /api/users/{id}`

`app/Http/Controllers/Api/V1/UserController.php:125`

| Path parameter | Required | Pattern |
|---|---|---|
| `id` | yes | `[0-9]+` |


## <a id="area-search-discovery" name="area-search-discovery"></a>Search & Discovery

4 endpoints.

| Method | Path | Auth | Also enforced | Handler |
|---|---|---|---|---|
| GET | `/api/search` | Bearer | newest token only, ban check | `Api\V1\CommunityController@mergeSearchV2` |
| GET | `/api/search/language` | Admin **or** Bearer | — | `Api\LanguageController@searchLanguage` |
| GET | `/api/search/users` | Admin **or** Bearer | — | `Api\V1\UserController@search` |
| GET | `/api/search/users2` | Admin **or** Bearer | — | `Api\V1\UserController@search2` |


## <a id="area-moderation-support" name="area-moderation-support"></a>Moderation & Support

2 endpoints.

| Method | Path | Auth | Also enforced | Handler |
|---|---|---|---|---|
| GET | `/api/notifications/settings` | Bearer | newest token only, ban check | `Api\V1\UserNotificationPrefsController@show` |
| PUT | [`/api/notifications/settings`](#put-api-notifications-settings) | Bearer | newest token only, ban check, throttle `30,1` | `Api\V1\UserNotificationPrefsController@update` |

### Moderation & Support — request details

#### <a id="put-api-notifications-settings" name="put-api-notifications-settings"></a>`PUT /api/notifications/settings`

`app/Http/Controllers/Api/V1/UserNotificationPrefsController.php:32` · route name `notifications.settings.update`

Request fields — validated in the handler:

| Field | Rules |
|---|---|
| `type` | `required\|string\|max:64` |
| `channel` | `required\|string\|max:16` |
| `enabled` | `required\|boolean` |


## <a id="area-platform-config-ops" name="area-platform-config-ops"></a>Platform, Config & Ops

12 endpoints.

| Method | Path | Auth | Also enforced | Handler |
|---|---|---|---|---|
| GET | `/api/colors` | — | — | `Api\V1\ColorController@index` |
| GET | `/api/colors/v2` | — | — | `Api\V1\ColorController@index` |
| POST | `/api/config/app-check` | — | — | `VersionController@versionAndCache` |
| GET | `/api/config/features` | — | — | `VersionController@features` |
| POST | [`/api/config/keys-values`](#post-api-config-keys-values) | Bearer | newest token only, ban check | `Api\V1\ConfigController@getConfigValues` |
| GET | `/api/config/settings` | Bearer | newest token only, ban check | `VersionController@settings` |
| GET | `/api/health` | — | — | *closure* |
| GET | [`/api/i18n/bundle/{code}`](#get-api-i18n-bundle-code) | — | throttle `60,1` | `Api\I18nController@bundle` |
| GET | [`/api/i18n/delta/{code}`](#get-api-i18n-delta-code) | — | throttle `60,1` | `Api\I18nController@delta` |
| GET | `/api/i18n/languages` | — | throttle `60,1` | `Api\I18nController@languages` |
| GET | [`/api/legal/{doc}`](#get-api-legal-doc) | — | throttle `60,1` | `Api\LegalController@show` |
| POST | `/api/queue/restart` | Admin **or** Bearer | admin IP allowlist, throttle `3,1` | *closure* |

### Platform, Config & Ops — request details

#### <a id="post-api-config-keys-values" name="post-api-config-keys-values"></a>`POST /api/config/keys-values`

`app/Http/Controllers/Api/V1/ConfigController.php:104`

Request fields — validated by `ConfigValuesRequest`:

| Field | Rules |
|---|---|
| `keys` | `sometimes\|array\|max:11` |
| `keys.*` | `string` |
| `enable-special` | `sometimes\|bool` |

#### <a id="get-api-i18n-bundle-code" name="get-api-i18n-bundle-code"></a>`GET /api/i18n/bundle/{code}`

`app/Http/Controllers/Api/I18nController.php:52`

| Path parameter | Required | Pattern |
|---|---|---|
| `code` | yes | `[A-Za-z0-9-]{2,8}` |

#### <a id="get-api-i18n-delta-code" name="get-api-i18n-delta-code"></a>`GET /api/i18n/delta/{code}`

`app/Http/Controllers/Api/I18nController.php:80`

| Path parameter | Required | Pattern |
|---|---|---|
| `code` | yes | `[A-Za-z0-9-]{2,8}` |

#### <a id="get-api-legal-doc" name="get-api-legal-doc"></a>`GET /api/legal/{doc}`

`app/Http/Controllers/Api/LegalController.php:22`

| Path parameter | Required | Pattern |
|---|---|---|
| `doc` | yes | `privacy\|terms` |


## <a id="area-other" name="area-other"></a>Other

11 endpoints.

| Method | Path | Auth | Also enforced | Handler |
|---|---|---|---|---|
| POST | `/api/broadcasting/auth` | Bearer | newest token only, ban check, throttle `realtime-auth` | `Api\V1\RealtimeAuthController@channelAuth` |
| POST | `/api/broadcasting/user-auth` | Bearer | newest token only, ban check, throttle `realtime-auth` | `Api\V1\RealtimeAuthController@userAuth` |
| GET | [`/api/community/notifications`](#get-api-community-notifications) | Bearer | newest token only, ban check | `Api\V1\CommunityController@notifications` |
| POST | [`/api/community/notifications/read_all`](#post-api-community-notifications-read-all) | Bearer | newest token only, ban check, throttle `60,1` | `Api\V1\NotificationInboxController@readAll` |
| POST | [`/api/community/notifications/{id}/open`](#post-api-community-notifications-id-open) | Bearer | newest token only, ban check, throttle `120,1` | `Api\V1\NotificationInboxController@open` |
| POST | [`/api/community/notifications/{id}/read`](#post-api-community-notifications-id-read) | Bearer | newest token only, ban check, throttle `120,1` | `Api\V1\NotificationInboxController@read` |
| POST | [`/api/generate-upload-link`](#post-api-generate-upload-link) | Bearer | newest token only, ban check | `Api\V1\UploadLinkController@uploadLink` |
| GET | `/api/images` | Bearer | newest token only, ban check | `Api\V1\HomeController@getImages` |
| DELETE | [`/api/media/local/{name}`](#delete-api-media-local-name) | Bearer | newest token only, throttle `120,1` | `Api\V1\LocalUploadController@delete` |
| PUT | [`/api/media/local/{name}`](#put-api-media-local-name) | Bearer | newest token only, throttle `120,1` | `Api\V1\LocalUploadController@put` |
| POST | `/api/realtime/webhook` | — | — | `Api\V1\RealtimeWebhookController@handle` |

### Other — request details

#### <a id="get-api-community-notifications" name="get-api-community-notifications"></a>`GET /api/community/notifications`

`app/Http/Controllers/Api/V1/CommunityController.php:46`

Request fields — validated in the handler:

| Field | Rules |
|---|---|
| `type` | `required\|integer\|in:0,1` |

#### <a id="post-api-community-notifications-read-all" name="post-api-community-notifications-read-all"></a>`POST /api/community/notifications/read_all`

`app/Http/Controllers/Api/V1/NotificationInboxController.php:30`

Request fields — validated in the handler:

| Field | Rules |
|---|---|
| `type` | `nullable\|integer\|in:0,1` |

#### <a id="post-api-community-notifications-id-open" name="post-api-community-notifications-id-open"></a>`POST /api/community/notifications/{id}/open`

`app/Http/Controllers/Api/V1/NotificationInboxController.php:25`

| Path parameter | Required | Pattern |
|---|---|---|
| `id` | yes | `[0-9]+` |

#### <a id="post-api-community-notifications-id-read" name="post-api-community-notifications-id-read"></a>`POST /api/community/notifications/{id}/read`

`app/Http/Controllers/Api/V1/NotificationInboxController.php:20`

| Path parameter | Required | Pattern |
|---|---|---|
| `id` | yes | `[0-9]+` |

#### <a id="post-api-generate-upload-link" name="post-api-generate-upload-link"></a>`POST /api/generate-upload-link`

`app/Http/Controllers/Api/V1/UploadLinkController.php:18`

Request fields — validated in the handler:

| Field | Rules |
|---|---|
| `name` | `required\|string\|max:255` |
| `type` | `required\|string\|max:100` |
| `size` | `nullable\|integer\|min:0` |
| `folder` | `nullable\|string\|max:100\|regex:/^[A-Za-z0-9_-]+(\/[A-Za-z0-9_-]+)*\/?$/` |

#### <a id="delete-api-media-local-name" name="delete-api-media-local-name"></a>`DELETE /api/media/local/{name}`

`app/Http/Controllers/Api/V1/LocalUploadController.php:257` · route name `media.local.delete`

| Path parameter | Required | Pattern |
|---|---|---|
| `name` | yes | `.*` |

#### <a id="put-api-media-local-name" name="put-api-media-local-name"></a>`PUT /api/media/local/{name}`

`app/Http/Controllers/Api/V1/LocalUploadController.php:207` · route name `media.local.upload`

| Path parameter | Required | Pattern |
|---|---|---|
| `name` | yes | `.*` |

