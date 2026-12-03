# UserPayload: how a feature adds its part to the API user resources

`App\Support\UserPayload`. The API resources (MyData, Short, Mini, V1/V2 UserResource, the user search...) answer the keys of the base
only. A feature adds its own keys, with its own names, from its own service provider; a base without the feature answers none of them.

```php
// the feature (provider boot): the keys it adds to a screen's answer
UserPayload::extend('user_v2', 'my_feature', fn (User $u, object $resource): array => ['some_key' => ..., 'other_key' => ...]);

// a value other code asks by key (the feature answers, or the caller's own default when it is not installed)
UserPayload::register('some_value', 'my_feature', fn (User $u, ?object $resource, array $ctx) => ...);

// the resource: its own keys, then what the installed features add
...UserPayload::extras($this, 'user_v2', $this->resource),
```

## Rules

1. **The base answers its own keys only.** A key named for a feature is added by that feature through `UserPayload::extend(<screen>, ...)`. The base never writes it, not even as a closed
   default: on a base-only install the key is absent.
2. **Same wire as before (the installed apps depend on it).** With the feature installed the key keeps its exact name, shape and value.
   Key order inside the object is not part of the contract (JSON objects), only name, shape and value are.
3. **One owner per key (register).** Another owner taking a registered key is a `LogicException` at boot; the same owner again
   replaces quietly. `extend` is per (screen, owner): several features add to one screen.
4. **A failing part (`register`) reaches the caller**; a failing screen addition (`extend`) is reported (`report()`) and its keys are left out, so one broken feature does not take the screen down for everybody. A write path asks `extrasStrict` instead (a new account's fields, the snapshot before a delete): there a failing addition stops the operation.
5. **No state in the closure** (the worker lives for thousands of requests). It gets the user, the resource and a context array.
6. **No write on read.** A part may not create rows.
7. **Lists use a bulk preload** (`register(..., $preload)`), so a part does not turn a list into N+1.
8. **A spread of a registered value defaults to `[]`** (`...UserPayload::value($this, 'key', $this->resource, [])`): the default is an
   empty answer, never a shape of keys a feature owns.

## Screens

The screens a resource asks the extras of are the names passed to `UserPayload::extras()` in the resources (`my_data`, `user_v1`,
`user_v2`, `user_search_v1`, `search_user`, `mini_user`, `short_user`, `online_user`, `official_messages`, `notification_user` (the user block of a push notification)...). Which feature adds which key, with the
context it takes, is documented by the feature that registers it (its FEATURE.md, section "UserPayload keys"), not here: the base names
no feature.

A counter several features add up to (`total_views`) is asked with `UserPayload::sharesAnswer(<counter>, <user>)`: the key is in the answer only when a feature added a share.
