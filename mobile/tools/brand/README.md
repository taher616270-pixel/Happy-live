# Brand vault - one folder for your identity

Your identity gets one folder here holding **all** of its sensitive and visual assets:

```
tools/brand/<name>/
|-- key.jks / <name>-release.jks   Android signing key (the most dangerous file: lose it and you cannot ship updates)
|-- key.properties                  signing config (storePassword/keyAlias/storeFile)
|-- google-services.json            Firebase identity (FCM/Analytics), optional
|-- identity                        optional text values: app-id / name / description / url-scheme / deep-link-host / team-id (`key: value` per line)
|-- logo.png                        main logo
|-- icon.png                        app icon
`-- stat-icon.png                   status-bar notification icon (white on transparent, the alpha is the shape)
```

## Identity values
`tools/apply-identity.sh <name>` also renames the app from `tools/brand/<name>/identity` (or flags `--app-id`, `--name`,
`--description`, `--url-scheme`, `--deep-link-host`): the Android namespace and applicationId, the Kotlin package and folder,
the iOS bundle id, the launcher name, the pubspec description. Run it once, then put the `google-services.json` and
`GoogleService-Info.plist` made for the new id in place.

## Notification icon (ic_stat_notification)
Android draws the small notification icon from the alpha channel only, so a coloured app icon shows up as a white square.
`tools/apply-identity.sh <name>` runs `tools/gen-stat-icon.py` and generates `res/drawable-*/ic_stat_notification.png`
from `tools/brand/<name>/stat-icon.png`; when it is missing it uses `tools/brand/stat-icon.default.png` (a neutral cube with an A).

A client build must not ship that default glyph. It exports `REQUIRE_OWN_STAT_ICON=1` (or runs `python tools/gen-stat-icon.py <name> --require-own`): the build then fails when `tools/brand/<name>/stat-icon.png` is missing or has the same shape as the default (compared scaled to 32x32, so a re-export, a one-pixel edit or a smaller copy is still caught). Without the flag the fallback above stays (buyers). The cases are in `tools/test_gen_stat_icon.py`, run in CI by `test/architecture/stat_icon_require_own_test.dart`.
Run apply-identity after any change to the assets. The icon carries no colour of its own: the app names none, so the tint of a push
comes from the push itself (the server's `android.notification.color`, your panel's primary colour) and a notification the app
draws itself takes the primary colour on the phone.
Used by: `AndroidManifest` (FCM default_notification_icon) and `initLocalNotification` in `notification_service.dart`.

## Rules
- **Secrets (jks / key.properties / google-services) stay local**: they are protected by `.gitignore` and never get committed.
- Logos are ordinary files and may be committed.
- At build time copy from your folder to the build locations:
  - `key.properties` to `android/key.properties` (PKCS12: set keyPassword=storePassword)
  - `google-services.json` to `android/app/google-services.json`
  - the `.jks` already lives in `android/app/`: make sure `storeFile` in key.properties points at it.
