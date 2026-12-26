# App base

The Flutter base of an app: login, profile, settings, language, light and
dark looks, push, deep links and a shell that features plug into. Everything else (what
the app is for) is a feature added on top. Android and iOS from one codebase.

Nothing about a brand is compiled in: the name, logo, colors, endpoints and Firebase
project arrive at runtime from the backend panel, or are injected at build time as a
bootstrap for the first launch. It talks to the Laravel backend in the `server/` folder
of the same download and does not work without it.

| I want to | Read |
|---|---|
| Get it running | this file |
| Understand how it is put together, and why | [ARCHITECTURE.md](ARCHITECTURE.md) |
| Run the base alone, with every feature deleted | [tools/README.md](tools/README.md) |

## Requirements

- Flutter stable with Dart 3.7 or newer (built and tested with Flutter 3.44)
- JDK 17 and the Android SDK (`flutter doctor -v` must be green for Android), and Xcode for iOS
- A running backend reachable over HTTPS from the device
- For a phone over Wi-Fi: `adb` is in `<Android SDK>/platform-tools`, not on PATH by default

## Running it

```bash
flutter pub get
flutter run --dart-define=API_BASE_URL=https://your-backend-domain.com
```

`API_BASE_URL` is the host only: no `/api` and no trailing slash (the app appends `/api` itself, so `https://host/api` would call `/api/api`). It is not optional. It defaults to an empty string on purpose, so a build
without it launches into a dead app instead of quietly pointing at someone else's host.

| Define | What it does |
|---|---|
| `API_BASE_URL` | Required. Backend host, e.g. `https://your-backend-domain.com` |
| `STORAGE_URL` | Media base for the first launch. The server's `storage_url` overrides it |
| `APP_BRAND_NAME` | App name shown before the panel's value arrives |

Other values a feature needs (realtime endpoints, third-party keys) are declared by that
feature and set in the panel.

## Building a release APK

A release build is signed, and it fails at the very end (after the first long build) with
`SigningConfig "release" is missing required property "storeFile"` until you provide a keystore.
Create one and describe it in `android/key.properties` (git-ignored; `storeFile` is relative to `android/app`):

```bash
keytool -genkeypair -keystore android/app/upload.jks -alias upload -keyalg RSA -keysize 2048 -validity 10000
```

```properties
storePassword=...
keyPassword=...
keyAlias=upload
storeFile=upload.jks
```

```bash
flutter build apk --release --dart-define=API_BASE_URL=https://your-backend-domain.com
```

The first build downloads Gradle and the dependencies and takes several minutes; later builds take about a minute.
An app signed with a different key cannot be installed over an existing one: uninstall it first
(`adb uninstall <application id>`). The Android Gradle Plugin / Kotlin warnings printed during the build are known and harmless.

## Branding it

One run turns the app into yours: it sets the application id (Android namespace and
applicationId, the Kotlin package, the iOS bundle id), the name, the description, the URL scheme
and the deep-link host, then regenerates the logo, icons and splash. Put your art in
`tools/brand/<name>/` (see `tools/brand/README.md`; nothing of it is tracked) and run:

```bash
tools/apply-identity.sh mybrand --app-id com.acme.app --name "Acme" --description "Acme app"     --url-scheme acme --deep-link-host acme.com --team-id ABCDE12345
```

The same values can sit in `tools/brand/mybrand/identity` instead of flags. `--team-id` is your 10-character Apple Team ID for iOS signing; the project ships without one. Then put the
`google-services.json` and `GoogleService-Info.plist` made for the new id in place (see Firebase below).

## Firebase

Optional. Without `android/app/google-services.json` the app builds and runs, and only push notifications are off.
To enable them, create a Firebase project, register the Android app with the exact application id, and save the
downloaded file as `android/app/google-services.json` (iOS: `ios/Runner/GoogleService-Info.plist`). Both are git-ignored.

## Deep links

`appLabel` and `deepLinkHost` sit at the top of `android/app/build.gradle` (`your-domain.com` by default).
Set `deepLinkHost` to your domain, and publish `/.well-known/assetlinks.json` there, or links will not open the app.

## First launch

The app opens on the language screen, asks for the notification permission, then shows the welcome screen with the
sign-in methods the backend has enabled. It needs the backend to be reachable, otherwise it shows the refresh screen.

## Features

Each feature lives in `lib/src/features/<name>/` and declares itself there in a `feature.yaml`
(the tools find features by scanning; `tools/features.yaml` holds the base only).
A feature registers itself through its own `FeatureModule` and plugs into the base only
through the slots the base exposes (`lib/src/core/base/slots.dart`). The base must build
and pass its tests with every feature deleted: `python3 tools/apply_features.py --base-only`.

## What is not in this repository

Every secret: keystores, `key.properties`, `google-services.json`,
`GoogleService-Info.plist`. You supply
your own.

## Languages

The app carries no translation files. The texts come from the server: the first time a
language is picked its bundle is downloaded and kept on the device (`LanguageBundles`), and
after that only what changed is. The key is the English text, so there is no English file and
a missing key renders correct English. Adding a language means switching it on in the admin
panel, with its texts; the app lists it by itself. Nothing to add in this repository.

## License

The base is free and open source, under the [MIT License](LICENSE). The paid features of the market are not part of it: each one has its own terms.
