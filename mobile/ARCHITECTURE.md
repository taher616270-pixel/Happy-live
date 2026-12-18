# Architecture

The decisions behind the code, not an inventory of it. Where something looks
over-engineered, this is where you find out whether it is.

## Layout

```
lib/
├── main.dart                       boot: Firebase, caches, splash, first route
└── src/
    ├── core/                       everything shared
    │   ├── base/                   slots, ports, FeatureModule, base classes
    │   ├── network/                dio, interceptors, cache store
    │   ├── cache/                  one manager per media type
    │   ├── language/               the language single-writer
    │   ├── services/               DI, auth, notifications
    │   ├── routes/                 the route table
    │   └── constants/, widgets/, ui/, utils/
    └── features/                   one folder per feature
```

A feature owns its screens, its blocs, its data layer and its own `FeatureModule`,
the single file where it registers its dependencies and answers for its routes. The
base knows no feature by name. A feature declares its public surface (slots others
can fill, events it emits, actions it offers) and everything else talks to it through
that surface only.

Inside a feature the split is data / domain / presentation, on the base classes in
`core/base/` (`BaseRepository`, `BaseUseCase`, `BaseResponse`, `handle_return.dart`
wrapping results in `Either`).

## State and dependencies

- **`flutter_bloc`** for screen state. One bloc per screen or per cohesive piece
  of a screen.
- **`ValueNotifier`** for the handful of things that are global and change live —
  the active theme, the color palette, the current language. These are read from
  build methods all over the app, so they are deliberately not blocs.
- **`get_it`** as the service locator. Each feature registers its own
  dependencies and builds its own routes in a `FeatureModule`
  (`features/<name>/<name>_module.dart`), and `app_modules.dart` is the single
  list where `core` meets them. `core` holds only what it owns:
  `initCore` in
  `core/services/dependency_injection_service.dart`. Constructor injection everywhere below the screen; `di<T>()`
  only at the edges.

## The server owns the configuration

The single most important idea in this codebase.

Almost nothing about a deployment is compiled in. On every
`GET /api/config/settings` the app receives its media base, realtime endpoint,
third-party credentials, brand name, colors, the active theme, feature flags and support
contacts, and applies them to the running app — the config
listeners. Changing a value in the admin panel changes the app without a
rebuild.

Build-time `--dart-define`s are **only the cold-start bootstrap**: the values used
before the first successful settings call, on the very first launch. They all
default to empty rather than to any real host, so a build that forgets them fails
loudly as a dead app instead of quietly pointing at someone else's backend.

Two rules follow from that, and both are enforced in code:

- **An empty value from the server is ignored.** `EndPoints.setStorageBaseUrl`
  keeps the previous value when handed an empty string, so a blank panel field
  cannot wipe a working configuration. A *wrong non-empty* value still wins —
  that is the intended precedence.
- **Late or missing config must not break what already works.** A value falls back to
  its build-time define when the settings block has not arrived.

## Networking

One configured `Dio` (`core/network/dio_factory.dart`) with, in order:

- **retry** on transient failures, with a shared retry evaluator
- **auth** — the bearer token injected per request
- **localization** — `X-localization: <code>` on every call, from the same
  language store that drives the UI, so the server can never answer in a
  different language than the app is showing
- **cache** — opt-in, GET only, persisted on disk through a hand-rolled
  `FileCacheStore` (pure Dart, no native code)

The cache carries a subtle trap that the code guards explicitly:
`dio_cache_interceptor` keys entries **by URL only**, so without a custom key
builder that mixes in the auth scope, one account could be served another's
cached response. `_scopedCacheKey` exists for exactly that, and any new cached
endpoint must use it.

## Media caching

One cache manager per media type (`core/cache/`). They look redundant and are
not: each format has a different decode cost, size profile and lifetime, and
sharing one manager lets large one-off media evict small reused media.

`core/cache/cache_retention.dart` holds the ages and size limits (status 24 h, the feeds 3 days, video 300 MB, pictures 150 MB,
coldest first out); panel assets have no age because every upload gets a new file name.

`CachedVideoSource` (`core/network/cached_video_source.dart`) is how a video of ours is played: one download, streamed to the player with
`Range` support from a loopback server while it is written to the cache; the next look plays the file. That server is why
`android/app/src/main/res/xml/network_security_config.xml` allows cleartext for 127.0.0.1 and localhost only (the base stays https-only)
and `Info.plist` sets `NSAllowsLocalNetworking` (not `NSAllowsArbitraryLoads`). Both are by hand, outside the generated native blocks.

The in-memory decoded-image cache is capped in `main.dart` and paired with
display-size decoding in `CacheImageWidget` to bound RAM on low-end devices.

## Firebase is optional

`main.dart` fetches the Firebase identity from the panel *before*
`Firebase.initializeApp`, with a bounded timeout so a slow backend cannot hang the
splash, and persists it for the next cold start. If nothing resolves, it
initialises without options so a bundled native `google-services.json` can still
drive FCM; if there is no Firebase at all, the app boots anyway.

Every Crashlytics call is behind a `firebaseReady` flag. That is not defensive
padding: a guard that itself threw once left the splash screen up forever.

## Languages

One store, one writer (`core/language/app_language.dart`).

`easy_localization`'s store drives the UI text, and a Hive key drives the API
header, date formats and layout direction. `AppLanguage.change` is the only
writer of both, so the app never displays one language and asks the server for
another.

Two conventions worth knowing:

- **The translation key is the English text.** There is no `en.json`; a lookup
  miss renders correct English by construction.
- **A language's own name is never translated.** Every locale shows "Türkçe", so
  adding a language adds no string to translate. Direction comes from
  `isRtl` on the entry — never compare a code against `'ar'`, because Urdu is
  right-to-left too.

Adding a language: switch it on in the admin panel with its texts. The app reads the
language list and downloads the bundle of the language the reader picks; there is no
translation file in this repository.

## How your feature supports light and dark

The app is drawn in one of two looks, and the base decides which: the user's pick in
Settings > Appearance (follow the device, light or dark; kept in Hive), or the device's
own setting while the pick is "follow the device". `AppThemeMode` (`core/theme/`) is the
only place that answers, and the kit's machinery (`lib/src/core/ui`) is the only place that turns the
answer into colours.

What your feature does about it is nothing, as long as it draws from roles:

- **A colour has one name: `AppRole`** (`lib/src/core/ui/app_tokens.dart`), never a colour of your own.
  `AppRole.page`, `card`, `textPrimary`, `textSecondary`, `border` (hairlines), `borderStrong` (the
  border of a field or an outlined button), `accent`, the nav roles (`navBar`, `navActive`, `navInactive`)
  and the inks worked out from them (`inkOn`, `actionInk`, `accentText`). Each one has a dark and a light
  value; the screen is written once. `ColorManager`, `PanelColors`, `AppPalette` and `LegacyColors` are
  the machinery behind it: a screen never names them (test/architecture/colour_one_name_test.dart).
- **Never write `Color(0x...)`, `Color.fromRGBO`, or a named `Colors.<name>` (`Colors.white`, `Colors.black`, `Colors.red`...) in a screen.** They do
  not follow the look: a white label is invisible on the light page, a black one on the
  dark. A card that must always be dark or light, such as the one over a video, takes
  its colours from a named palette (`AppRole.darkPalette` is the dark one), not from
  literals.
- **Dark is worked out, not chosen.** The admin sets six colours in the panel; the server works out
  every role from them, once for light and once for dark (`GET /api/colors`, `palette.light` and
  `palette.dark`), and keeps the text readable. A theme with its own colours brings both looks too.
  So test a panel colour in light and in dark. The whole map is in `docs/UI-AND-THEMES.md`.
- **Read the roles inside `build`, not once at startup**, so a screen follows the look
  when it changes. After a change the app restarts from the splash, so a screen is
  built again in the new look.
- **Over a video or an image you do not own**, draw the dark treatment in either look:
  the content is not yours, and a light card on it is not guaranteed to read.

## Themes and looks

A page that can be drawn more than one way is a point (`<slug>.<page>`) owned by the feature that draws it; the feature registers one
`LookRegistration` per way (the ids its `feature.json` declares under `slots.theme_looks`) and keeps its plain drawing as the default.
The active theme of the server (`theme.looks` in the config answer, a look per page) is what `Look.of(point)` answers; with no theme on, or
the `themes` feature absent, every page draws its default. The base knows no point and no look by name. A shared widget touched carelessly
changes every look.

## Identity

The app ships as App Go. Whoever builds on it runs `tools/apply-identity.sh <name>` once: it sets the
name, application id (Android namespace, applicationId and the Kotlin package, the iOS bundle id),
description, URL scheme, deep-link host and (with `--team-id`) the Apple Team ID, which ships empty, in `android/app/build.gradle`, `ios/Flutter/AppIdentity.xcconfig`,
the Xcode project and `pubspec.yaml`, and regenerates the logo, launcher icons, splash and status-bar icon
from `tools/brand/<name>/`. Secrets (keystores, `key.properties`, `google-services.json`,
`GoogleService-Info.plist`) stay out of the repository.

## Where to start reading

| To understand | Open |
|---|---|
| Boot order and what can fail | `lib/main.dart` |
| How requests are shaped | `lib/src/core/network/dio_factory.dart` |
| How a feature plugs in | `lib/src/core/base/slots.dart`, `feature_module.dart` |
| What is wired to what | `lib/src/app_modules.dart`, then each `features/<name>/<name>_module.dart` |
| How the identity is changed | `tools/apply-identity.sh` |
